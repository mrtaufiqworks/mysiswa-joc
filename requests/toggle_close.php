<?php
require_once '../includes/config.php';
if (!isStaff()) redirect('login.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    $id = (int)($_POST['id'] ?? 0);
    if (!$id) die("ID permohonan tidak sah.");

    // Semak pemilikan dan status approved
    $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND user_id = ? AND status = 'approved'");
    $stmt->execute([$id, $_SESSION['user_id']]);
    $request = $stmt->fetch();
    if (!$request) {
        die("Anda tidak dibenarkan atau projek ini tidak diluluskan.");
    }

    // Jika hendak BUKA (is_closed = 0), semak poster wujud
    if ($request['is_closed'] == 1) {
        // Cuba buka
        if (empty($request['poster_file'])) {
            $_SESSION['warning'] = "⚠️ Anda perlu upload poster terlebih dahulu sebelum boleh membuka pautan permohonan.";
            redirect('requests/view.php?id=' . $id);
        }
    }

    // Togol status is_closed
    $newStatus = $request['is_closed'] ? 0 : 1;
    $update = $pdo->prepare("UPDATE requests SET is_closed = ? WHERE id = ?");
    $update->execute([$newStatus, $id]);

    logActivity('TOGGLE_CLOSE', "Projek #$id " . ($newStatus ? 'ditutup' : 'dibuka') . " oleh staff");

    $_SESSION['success'] = "Pautan permohonan telah " . ($newStatus ? 'ditutup' : 'dibuka semula') . ".";
    redirect('requests/view.php?id=' . $id);
} else {
    redirect('requests/list.php');
}