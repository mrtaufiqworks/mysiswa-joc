<?php
/** ZZ: akaun DUMMY untuk demo localhost (dijalankan oleh zz_setup.bat). Semua maklumat rekaan. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['HTTP_HOST'] = 'localhost';
require __DIR__ . '/includes/config.php';
$KL = 'Demo-JoC-2027!';
$cols = array_column($pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('is_approved', $cols, true)) $pdo->exec('ALTER TABLE users ADD COLUMN is_approved TINYINT(1) NOT NULL DEFAULT 1');
$akaun = [
    ['admin_demo',   'ADMIN DEMO',                 'admin',   'admin@demo.local',    '0123000001', 'PEJABAT HEP',        'PEGAWAI', null,        null,           null, null, null, null, null],
    ['staf_demo',    'DR. PENSYARAH DEMO',         'staff',   'staf@demo.local',     '0123000002', 'FAKULTI SAINS DEMO', 'PENSYARAH', null,      null,           null, null, null, null, null],
    ['pelajar_demo', 'AHMAD PELAJAR BIN CONTOH',   'student', 'pelajar@demo.local',  '0123000003', 'FAKULTI SAINS DEMO', null,      'DEMO24001', '000101010001', '3', '2', '3.50', 'B40', 'BANK DEMO'],
    ['pelajar2_demo','NUR AISYAH BINTI SAMPEL',    'student', 'pelajar2@demo.local', '0123000004', 'FAKULTI SAINS DEMO', null,      'DEMO24002', '000202020002', '5', '3', '3.75', 'M40', 'BANK DEMO'],
];
$st = $pdo->prepare('INSERT INTO users (username, password, name, role, email, phone, faculty, position, matric, ic, semester, year_of_study, pngk, category, bank_name, bank_account, is_approved)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)');
foreach ($akaun as $a) {
    [$u, $n, $r, $e, $p, $f, $pos, $mat, $ic, $sem, $yr, $pngk, $cat, $bank] = $a;
    $st->execute([$u, password_hash($KL, PASSWORD_DEFAULT), $n, $r, encryptData($e), encryptData($p), $f, $pos, $mat, encryptData($ic), $sem, $yr, $pngk, $cat, $bank, $bank ? encryptData('1234567890') : null]);
}
$info = "MySISWA@JoC - akaun DEMO (data dummy)\nLaman: http://localhost/zz_jocupnm/\n\n"
      . "Admin   : admin_demo / $KL\nStaf    : staf_demo / $KL\nPelajar : pelajar_demo / $KL\nPelajar : pelajar2_demo / $KL\n";
file_put_contents(__DIR__ . '/zz_LOGIN-INFO.txt', $info);
echo $info;
