<?php
require_once '../includes/config.php';
if (!isAdmin() && !isHQ()) redirect('login.php');

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

// ============================================
//  FUNGSI BANTUAN KHUSUS UNTUK EXPORT
// ============================================
function getGenderFromIC($ic) {
    if (empty($ic)) return '';
    $icClean = preg_replace('/[^0-9]/', '', $ic);
    if (strlen($icClean) >= 12) {
        $lastDigit = substr($icClean, 11, 1);
        return ($lastDigit % 2 == 0) ? 'P' : 'L';
    }
    return '';
}

function getStudyStatusLabel($semester, $year_of_study) {
    $semLabel = ($semester == 3) ? 'Semester Pendek' : 'Sem ' . $semester;
    return 'Tahun ' . ($year_of_study ?? '?') . ' ' . $semLabel;
}

function getPeriodStatusLabel($semester) {
    if (empty($semester) || $semester == 0) {
        return 'Luar Semester (40 Jam)';
    }
    return 'Semester (20 Jam)';
}

function getWeeklyLimitValue($semester) {
    if (empty($semester) || $semester == 0) {
        return 40;
    }
    return 20;
}

function getTotalHoursFromDB($appId, $pdo) {
    $stmt = $pdo->prepare("SELECT SUM(hours_worked) as total FROM attendance_logs WHERE application_id = ? AND status = 'clocked_out'");
    $stmt->execute([$appId]);
    $result = $stmt->fetch();
    return floatval($result['total'] ?? 0);
}

