<?php
// ============================================
//  PAPAR DOKUMEN PELAJAR (dengan semakan akses)
//  Dipanggil melalui .htaccess bagi uploads/bank_statements & uploads/acceptance_docs
// ============================================
require_once 'includes/config.php';
if (!isLoggedIn()) redirect('login.php');

$dirs = ['bank_statements', 'acceptance_docs'];
$dir = $_GET['d'] ?? '';
$file = $_GET['f'] ?? '';

if (!in_array($dir, $dirs, true) || !is_string($file) || $file === '' || $file !== basename($file) || $file[0] === '.') {
    http_response_code(404);
    die('Fail tidak dijumpai.');
}

// Admin & HQ: semua. Pelajar: dokumen sendiri. Staf: dokumen pemohon projek sendiri.
$allowed = isAdmin() || isHQ();
if (!$allowed && (isStudent() || isStaff())) {
    $ownerColumn = isStudent() ? 'a.user_id' : 'r.user_id';
    $stmt = $pdo->prepare("
        SELECT 1 FROM applications a
        JOIN requests r ON a.request_id = r.id
        WHERE $ownerColumn = ?
          AND (a.bank_statement_file = ? OR a.acceptance_letter_file = ? OR a.declaration_file = ?)
        LIMIT 1
    ");
    $stmt->execute([$_SESSION['user_id'], $file, $file, $file]);
    $allowed = (bool) $stmt->fetchColumn();
}
if (!$allowed) {
    http_response_code(403);
    die('Akses ditolak.');
}

$path = __DIR__ . '/uploads/' . $dir . '/' . $file;
if (!is_file($path)) {
    http_response_code(404);
    die('Fail tidak dijumpai.');
}

session_write_close();
$mime = mime_content_type($path) ?: 'application/octet-stream';
$inline = in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true);

header('Content-Type: ' . $mime);
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', $file) . '"');
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
