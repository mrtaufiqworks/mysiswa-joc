<?php
/**
 * ZZ: Sediakan pangkalan data zz_jocupnm (DATA DUMMY) untuk demo localhost.
 * Fail SQL struktur penuh tiada dalam salinan hosting, jadi STRUKTUR (tanpa data) disalin daripada
 * pangkalan data local lama `jocupnm` di phpMyAdmin anda. Tiada satu baris data sebenar disalin.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$SUMBER = $argv[1] ?? 'jocupnm';
$pdo = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$ada = $pdo->query('SHOW DATABASES LIKE ' . $pdo->quote($SUMBER))->fetch();
if (!$ada) {
    fwrite(STDERR, "Pangkalan data sumber struktur '$SUMBER' tiada dalam MySQL.\n"
        . "Penyelesaian: dalam phpMyAdmin pada server (cPanel) -> pilih DB jocupnm -> Export -> 'Structure only' (tanpa data),\n"
        . "simpan sebagai zz_jocupnm\\database\\zz_struktur.sql dan jalankan semula zz_setup.bat.\n");
    exit(2);
}
$pdo->exec('USE `zz_jocupnm`');
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
$n = 0;
foreach ($pdo->query("SHOW FULL TABLES FROM `$SUMBER` WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as [$t]) {
    $ddl = $pdo->query("SHOW CREATE TABLE `$SUMBER`.`$t`")->fetch(PDO::FETCH_NUM)[1];
    $ddl = preg_replace('/ AUTO_INCREMENT=\d+/', '', $ddl);
    $pdo->exec($ddl);
    $n++;
}
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
echo "Struktur $n jadual disalin dari '$SUMBER' (tanpa data).\n";