// ============================================
//  PROSES EXPORT (POST)
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['export'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }

    // ============================================
    //  QUERY 1: AMBIL SEMUA PELAJAR DENGAN STATUS submitted, appointed, accepted
    // ============================================
    $sql1 = "
        SELECT 
            a.id as app_id,
            a.name as student_name,
            a.matric,
            a.ic,
            a.semester,
            a.year_of_study,
            a.category,
            a.status as app_status,
            a.applied_at,
            a.total_hours_worked,
            a.bank_statement_file,
            r.id as request_id,
            r.project_name,
            r.scope,
            r.faculty,
            r.start_date,
            r.end_date,
            r.supervisor_name,
            r.supervisor_email,
            r.applicant_position,
            r.number_needed,
            r.duration_days,
            r.status as request_status,
            u.name as staff_name,
            u.email as staff_email,
            u.position as staff_position
        FROM applications a
        JOIN requests r ON a.request_id = r.id
        JOIN users u ON r.user_id = u.id
        WHERE a.status IN ('submitted', 'appointed', 'accepted')
        ORDER BY r.id DESC, a.name ASC
    ";
    $stmt1 = $pdo->prepare($sql1);
    $stmt1->execute();
    $students = $stmt1->fetchAll();

    // ============================================
    //  QUERY 2: AMBIL SEMUA PROGRAM + DATA PEMOHON (STAFF)
    // ============================================
    $sql2 = "
        SELECT 
            r.id,
            r.project_name,
            r.scope,
            r.faculty,
            r.start_date,
            r.end_date,
            r.supervisor_name,
            r.supervisor_email,
            r.applicant_position,
            r.number_needed,
            r.duration_days,
            r.status,
            r.notes,
            u.name as staff_name,
            u.email as staff_email,
            u.position as staff_position,
            (SELECT COUNT(*) FROM applications WHERE request_id = r.id AND status IN ('submitted', 'appointed', 'accepted')) as total_applicants,
            (SELECT GROUP_CONCAT(DISTINCT name ORDER BY name ASC SEPARATOR ', ') 
             FROM applications 
             WHERE request_id = r.id AND status IN ('submitted', 'appointed', 'accepted')) as applicant_names
        FROM requests r
        JOIN users u ON r.user_id = u.id
        ORDER BY r.id DESC
    ";
    $stmt2 = $pdo->prepare($sql2);
    $stmt2->execute();
    $programs = $stmt2->fetchAll();

    // ============================================
    //  BINA SPREADSHEET
    // ============================================
    $spreadsheet = new Spreadsheet();

    // ============================================
    //  SHEET 1: PROGRAM MySISWA@JoC (DETAIL NAM)
    // ============================================
    $sheet1 = $spreadsheet->getActiveSheet();
    $sheet1->setTitle('PROGRAM MySISWA@JoC (DETAIL NAM');

    // Gunakan supervisor_name jika ada, jika tidak guna staff_name
    // Untuk paparan yang konsisten, kita akan gunakan staff_name sebagai fallback

    $headers1 = [
        'Bil.', 'Universiti Awam', 'Cawangan Kampus', 'Fasa 1', 'Nama Pusat Bertanggungjawab',
        'Kategori Latihan', 'Jenis Pekerjaan', 'Skop Pekerjaan', 'NAMA PROGRAM / AKTIVITI',
        'JENIS TAWARAN LATIHAN', 'NAMA PENYELIA', 'E-MEL PENYELIA', 'JAWATAN PENYELIA', 'Nama Pelajar',
        'No. Matrik', 'NO. KAD PENGENALAN', 'Jantina (L/P)', 'Status Pengajian',
        'Status Tempoh', 'Tarikh Buka Permohonan', 'Tarikh Tutup Permohonan',
        'Tarikh Program Bermula', 'Tarikh Program Berakhir', 'Hari Bekerja / Minggu',
        'Jam Sehari', 'Jam Seminggu', 'Had Jam Seminggu', 'Semakan Had Jam',
        'Minggu (1-14)', 'Jumlah Jam Fasa', 'Status Tempoh / Nota', 'Kadar (RM/Jam)',
        'Bayaran / Pelatih (RM)', 'Jumlah Bayaran (RM)'
    ];

    $colIndex = 1;
    foreach ($headers1 as $header) {
        $cellCoord = Coordinate::stringFromColumnIndex($colIndex) . '1';
        $sheet1->setCellValue($cellCoord, $header);
        $sheet1->getStyle($cellCoord)->getFont()->setBold(true);
        $sheet1->getStyle($cellCoord)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFCCCCCC');
        $colIndex++;
    }

    $rowIndex = 2;
    $counter = 1;
    $totalPaymentGrand = 0;

    foreach ($students as $s) {
        $ic = !empty($s['ic']) ? decryptData($s['ic']) : '';
        $totalHours = getTotalHoursFromDB($s['app_id'], $pdo);
        $periodStatus = getPeriodStatusLabel($s['semester']);
        $weeklyLimit = getWeeklyLimitValue($s['semester']);
        $workingDays = 5;
        $hoursPerDay = 4;
        $hoursPerWeek = $workingDays * $hoursPerDay;
        $limitCheck = ($hoursPerWeek > $weeklyLimit) ? 'LEBIH HAD' : 'OK';
        $rate = 6;
        $paymentPerTrainee = $totalHours * $rate;
        $totalPayment = $paymentPerTrainee;

        $gender = getGenderFromIC($ic);
        $studyStatus = getStudyStatusLabel($s['semester'], $s['year_of_study']);

        // Data penyelia - gunakan supervisor_name jika ada, fallback ke staff_name
        $supervisorName = !empty($s['supervisor_name']) ? $s['supervisor_name'] : $s['staff_name'];
        $supervisorEmail = !empty($s['supervisor_email']) ? $s['supervisor_email'] : $s['staff_email'];
        $supervisorPosition = !empty($s['applicant_position']) ? $s['applicant_position'] : ($s['staff_position'] ?? '-');

        $rowData = [
            $counter,
            'UPNM',
            'Kampus Utama',
            'Fasa 1',
            $s['faculty'] ?? '-',
            $s['category'] ?? '-',
            $s['scope'] ?? '-',
            $s['scope'] ?? '-',
            $s['project_name'] ?? '-',
            $s['scope'] ?? '-',
            $supervisorName ?? '-',
            $supervisorEmail ?? '-',
            $supervisorPosition ?? '-',
            $s['student_name'] ?? '-',
            $s['matric'] ?? '-',
            $ic,
            $gender,
            $studyStatus,
            $periodStatus,
            $s['applied_at'] ?? '',
            $s['start_date'] ?? '',
            $s['start_date'] ?? '',
            $s['end_date'] ?? '',
            $workingDays,
            $hoursPerDay,
            $hoursPerWeek,
            $weeklyLimit,
            $limitCheck,
            '1-14',
            number_format($totalHours, 2),
            $s['app_status'] ?? '-',
            $rate,
            number_format($paymentPerTrainee, 2),
            number_format($totalPayment, 2)
        ];

        $colIndex = 1;
        foreach ($rowData as $value) {
            $cellCoord = Coordinate::stringFromColumnIndex($colIndex) . $rowIndex;
            if (($colIndex >= 24 && $colIndex <= 27) || ($colIndex >= 30 && $colIndex <= 34)) {
                $sheet1->setCellValue($cellCoord, is_numeric($value) ? $value : 0);
            } else {
                $sheet1->setCellValue($cellCoord, $value);
            }
            $colIndex++;
        }

        $totalPaymentGrand += $totalPayment;
        $rowIndex++;
        $counter++;
    }

    for ($i = 1; $i <= count($headers1); $i++) {
        $sheet1->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
    }

    // ============================================
    //  SHEET 2: ORIGINAL PROGRAM YANG DITAWARKA + DATA STAFF + SENARAI PEMOHON
    // ============================================
    $sheet2 = $spreadsheet->createSheet();
    $sheet2->setTitle('ORIGINAL PROGRAM YANG DITAWARKA');

    $headers2 = [
        'Fasa 1', 
        'KATEGORI PEKERJAAN', 
        'JENIS PEKERJAAN', 
        'SKOP PEKERJAAN / LATIHAN',
        'JENIS TAWARAN KERJA', 
        'Status Tempoh', 
        'NAMA PROGRAM', 
        'NAMA PEMOHON (STAFF)',
        'E-MEL PEMOHON',
        'JAWATAN PEMOHON',
        'Tarikh Buka Permohonan',
        'Tarikh Tutup Permohonan', 
        'Tarikh Program Bermula', 
        'Bilangan Pelajar',
        'Hari Bekerja / Minggu', 
        'Jam Sehari', 
        'Jam Seminggu', 
        'Had Jam Seminggu',
        'Semakan Had Jam', 
        'Minggu (1-14)', 
        'Jumlah Jam Fasa', 
        'Status Tempoh / Nota',
        'Kadar (RM/Jam)', 
        'Bayaran / Pelatih (RM)', 
        'Jumlah Bayaran (RM)',
        'Senarai Nama Pemohon (Pelajar)',
        'Catatan'
    ];

    $colIndex = 1;
    foreach ($headers2 as $header) {
        $cellCoord = Coordinate::stringFromColumnIndex($colIndex) . '1';
        $sheet2->setCellValue($cellCoord, $header);
        $sheet2->getStyle($cellCoord)->getFont()->setBold(true);
        $sheet2->getStyle($cellCoord)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFCCCCCC');
        $colIndex++;
    }

    $rowIndex = 2;
    foreach ($programs as $p) {
        $periodStatus = 'Semester (20 Jam)';
        $weeklyLimit = 20;
        $workingDays = 5;
        $hoursPerDay = 4;
        $hoursPerWeek = $workingDays * $hoursPerDay;
        $limitCheck = ($hoursPerWeek > $weeklyLimit) ? 'LEBIH HAD' : 'OK';
        $rate = 6;
        $totalPhaseHours = $hoursPerWeek * 14;
        $paymentPerTrainee = $totalPhaseHours * $rate;
        $totalPayment = $paymentPerTrainee * ($p['number_needed'] ?? 1);

        // Data pemohon (staff) - gunakan supervisor_name jika ada, fallback ke staff_name
        $staffName = !empty($p['supervisor_name']) ? $p['supervisor_name'] : $p['staff_name'];
        $staffEmail = !empty($p['supervisor_email']) ? $p['supervisor_email'] : $p['staff_email'];
        $staffPosition = !empty($p['applicant_position']) ? $p['applicant_position'] : ($p['staff_position'] ?? '-');

        // Senarai nama pelajar
        $applicantNames = $p['applicant_names'] ?? '';
        if (strlen($applicantNames) > 300) {
            $applicantNames = substr($applicantNames, 0, 300) . '...';
        }

        $rowData = [
            'Fasa 1',
            $p['scope'] ?? '-',
            $p['scope'] ?? '-',
            $p['notes'] ?? $p['scope'] ?? '-',
            $p['scope'] ?? '-',
            $periodStatus,
            $p['project_name'] ?? '-',
            $staffName ?? '-',
            $staffEmail ?? '-',
            $staffPosition ?? '-',
            $p['start_date'] ?? '',
            $p['end_date'] ?? '',
            $p['start_date'] ?? '',
            $p['number_needed'] ?? 0,
            $workingDays,
            $hoursPerDay,
            $hoursPerWeek,
            $weeklyLimit,
            $limitCheck,
            '1-14',
            number_format($totalPhaseHours, 2),
            $p['status'] ?? '-',
            $rate,
            number_format($paymentPerTrainee, 2),
            number_format($totalPayment, 2),
            $applicantNames,
            $p['notes'] ?? ''
        ];

        $colIndex = 1;
        foreach ($rowData as $value) {
            $cellCoord = Coordinate::stringFromColumnIndex($colIndex) . $rowIndex;
            if (($colIndex >= 14 && $colIndex <= 25) || ($colIndex >= 11 && $colIndex <= 13)) {
                $sheet2->setCellValue($cellCoord, is_numeric($value) ? $value : 0);
            } else {
                $sheet2->setCellValue($cellCoord, $value);
            }
            $colIndex++;
        }
        $rowIndex++;
    }

    for ($i = 1; $i <= count($headers2); $i++) {
        $sheet2->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
    }

    // ============================================
    //  LOG & OUTPUT
    // ============================================
    logActivity('EXPORT_PROGRAM_DATA', "Export data program oleh " . $_SESSION['name'] . 
        " (Pelajar: " . count($students) . ", Program: " . count($programs) . ")");

    $filename = 'Data_MySISWA_JoC_' . date('Ymd_His') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// ============================================
