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

    // Jika padam poster
    if (isset($_POST['remove']) && $_POST['remove'] == 1) {
        if ($request['poster_file']) {
            $filepath = '../uploads/posters/' . $request['poster_file'];
            if (file_exists($filepath)) {
                unlink($filepath);
            }
            $update = $pdo->prepare("UPDATE requests SET poster_file = NULL WHERE id = ?");
            $update->execute([$id]);
            logActivity('REMOVE_POSTER', "Padam poster untuk projek #$id");
            $_SESSION['success'] = "Poster telah dipadam.";
        }
        redirect('requests/view.php?id=' . $id);
    }

    // Upload poster baharu
    if (isset($_FILES['poster']) && $_FILES['poster']['error'] == UPLOAD_ERR_OK) {
        // Padam poster lama jika ada
        if ($request['poster_file']) {
            $oldFile = '../uploads/posters/' . $request['poster_file'];
            if (file_exists($oldFile)) {
                unlink($oldFile);
            }
        }

        $posterFile = uploadFile($_FILES['poster'], '../uploads/posters/');
        if ($posterFile) {
            $update = $pdo->prepare("UPDATE requests SET poster_file = ?, is_closed = 0, attendance_closed = 0 WHERE id = ?");
            $update->execute([$posterFile, $id]);
            logActivity('UPLOAD_POSTER', "Upload poster untuk projek #$id");
            $_SESSION['success'] = "Poster berjaya dimuat naik.";
        } else {
            $_SESSION['error'] = "Gagal muat naik poster. Sila semak format fail (PDF/JPG/PNG).";
        }
    } else {
        $_SESSION['error'] = "Sila pilih fail poster untuk dimuat naik.";
    }

    redirect('requests/view.php?id=' . $id);
} else {
    redirect('requests/list.php');
}