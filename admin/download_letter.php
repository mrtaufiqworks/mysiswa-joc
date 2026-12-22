<?php
require_once '../includes/config.php';
if (!isLoggedIn()) redirect('login.php');
if (!isAdmin() && !isHQ()) die('Akses ditolak.');

$file = isset($_GET['file']) ? trim($_GET['file']) : '';
if (empty($file)) die("Nama fail tidak sah.");

$file = basename($file);
$file = preg_replace('/[^A-Za-z0-9_\-\.]/', '', $file);
if (empty($file) || strpos($file, '.docx') === false) die("Fail tidak sah.");

$baseDir = __DIR__ . '/../tmp/';
$filePath = $baseDir . $file;

// Cari dalam subfolder (jika ada)
if (!file_exists($filePath)) {
    $folders = glob($baseDir . 'surat_*', GLOB_ONLYDIR);
    foreach ($folders as $folder) {
        $testPath = $folder . '/' . $file;
        if (file_exists($testPath)) {
            $filePath = $testPath;
            break;
        }
    }
}

if (!file_exists($filePath)) die("❌ Fail tidak dijumpai.");

$filesize = filesize($filePath);
if ($filesize < 1000) die("❌ Fail rosak atau saiz terlalu kecil.");

header('Content-Description: File Transfer');
header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . basename($filePath) . '"');
header('Content-Transfer-Encoding: binary');
header('Content-Length: ' . $filesize);
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
header('Pragma: public');
header('Expires: 0');

readfile($filePath);
exit;