<?php
require_once '../includes/config.php';
if (!isStaff()) redirect('login.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $validActions = ['select', 'reject'];
    if (!in_array($action, $validActions)) die("Tindakan tidak sah.");

    // Dapatkan maklumat pelajar & request
    $stmt = $pdo->prepare("SELECT a.*, r.project_name, r.user_id as staff_user_id, r.number_needed,
                                  u.email as staff_email 
                           FROM applications a 
                           JOIN requests r ON a.request_id = r.id 
                           JOIN users u ON r.user_id = u.id 
                           WHERE a.id = ?");
    $stmt->execute([$id]);
    $applicant = $stmt->fetch();
    
    if (!$applicant) {
        // Jika pelajar tidak ditemui
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Permohonan pelajar tidak dijumpai.']);
            exit;
        } else {
            $_SESSION['error'] = 'Permohonan pelajar tidak dijumpai.';
            redirect('requests/list.php');
        }
    }

    // ============================================
    //  KIRA BILANGAN PELATIH YANG MENGISI KUOTA
    // ============================================
    $kuota = (int)$applicant['number_needed'];
    $stmtFilled = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE request_id = ? AND status IN ('selected', 'submitted', 'appointed', 'accepted')");
    $stmtFilled->execute([$applicant['request_id']]);
    $filledCount = $stmtFilled->fetchColumn();

    // ============================================
    //  TINDAKAN: TOLAK (REJECT) – TIADA SEMAKAN KUOTA
    // ============================================
    if ($action == 'reject') {
        $newStatus = 'rejected';
        $statusLabel = 'Ditolak';
        $statusColor = '#d9534f';
        $message = 'Pelajar berjaya ditolak.';
        
        // Kemaskini status
        $stmt2 = $pdo->prepare("UPDATE applications SET status = ? WHERE id = ?");
        $stmt2->execute([$newStatus, $id]);
        
        logActivity('REJECT_APPLICATION', "Pelajar {$applicant['name']} (ID $id) ditolak oleh " . $_SESSION['name']);
        
        // Hantar email pemberitahuan (jika ada email)
        $studentEmail = !empty($applicant['email']) ? decryptData($applicant['email']) : '';
        if (!empty($studentEmail) && filter_var($studentEmail, FILTER_VALIDATE_EMAIL)) {
            sendStatusEmail($studentEmail, $applicant['name'], $applicant['project_name'], $newStatus, $statusLabel, $statusColor);
        }
        
        // Response
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'status' => $newStatus, 'label' => $statusLabel]);
            exit;
        } else {
            $_SESSION['success'] = $message;
            redirect('requests/view.php?id=' . $applicant['request_id']);
        }
    }

    // ============================================
    //  TINDAKAN: PILIH (SELECT) – DENGAN SEMAKAN KUOTA
    // ============================================
    if ($action == 'select') {
        // Jika kuota penuh, tolak pemilihan
        if ($filledCount >= $kuota) {
            $errorMsg = 'Kuota pelatih telah penuh. Tidak boleh memilih pelajar baru sehingga ada yang menolak tawaran.';
            logActivity('SELECT_FAILED', "Percubaan pilih pelajar {$applicant['name']} (ID $id) gagal – kuota penuh.");
            
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => $errorMsg]);
                exit;
            } else {
                $_SESSION['error'] = $errorMsg;
                redirect('requests/view.php?id=' . $applicant['request_id']);
            }
        }
        
        // Kuota masih ada – tukar ke 'selected'
        $newStatus = 'selected';
        $statusLabel = 'Terpilih';
        $statusColor = '#2a7f62';
        $message = 'Pelajar berjaya dipilih.';
        
        $stmt2 = $pdo->prepare("UPDATE applications SET status = ? WHERE id = ?");
        $stmt2->execute([$newStatus, $id]);
        
        logActivity('SELECT_APPLICATION', "Pelajar {$applicant['name']} (ID $id) dipilih oleh " . $_SESSION['name']);
        
        // Hantar email pemberitahuan
        $studentEmail = !empty($applicant['email']) ? decryptData($applicant['email']) : '';
        if (!empty($studentEmail) && filter_var($studentEmail, FILTER_VALIDATE_EMAIL)) {
            sendStatusEmail($studentEmail, $applicant['name'], $applicant['project_name'], $newStatus, $statusLabel, $statusColor);
        }
        
        // Response
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'status' => $newStatus, 'label' => $statusLabel]);
            exit;
        } else {
            $_SESSION['success'] = $message;
            redirect('requests/view.php?id=' . $applicant['request_id']);
        }
    }
    
} else {
    redirect('requests/list.php');
}

// ============================================
//  FUNGSI BANTUAN UNTUK HANTAR EMAIL STATUS
// ============================================
function sendStatusEmail($email, $name, $project, $status, $label, $color) {
    $subject = "Status Permohonan Anda - MySISWA@JoC";
    $body = '
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
</head>
<body style="margin:0; padding:0; background-color:#f4f7fc; font-family: Arial, sans-serif;">
<table align="center" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width:600px; background-color:#ffffff; margin:30px auto; border-radius:12px; box-shadow:0 4px 12px rgba(0,0,0,0.08);">
  <tr>
    <td style="padding:30px 30px 20px 30px; border-bottom:2px solid ' . $color . ';">
      <h2 style="margin:0; color:' . $color . '; font-weight:600;">Status ' . $label . '</h2>
    </td>
  </tr>
  <tr>
    <td style="padding:25px 30px;">
      <p style="font-size:16px; line-height:1.6; color:#333; margin-top:0;">Assalamualaikum <strong>' . htmlspecialchars($name) . '</strong>,</p>
      <p style="font-size:16px; line-height:1.6; color:#333;">Status permohonan anda untuk projek <strong style="color:#1a4d3e;">' . htmlspecialchars($project) . '</strong> telah dikemaskini kepada: <strong style="color:' . $color . ';">' . $label . '</strong>.</p>
      
      <div style="background:#f8f9fa; padding:18px 20px; border-left:5px solid ' . $color . '; margin:20px 0; border-radius:6px;">
        <p style="margin:0; font-size:15px; color:#555;">
          ' . ($status == 'selected' ? 'Sila terima ATAU tolak tawaran melalui sistem.' : ($status == 'saved' ? 'Anda berada dalam senarai simpanan. Sekiranya terdapat kekosongan, anda akan dihubungi.' : 'Sila hubungi pihak JOC untuk maklumat lanjut.')) . '
        </p>
      </div>
      
      <p style="font-size:16px; line-height:1.6; color:#333; margin-top:20px;">
        <a href="' . BASE_URL . '" style="display:inline-block; background:#1b4a7a; color:#fff; padding:10px 30px; border-radius:50px; text-decoration:none; font-weight:600;">Log Masuk Sekarang</a>
      </p>
      
      <p style="font-size:16px; line-height:1.6; color:#333;">Terima kasih.</p>
    </td>
  </tr>
  <tr>
    <td style="padding:15px 30px; background:#f8fafc; border-radius:0 0 12px 12px; text-align:center; font-size:13px; color:#888;">
      <span>Sebarang pertanyaan, sila emel/hubungi Pegawai MySISWA@JoC UPNM.</span>
    </td>
  </tr>
</table>
</body>
</html>
';
    sendEmail($email, $subject, $body);
    logActivity('EMAIL_SENT', "Email status ($status) dihantar ke $email untuk pelajar $name");
}
?>