//  PAPARAN HALAMAN (GET)
// ============================================
include '../includes/header.php';

$faculties = $pdo->query("SELECT DISTINCT faculty FROM requests WHERE faculty IS NOT NULL AND faculty != '' ORDER BY faculty ASC")->fetchAll(PDO::FETCH_COLUMN);
?>

<style>
.export-container { max-width: 900px; margin: 0 auto; }
.filter-box { background: #fff; border: 1px solid var(--gray-200); padding: 25px 30px; margin-bottom: 30px; }
.filter-box h3 { margin-top: 0; border-bottom: 2px solid var(--primary); padding-bottom: 10px; }
.filter-box .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px 25px; margin-bottom: 15px; }
.filter-box .form-row .full-width { grid-column: 1 / -1; }
.filter-box label { display: block; font-weight: 600; font-size: 0.85rem; color: var(--gray-700); margin-bottom: 4px; }
.filter-box input, .filter-box select { width: 100%; padding: 8px 12px; border: 1px solid var(--gray-300); border-radius: 4px; font-size: 0.95rem; }
.filter-box .btn-export { padding: 12px 40px; font-size: 1.1rem; background: var(--success); color: #fff; border: none; cursor: pointer; font-weight: 700; }
.filter-box .btn-export:hover { background: #146c2c; }
.info-box { background: #e3f2fd; border-left: 4px solid var(--info); padding: 15px 20px; margin-bottom: 20px; border-radius: 4px; }
@media (max-width: 600px) { .filter-box .form-row { grid-template-columns: 1fr; } }
</style>

<div class="export-container">
    <h2>📤 Export Data Program MySISWA@JoC</h2>

    <div class="info-box">
        <strong>ℹ️ Maklumat:</strong> Halaman ini mengeksport:
        <ul style="margin: 8px 0 0 20px;">
            <li><strong>Semua program/projek</strong> yang terdapat dalam sistem.</li>
            <li><strong>Data pemohon (staff)</strong> – Nama, Emel, dan Jawatan bagi setiap program.</li>
            <li><strong>Semua pelajar</strong> dengan status <strong>submitted, appointed, accepted</strong>.</li>
            <li><strong>Senarai nama pelajar</strong> bagi setiap program (di Sheet 2).</li>
        </ul>
        <p style="margin-top:8px;"><strong>Sheet 1:</strong> PROGRAM MySISWA@JoC (DETAIL NAM) – Data pelajar + data penyelia.<br>
        <strong>Sheet 2:</strong> ORIGINAL PROGRAM YANG DITAWARKA – Senarai program + data staff + senarai pelajar.</p>
    </div>

    <div class="filter-box">
        <h3>🔍 Tapisan Data (Pilihan)</h3>
        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
            <input type="hidden" name="export" value="1">

            <div class="form-row">
                <div>
                    <label>Tarikh Program Bermula (Dari)</label>
                    <input type="date" name="date_from" id="date_from" value="<?= htmlspecialchars($_POST['date_from'] ?? '') ?>">
                </div>
                <div>
                    <label>Tarikh Program Bermula (Hingga)</label>
                    <input type="date" name="date_to" id="date_to" value="<?= htmlspecialchars($_POST['date_to'] ?? '') ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="full-width">
                    <label>Fakulti / Pusat Bertanggungjawab</label>
                    <select name="faculty" id="faculty">
                        <option value="">-- Semua Fakulti --</option>
                        <?php foreach ($faculties as $f): ?>
                            <option value="<?= htmlspecialchars($f) ?>" <?= ($_POST['faculty'] ?? '') == $f ? 'selected' : '' ?>>
                                <?= htmlspecialchars($f) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="text-align: center; margin-top: 20px;">
                <button type="submit" class="btn-export" onclick="return confirm('Export data mengikut tapisan yang dipilih?')">
                    📥 Export Excel
                </button>
                <button type="reset" class="btn btn-secondary" style="padding: 12px 30px;">Reset</button>
            </div>
        </form>
        <p style="margin-top:10px; font-size:0.8rem; color:var(--gray-500);">
            💡 <strong>Nota:</strong> Jika tiada tapisan dipilih, sistem akan mengeksport <strong>SEMUA</strong> data.
        </p>
    </div>
</div>

<?php include '../includes/footer.php'; ?>