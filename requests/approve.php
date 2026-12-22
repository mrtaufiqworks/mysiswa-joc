<?php
require_once '../includes/config.php';
if (!isAdmin()) redirect('login.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $status = ($action == 'approve') ? 'approved' : (($action == 'reject') ? 'rejected' : '');
    if ($id && $status) {
        // Dapatkan maklumat permohonan
        $stmt = $pdo->prepare("SELECT r.*, u.email as staff_email, u.name as staff_name 
                               FROM requests r 
                               JOIN users u ON r.user_id = u.id 
                               WHERE r.id = ?");
        $stmt->execute([$id]);
        $request = $stmt->fetch();
        if ($request) {
            // Kemaskini status
            $stmt2 = $pdo->prepare("UPDATE requests SET status = ? WHERE id = ?");
            $stmt2->execute([$status, $id]);
            
            // Jika diluluskan, jana token dan TUTUP pautan secara default
            if ($status == 'approved') {
                $token = bin2hex(random_bytes(32));
                $stmtToken = $pdo->prepare("UPDATE requests SET apply_token = ?, is_closed = 1, attendance_closed = 1 WHERE id = ?");
                $stmtToken->execute([$token, $id]);

                logActivity('APPROVE_REQUEST', "Permohonan #$id diluluskan. Pautan ditutup secara default.");

                // ============================================
                //  🔐 DECRYPT EMAIL STAFF SEBELUM HANTAR
                // ============================================
                $staffEmail = !empty($request['staff_email']) ? decryptData($request['staff_email']) : '';
                
                if (!empty($staffEmail) && filter_var($staffEmail, FILTER_VALIDATE_EMAIL)) {
                    $subject = "Permohonan #$id Diluluskan";
                    $body = '
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
</head>
<body style="margin:0; padding:0; background-color:#f4f7fc; font-family: Arial, sans-serif;">
<table align="center" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width:600px; background-color:#ffffff; margin:30px auto; border-radius:12px; box-shadow:0 4px 12px rgba(0,0,0,0.08);">
  <tr>
    <td style="padding:30px 30px 20px 30px; border-bottom:2px solid #2a7f62;">
      <h2 style="margin:0; color:#2a7f62; font-weight:600;">Permohonan Diluluskan</h2>
    </td>
  </tr>
  <tr>
    <td style="padding:25px 30px;">
      <p style="font-size:16px; line-height:1.6; color:#333; margin-top:0;">Salam sejahtera <strong>'.$request['staff_name'].'</strong>,</p>
      <p style="font-size:16px; line-height:1.6; color:#333;">Permohonan anda untuk projek <strong style="color:#1a4d3e;">'.$request['project_name'].'</strong> telah <strong style="color:#2a7f62;">DILULUSKAN</strong>.</p>
      <div style="background:#f0f7f4; padding:18px 20px; border-left:5px solid #2a7f62; margin:20px 0; border-radius:6px;">
        <p style="margin:0; font-size:15px; color:#1a4d3e;">
          <strong>Pautan permohonan adalah dalam keadaan TUTUP.</strong><br>
          Anda perlu <strong>membuka pautan secara manual</strong> untuk menerima pelajar, tetapi perlu memuat naik poster terlebih dahulu.
        </p>
      </div>
      <p style="font-size:16px; line-height:1.6; color:#333;">Sila <a href="https://example.com">log masuk</a> ke portal untuk tindakan selanjutnya.</p>
      <p style="font-size:16px; line-height:1.6; color:#333;">Terima kasih.</p>
    </td>
  </tr>
  <tr>
    <td style="padding:15px 30px; background:#f8fafc; border-radius:0 0 12px 12px; text-align:center; font-size:13px; color:#888;">
      <span>Sebarang pertanyaan, sila emel sekretariat@example.com ATAU hubungi Pegawai MySISWA@JoC UPNM.</span>
    </td>
  </tr>
</table>
</body>
</html>';
                    sendEmail($staffEmail, $subject, $body);
                    logActivity('EMAIL_SENT', "Email kelulusan dihantar ke $staffEmail untuk permohonan #$id");
                } else {
                    logActivity('EMAIL_FAILED', "Gagal hantar email kelulusan untuk permohonan #$id - email invalid atau kosong");
                }
                
            } else {
                // ============================================
                //  JIKA DITOLAK - AMBIL SEBAB DARI POST
                // ============================================
                $rejectReason = isset($_POST['reject_reason']) ? trim($_POST['reject_reason']) : 'Tiada sebab dinyatakan.';
                
                // ============================================
                //  SIMPAN SEBAB PENOLAKAN KE DATABASE
                // ============================================
                $stmtReason = $pdo->prepare("UPDATE requests SET reject_reason = ? WHERE id = ?");
                $stmtReason->execute([$rejectReason, $id]);
                
                logActivity('REJECT_REQUEST', "Permohonan #$id ditolak. Sebab: $rejectReason");
                
                // ============================================
                //  🔐 DECRYPT EMAIL STAFF UNTUK TOLAK
                // ============================================
                $staffEmail = !empty($request['staff_email']) ? decryptData($request['staff_email']) : '';
                
                if (!empty($staffEmail) && filter_var($staffEmail, FILTER_VALIDATE_EMAIL)) {
                    $subject = "Permohonan #$id Ditolak";
                    $body = '
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
</head>
<body style="margin:0; padding:0; background-color:#f4f7fc; font-family: Arial, sans-serif;">
<table align="center" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width:600px; background-color:#ffffff; margin:30px auto; border-radius:12px; box-shadow:0 4px 12px rgba(0,0,0,0.08);">
  <tr>
    <td style="padding:30px 30px 20px 30px; border-bottom:2px solid #d9534f;">
      <h2 style="margin:0; color:#d9534f; font-weight:600;">Permohonan Ditolak</h2>
    </td>
  </tr>
  <tr>
    <td style="padding:25px 30px;">
      <p style="font-size:16px; line-height:1.6; color:#333; margin-top:0;">Salam sejahtera <strong>'.$request['staff_name'].'</strong>,</p>
      <p style="font-size:16px; line-height:1.6; color:#333;">Permohonan anda untuk projek <strong style="color:#a94442;">'.$request['project_name'].'</strong> telah <strong style="color:#d9534f;">DITOLAK</strong>.</p>
      <div style="background:#fdf0ed; padding:18px 20px; border-left:5px solid #d9534f; margin:20px 0; border-radius:6px;">
        <p style="margin:0; font-size:15px; color:#8a3d3a;">
          <strong>Sebab Penolakan:</strong><br>
          '.nl2br(htmlspecialchars($rejectReason)).'
        </p>
      </div>
      <div style="background:#f8f9fa; padding:15px 18px; border-left:5px solid #d9534f; margin:20px 0; border-radius:6px;">
        <p style="margin:0; font-size:14px; color:#555;">
          Sila hubungi Pegawai MySISWA@JoC UPNM untuk maklumat lanjut atau untuk memohon semula.
        </p>
      </div>
      <p style="font-size:16px; line-height:1.6; color:#333;">Terima kasih.</p>
    </td>
  </tr>
  <tr>
    <td style="padding:15px 30px; background:#f8fafc; border-radius:0 0 12px 12px; text-align:center; font-size:13px; color:#888;">
      <span>Sebarang pertanyaan, sila emel sekretariat@example.com ATAU hubungi Pegawai MySISWA@JoC UPNM.</span>
    </td>
  </tr>
</table>
</body>
</html>';
                    sendEmail($staffEmail, $subject, $body);
                    logActivity('EMAIL_SENT', "Email penolakan dihantar ke $staffEmail untuk permohonan #$id");
                } else {
                    logActivity('EMAIL_FAILED', "Gagal hantar email penolakan untuk permohonan #$id - email invalid atau kosong");
                }
            }
        }
    }
    redirect('requests/list.php');
} else {
    redirect('requests/list.php');
}