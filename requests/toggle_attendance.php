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

    // Togol status attendance_closed
    $newStatus = $request['attendance_closed'] ? 0 : 1;
    $update = $pdo->prepare("UPDATE requests SET attendance_closed = ? WHERE id = ?");
    $update->execute([$newStatus, $id]);

    logActivity('TOGGLE_ATTENDANCE', "Projek #$id " . ($newStatus ? 'ditutup' : 'dibuka') . " untuk clock in/out oleh staff");

    $_SESSION['success'] = "Clock In/Out untuk projek ini telah " . ($newStatus ? 'ditutup' : 'dibuka semula') . ".";
    redirect('requests/view.php?id=' . $id);
} else {
    redirect('requests/list.php');
}