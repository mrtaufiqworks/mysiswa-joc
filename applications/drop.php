<?php
require_once '../includes/config.php';
if (!isLoggedIn()) redirect('../login.php');

// Hanya Admin dan Staff dibenarkan
if (!isAdmin() && !isStaff()) {
    die("Akses ditolak.");
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }

    $app_id = (int)($_POST['app_id'] ?? 0);
    if (!$app_id) {
        die("ID permohonan tidak sah.");
    }

    // Dapatkan maklumat aplikasi dan projek
    $stmt = $pdo->prepare("
        SELECT a.*, r.user_id as staff_user_id, r.project_name, r.id as request_id
        FROM applications a
        JOIN requests r ON a.request_id = r.id
        WHERE a.id = ?
    ");
    $stmt->execute([$app_id]);
    $app = $stmt->fetch();

    if (!$app) {
        die("Permohonan pelajar tidak dijumpai.");
    }

    // Semak kebenaran: Admin boleh semua, Staff hanya projek sendiri
    if (isStaff() && $app['staff_user_id'] != $_SESSION['user_id']) {
        die("Anda tidak dibenarkan menggugurkan pelajar ini.");
    }

    if (!in_array($app['status'], ['selected', 'submitted', 'appointed', 'accepted'])) {
        die("Pelajar ini tidak dalam status yang boleh digugurkan.");
    }

    // Tukar status kepada 'rejected' dan catat sebab
    $update = $pdo->prepare("UPDATE applications SET status = 'rejected' WHERE id = ?");
    $update->execute([$app_id]);

    // Log aktiviti
    logActivity('DROP_OFFER', "Tawaran untuk pelajar {$app['name']} (ID: $app_id) digugurkan oleh " . $_SESSION['name'] . " (Projek: {$app['project_name']})");

    // Hantar emel kepada pelajar (pilihan)
    $studentEmail = !empty($app['email']) ? decryptData($app['email']) : '';
    if (!empty($studentEmail) && filter_var($studentEmail, FILTER_VALIDATE_EMAIL)) {
        $subject = "Tawaran Anda Telah Digugurkan - MySISWA@JoC";
        $body = "
        <html>
        <head><meta charset='UTF-8'></head>
        <body style='font-family: Arial, sans-serif; background:#f4f7fc; padding:20px;'>
            <div style='max-width:600px; margin:auto; background:#fff; border-radius:12px; padding:30px; box-shadow:0 4px 12px rgba(0,0,0,0.08);'>
                <h2 style='color:#b22234;'>Pemberitahuan</h2>
                <p>Salam sejahtera <strong>" . htmlspecialchars($app['name']) . "</strong>,</p>
                <p>Dimaklumkan bahawa tawaran untuk projek <strong>" . htmlspecialchars($app['project_name']) . "</strong> telah digugurkan oleh pihak pengurusan.</p>
                <p>Anda boleh memohon projek lain yang tersedia di sistem.</p>
                <p><a href='" . BASE_URL . "dashboard.php' style='display:inline-block; background:#1b4a7a; color:#fff; padding:10px 30px; border-radius:50px; text-decoration:none;'>Log Masuk ke Dashboard</a></p>
                <p style='font-size:12px; color:#888;'>Email ini dijana secara automatik.</p>
            </div>
        </body>
        </html>
        ";
        sendEmail($studentEmail, $subject, $body);
    }

    $_SESSION['success_message'] = "✅ Tawaran untuk " . htmlspecialchars($app['name']) . " telah digugurkan.";
    redirect('../requests/view.php?id=' . $app['request_id']);
} else {
    redirect('../requests/list.php');
}