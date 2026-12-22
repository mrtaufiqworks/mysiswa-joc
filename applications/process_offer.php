<?php
require_once '../includes/config.php';
if (!isStudent()) redirect('login.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    
    $app_id = (int)$_POST['app_id'];
    $action = $_POST['action']; // 'accept' atau 'decline'
    
    // Dapatkan aplikasi milik pelajar
    $stmt = $pdo->prepare("SELECT a.*, r.project_name, r.user_id as staff_user_id FROM applications a JOIN requests r ON a.request_id = r.id WHERE a.id = ? AND a.user_id = ?");
    $stmt->execute([$app_id, $_SESSION['user_id']]);
    $app = $stmt->fetch();
    
    if (!$app) {
        $_SESSION['error_message'] = "Permohonan tidak sah.";
        redirect('dashboard.php');
    }
    
    // Tentukan status semasa
    $currentStatus = $app['status'];
    
    // Jika status 'selected' – tawaran dari staff
    if ($currentStatus == 'selected') {
        if ($action == 'accept') {
            // 🔥 SEMAK SAMA ADA PELAJAR SUDAH ADA PERMOHONAN AKTIF
            $active = hasActiveApplication($pdo, $_SESSION['user_id']);
            if ($active) {
                $_SESSION['error_message'] = "⚠️ Anda sudah mempunyai permohonan aktif untuk projek <strong>" . htmlspecialchars($active['project_name']) . "</strong>. Sila selesaikan projek tersebut sebelum menerima tawaran baharu.";
                redirect('dashboard.php');
            }
            
            // ============================================
            //  🔥 PERUBAHAN UTAMA: Terus ke 'submitted' (hantar ke JOC)
            //  BUKAN 'offer_accepted'
            // ============================================
            $update = $pdo->prepare("UPDATE applications SET status = 'submitted', accepted_at = CURRENT_TIMESTAMP WHERE id = ?");
            $update->execute([$app_id]);
            
            // 🔥 BATALKAN SEMUA PERMOHONAN LAIN (tukar ke 'pending')
            cancelOtherApplications($pdo, $_SESSION['user_id'], $app_id);
            
            logActivity('ACCEPT_OFFER_AUTO_SUBMIT', "Pelajar {$_SESSION['name']} menerima tawaran dan terus dihantar ke JOC untuk projek {$app['project_name']}");
            
            // ============================================
            //  🔥 HANTAR EMEL KEPADA ADMIN & HQ (BUKAN STAFF)
            // ============================================
            $stmtUsers = $pdo->prepare("SELECT id, name, email, role FROM users WHERE role IN ('admin', 'hq')");
            $stmtUsers->execute();
            $users = $stmtUsers->fetchAll();
            
            foreach ($users as $user) {
                $email = !empty($user['email']) ? decryptData($user['email']) : '';
                if (!empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $subject = "Pelajar Menerima Tawaran & Sedia Dilantik - " . $app['project_name'];
                    $body = "
                    <p>Assalamualaikum,</p>
                    <p>Pelajar <strong>{$_SESSION['name']}</strong> telah MENERIMA tawaran untuk projek <strong>{$app['project_name']}</strong>.</p>
                    <p>Status permohonan pelajar ini telah ditukar ke <strong>'submitted'</strong> dan sedia untuk dilantik.</p>
                    <p>Sila log masuk ke sistem untuk melantik pelajar dan mengeluarkan surat lantikan.</p>
                    <p><a href='" . BASE_URL . "admin/submitted_candidates.php'>Klik di sini untuk ke Senarai Calon Dihantar</a></p>
                    <p>Terima kasih.</p>
                    ";
                    sendEmail($email, $subject, $body);
                    logActivity('EMAIL_SENT', "Email notifikasi pelantikan dihantar ke $email (Admin/HQ) untuk projek {$app['project_name']}");
                }
            }
            
            // Notifikasi kepada pelajar
            $_SESSION['success_message'] = "✅ Tahniah! Anda telah menerima tawaran. Permohonan anda telah dihantar ke Jawatankuasa untuk proses pelantikan. Sila tunggu emel untuk surat lantikan.";
            
        } elseif ($action == 'decline') {
            $update = $pdo->prepare("UPDATE applications SET status = 'notinterested' WHERE id = ?");
            $update->execute([$app_id]);
            logActivity('DECLINE_OFFER_BEFORE_JOC', "Pelajar {$_SESSION['name']} menolak tawaran untuk projek {$app['project_name']}");
            $_SESSION['info_message'] = "Tawaran telah ditolak.";
        }
    } 
    // Jika status 'appointed' – selepas JOC (untuk keserasian lama)
    elseif ($currentStatus == 'appointed') {
        if ($action == 'accept') {
            // Jika masih ada butang terima di sini, kita alihkan ke accept.php
            $_SESSION['info_message'] = "Sila ke halaman penerimaan tawaran untuk melengkapkan dokumen.";
        } else {
            $_SESSION['error_message'] = "Tindakan tidak dibenarkan untuk status ini.";
        }
    } else {
        $_SESSION['error_message'] = "Status permohonan tidak membenarkan tindakan ini.";
    }
    redirect('dashboard.php');
}
?>