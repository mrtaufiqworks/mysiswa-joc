<?php
require_once '../includes/config.php';
if (!isLoggedIn()) redirect('login.php');

require_once '../vendor/autoload.php';
use Dompdf\Dompdf;
use Dompdf\Options;

$type = $_GET['type'] ?? '';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';

if (!$id) die("ID tidak sah.");

// Hanya sokong jenis 'student' untuk laporan kehadiran
if ($type == 'student') {
    // Dapatkan data pelajar dan maklumat projek (termasuk supervisor_name)
    $stmt = $pdo->prepare("
        SELECT a.*, r.project_name, r.start_date, r.end_date, r.place, r.supervisor_name
        FROM applications a 
        JOIN requests r ON a.request_id = r.id 
        WHERE a.id = ?
    ");
    $stmt->execute([$id]);
    $student = $stmt->fetch();
    if (!$student) die("Data pelajar tidak dijumpai.");

    // ============================================
    //  SEMAKAN KEBENARAN
    // ============================================
    $isAuthorized = false;

    // 1. Admin atau HQ boleh lihat semua
    if (isAdmin() || isHQ()) {
        $isAuthorized = true;
    } 
    // 2. Staff - hanya jika pemilik projek
    elseif (isStaff()) {
        $stmtCheck = $pdo->prepare("SELECT user_id FROM requests WHERE id = (SELECT request_id FROM applications WHERE id = ?)");
        $stmtCheck->execute([$id]);
        $staffId = $stmtCheck->fetchColumn();
        if ($staffId == $_SESSION['user_id']) {
            $isAuthorized = true;
        }
    } 
    // 3. Pelajar - hanya jika aplikasi ini miliknya
    elseif (isLoggedIn() && $_SESSION['role'] == 'student' && $student['user_id'] == $_SESSION['user_id']) {
        $isAuthorized = true;
    }

    if (!$isAuthorized) {
        die("Anda tidak dibenarkan mengakses laporan ini.");
    }

    // ============================================
    //  DAPATKAN LOG KEHADIRAN (DENGAN JULAT TARIKH)
    // ============================================
    $sql = "SELECT * FROM attendance_logs 
            WHERE application_id = ? ";
    $params = [$id];
    if (!empty($date_from) && !empty($date_to)) {
        $sql .= "AND date BETWEEN ? AND ? ";
        $params[] = $date_from;
        $params[] = $date_to;
    }
    $sql .= "ORDER BY date ASC, clock_in_time ASC";
    $stmtLogs = $pdo->prepare($sql);
    $stmtLogs->execute($params);
    $logs = $stmtLogs->fetchAll();

    $totalHours = array_sum(array_column($logs, 'hours_worked'));

    // ============================================
    //  DECRYPT DATA SENSITIF
    // ============================================
    $student['ic'] = decryptData($student['ic']);
    $student['phone'] = decryptData($student['phone']);
    $student['email'] = decryptData($student['email']);
    $student['bank_account'] = decryptData($student['bank_account']);

    // ============================================
    //  HTML UNTUK PDF
    // ============================================
    $logoPath = '../assets/images/logo_upnm.png';
    $logoBase64 = '';
    if (file_exists($logoPath)) {
        $imageData = file_get_contents($logoPath);
        $logoBase64 = 'data:image/png;base64,' . base64_encode($imageData);
    }

    // Nama supervisor - guna dari request jika ada, atau fallback
    $supervisorName = !empty($student['supervisor_name']) ? $student['supervisor_name'] : ($student['applicant_name'] ?? '_________________');

    // Jika ada tarikh, tambah pada tajuk
    $dateRangeText = '';
    if (!empty($date_from) && !empty($date_to)) {
        $dateRangeText = " (Julat: " . date('d/m/Y', strtotime($date_from)) . " - " . date('d/m/Y', strtotime($date_to)) . ")";
    }

    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Rekod Bertugas Pelatih</title>
        <style>
            body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 11px; padding: 20px; }
            .header { text-align: center; border-bottom: 2px solid #1a3a5c; padding-bottom: 15px; margin-bottom: 20px; }
            .logo { max-width: 80px; max-height: 80px; vertical-align: middle; }
            .title { font-size: 16px; font-weight: bold; color: #1a3a5c; margin-top: 5px; }
            .subtitle { font-size: 12px; color: #666; }
            .info-section { margin-bottom: 20px; }
            .info-table { width: 100%; border-collapse: collapse; }
            .info-table td { padding: 4px 8px; border: 1px solid #ddd; }
            .info-table .label { width: 30%; font-weight: bold; background: #f5f5f5; }
            .info-table .value { width: 70%; }
            .attendance-table { width: 100%; border-collapse: collapse; margin-top: 15px; }
            .attendance-table th { background: #1a3a5c; color: #fff; padding: 8px; text-align: center; font-size: 10px; }
            .attendance-table td { padding: 6px 8px; border: 1px solid #ddd; text-align: center; font-size: 10px; }
            .attendance-table tr:nth-child(even) { background: #f9f9f9; }
            .total-row { font-weight: bold; background: #e8f5e9; }
            .footer { text-align: center; font-size: 9px; color: #999; margin-top: 20px; border-top: 1px solid #eee; padding-top: 10px; }
            .signature { margin-top: 30px; }
            .signature-table { width: 100%; }
            .signature-table td { width: 50%; padding-top: 30px; text-align: center; }
            .signature-line { border-top: 1px solid #333; width: 200px; margin: 0 auto; }
        </style>
    </head>
    <body>
        <div class="header">
            ' . ($logoBase64 ? '<img src="' . $logoBase64 . '" class="logo">' : '') . '
            <div class="title">UNIVERSITI PERTAHANAN NASIONAL MALAYSIA</div>
            <div class="subtitle">MySISWA@JoC UPNM</div>
            <div class="subtitle">REKOD BERTUGAS PELATIH' . $dateRangeText . '</div>
        </div>
        
        <div class="info-section">
            <table class="info-table">
                <tr>
                    <td class="label">Nama Pelajar</td>
                    <td class="value">' . htmlspecialchars($student['name']) . '</td>
                </tr>
                <tr>
                    <td class="label">No. Matrik</td>
                    <td class="value">' . htmlspecialchars($student['matric']) . '</td>
                </tr>
                <tr>
                    <td class="label">Fakulti</td>
                    <td class="value">' . htmlspecialchars($student['faculty']) . '</td>
                </tr>
                <tr>
                    <td class="label">No. Akaun Bank</td>
                    <td class="value">' . htmlspecialchars($student['bank_account']) . '</td>
                </tr>
                <tr>
                    <td class="label">No. Telefon</td>
                    <td class="value">' . htmlspecialchars($student['phone']) . '</td>
                </tr>
                <tr>
                    <td class="label">Emel</td>
                    <td class="value">' . htmlspecialchars($student['email']) . '</td>
                </tr>
                <tr>
                    <td class="label">Tempoh Lantikan</td>
                    <td class="value">' . date('d/m/Y', strtotime($student['start_date'])) . ' hingga ' . date('d/m/Y', strtotime($student['end_date'])) . '</td>
                </tr>
                ' . (!empty($date_from) && !empty($date_to) ? '
                <tr>
                    <td class="label">Julat Rekod</td>
                    <td class="value">' . date('d/m/Y', strtotime($date_from)) . ' hingga ' . date('d/m/Y', strtotime($date_to)) . '</td>
                </tr>
                ' : '') . '
            </table>
        </div>

        <h3 style="margin:15px 0 10px 0; font-size:13px;">Rekod Bertugas</h3>
        
        <table class="attendance-table">
            <thead>
                <tr>
                    <th>Bil.</th>
                    <th>Tarikh</th>
                    <th>Clock In</th>
                    <th>Clock Out</th>
                    <th>Jam</th>
                </tr>
            </thead>
            <tbody>';

    if (count($logs) > 0) {
        $i = 1;
        foreach ($logs as $log) {
            $html .= '
                <tr>
                    <td>' . $i++ . '</td>
                    <td>' . date('d/m/Y', strtotime($log['date'])) . '</td>
                    <td>' . date('h:i A', strtotime($log['clock_in_time'])) . '</td>
                    <td>' . ($log['clock_out_time'] ? date('h:i A', strtotime($log['clock_out_time'])) : '-') . '</td>
                    <td>' . number_format($log['hours_worked'], 2) . '</td>
                </tr>';
        }
    } else {
        $html .= '
                <tr>
                    <td colspan="5" style="text-align:center; color:#999;">Tiada rekod bertugas dalam julat ini</td>
                </tr>';
    }

    $html .= '
            </tbody>
            <tfoot>
                <tr class="total-row">
                    <td colspan="4" style="text-align:right; font-size:11px;">JUMLAH JAM</td>
                    <td style="font-size:12px;">' . number_format($totalHours, 2) . '</td>
                </tr>
            </tfoot>
        </table>

        <div class="footer">
            Rekod ini dijana secara automatik oleh MySISWA@JoC pada ' . date('d/m/Y H:i:s') . '
        </div>
    </body>
    </html>
    ';

    $options = new Options();
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('isRemoteEnabled', true);
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    
    $filename = "Rekod_Bertugas_" . preg_replace('/[^A-Za-z0-9_\-]/', '_', $student['name']) . "_" . date('Ymd') . ".pdf";
    $dompdf->stream($filename, array('Attachment' => 1));
    exit;
    
} else {
    die("Jenis laporan tidak sah.");
}
?>