<?php
// Cookie sesi yang lebih selamat
$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// ============================================
//  Autoload Composer
// ============================================
require_once __DIR__ . '/../vendor/autoload.php';

// ============================================
//  Muatkan .env
// ============================================
use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable([__DIR__ . '/../', __DIR__ . '/../../']);
$dotenv->load();

// ============================================
//  FUNGSI BANTU UNTUK BACA ENV
// ============================================
function env($key, $default = null) {
    return $_ENV[$key] ?? $default;
}

// ============================================
//  FUNGSI ENKRIPSI & DEKRIPSI
// ============================================

/**
 * Encrypt data menggunakan OpenSSL
 * @param string $data Data yang hendak dienkripsi
 * @return string|null Data yang dienkripsi (base64)
 */
function encryptData($data) {
    if (empty($data)) {
        return null;
    }
    
    // Pastikan encryption key wujud
    if (!defined('ENCRYPTION_KEY') || empty(ENCRYPTION_KEY)) {
        // Jika tiada key, return data asal (tapi ini hanya untuk development)
        return $data;
    }
    
    $key = hex2bin(ENCRYPTION_KEY);
    $cipher = defined('ENCRYPTION_CIPHER') ? ENCRYPTION_CIPHER : 'aes-256-cbc';
    
    $iv_length = openssl_cipher_iv_length($cipher);
    $iv = openssl_random_pseudo_bytes($iv_length);
    
    $encrypted = openssl_encrypt($data, $cipher, $key, OPENSSL_RAW_DATA, $iv);
    $combined = $iv . $encrypted;
    return base64_encode($combined);
}

/**
 * Decrypt data menggunakan OpenSSL
 * @param string $encryptedData Data yang dienkripsi (base64)
 * @return string|null Data asal
 */
function decryptData($encryptedData) {
    if (empty($encryptedData)) {
        return null;
    }
    
    // Pastikan encryption key wujud
    if (!defined('ENCRYPTION_KEY') || empty(ENCRYPTION_KEY)) {
        // Jika tiada key, return data asal
        return $encryptedData;
    }
    
    $key = hex2bin(ENCRYPTION_KEY);
    $cipher = defined('ENCRYPTION_CIPHER') ? ENCRYPTION_CIPHER : 'aes-256-cbc';
    
        
    // 🔥 TAMBAH: Jika data bukan base64, return asal
    if (!preg_match('/^[A-Za-z0-9+\/=]+$/', $encryptedData)) {
        // error_log("decryptData: Bukan base64, return asal");
        return $encryptedData;
    }
    
    $combined = base64_decode($encryptedData);
    if ($combined === false) {
        return $encryptedData; // Bukan encrypted data
    }
    
    $iv_length = openssl_cipher_iv_length($cipher);
    if (strlen($combined) < $iv_length) {
        return $encryptedData; // Data tidak lengkap
    }
    
    $iv = substr($combined, 0, $iv_length);
    $encrypted = substr($combined, $iv_length);
    
    $decrypted = openssl_decrypt($encrypted, $cipher, $key, OPENSSL_RAW_DATA, $iv);
    return $decrypted !== false ? $decrypted : $encryptedData;
}

/**
 * Check if data is encrypted (base64 format with padding)
 */
function isEncrypted($data) {
    if (empty($data)) return false;
    // Check if it looks like base64 encrypted data
    return (bool) preg_match('/^[A-Za-z0-9+\/=]+$/', $data) && strlen($data) > 20;
}

// ============================================
//  KONFIGURASI DARI .env
// ============================================
define('APP_ENV', env('APP_ENV', 'production'));
define('APP_DEBUG', filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN));
define('APP_URL', env('APP_URL', 'https://localhost/'));

define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_NAME', env('DB_NAME', 'jocupnm'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));

define('BASE_URL', env('BASE_URL', 'http://localhost/zz_jocupnm/'));

define('SMTP_HOST', env('SMTP_HOST', 'smtp.example.com'));
define('SMTP_PORT', env('SMTP_PORT', 587));
define('SMTP_USERNAME', env('SMTP_USERNAME', 'noreply@example.com'));
define('SMTP_PASSWORD', env('SMTP_PASSWORD', ''));
define('SMTP_ENCRYPTION', env('SMTP_ENCRYPTION', 'tls'));
define('SMTP_FROM_EMAIL', env('SMTP_FROM_EMAIL', 'noreply@example.com'));
define('SMTP_FROM_NAME', env('SMTP_FROM_NAME', 'MySISWA@JoC'));

define('CSRF_TOKEN_SECRET', env('CSRF_TOKEN_SECRET', bin2hex(random_bytes(32))));
define('ENCRYPTION_KEY', trim((string) env('ENCRYPTION_KEY', '')));
define('ENCRYPTION_CIPHER', env('ENCRYPTION_CIPHER', 'aes-256-cbc'));

// Validation
// Sistem MESTI berhenti jika kunci tiada/rosak - jangan sekali-kali jana kunci rawak
if (strlen(ENCRYPTION_KEY) < 32 || strlen(ENCRYPTION_KEY) % 2 !== 0 || !ctype_xdigit(ENCRYPTION_KEY)) {
    error_log('ENCRYPTION_KEY tiada atau tidak sah dalam .env');
    die("❌ ENCRYPTION_KEY tiada atau tidak sah. Sila hubungi admin sistem.");
}

define('UPLOAD_MAX_SIZE', env('UPLOAD_MAX_SIZE', 2097152));
define('UPLOAD_ALLOWED_EXTENSIONS', explode(',', env('UPLOAD_ALLOWED_EXTENSIONS', 'pdf,jpg,jpeg,png')));

// ============================================
//  SET TIMEZONE
// ============================================
date_default_timezone_set(env('TIMEZONE', 'Asia/Kuala_Lumpur'));

// ============================================
//  DEBUG MODE
// ============================================
if (APP_DEBUG) {
    ini_set('display_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    error_reporting(0);
}

// ============================================
//  PDO CONNECTION
// ============================================
try {
    $pdo = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Kesalahan sambungan database: " . $e->getMessage());
}

$pdo->exec("SET time_zone = '+08:00'");

// ============================================
//  Fungsi-fungsi asas
// ============================================
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] == 'admin';
}

function isStaff() {
    return isset($_SESSION['role']) && $_SESSION['role'] == 'staff';
}

function isHQ() {
    return isset($_SESSION['role']) && $_SESSION['role'] == 'hq';
}

function isStudent() {
    return isset($_SESSION['role']) && $_SESSION['role'] == 'student';
}

function redirect($url) {
    // Jika URL adalah 'index.php', tukar ke BASE_URL sahaja
    if ($url === 'index.php' || $url === BASE_URL . 'index.php') {
        $url = BASE_URL;
    }
    
    // Jika URL mutlak, semak ia adalah domain yang dibenarkan
    if (strpos($url, 'http') === 0) {
        $parsed = parse_url($url);
        $allowedHost = parse_url(BASE_URL, PHP_URL_HOST);
        if (!isset($parsed['host']) || $parsed['host'] !== $allowedHost) {
            $url = BASE_URL;
        }
    }
    
    // Jika URL relatif, gabungkan dengan BASE_URL
    if (strpos($url, '/') !== 0 && strpos($url, 'http') !== 0) {
        $url = BASE_URL . $url;
    }
    
    header("Location: $url");
    exit;
}

function uploadFile($file, $targetDir, $allowedTypes = ['pdf','jpg','jpeg','png']) {
    if ($file['error'] !== UPLOAD_ERR_OK) return false;
    
    // Semak MIME type sebenar
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    $allowedMime = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png'
    ];
    
    // Periksa sama ada MIME dibenarkan untuk sambungan yang diberikan
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedTypes)) return false;
    if (!isset($allowedMime[$ext]) || $allowedMime[$ext] !== $mime) {
        return false; // MIME tidak sepadan
    }
    
    // Sambungan dan MIME sah, teruskan...
    $newName = bin2hex(random_bytes(16)) . '.' . $ext;
    $destination = $targetDir . $newName;
    if (move_uploaded_file($file['tmp_name'], $destination)) {
        return $newName;
    }
    return false;
}

function getRequestStatusLabel($status) {
    $labels = ['pending'=>'Menunggu Kelulusan', 'approved'=>'Diluluskan', 'rejected'=>'Ditolak'];
    return $labels[$status] ?? $status;
}

function generateCSRF() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCSRF($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

require_once __DIR__ . '/security.php';

// ============================================
//  Log Aktiviti
// ============================================
function logActivity($action, $description = '', $userId = null) {
    global $pdo;
    if ($userId === null && isset($_SESSION['user_id'])) {
        $userId = $_SESSION['user_id'];
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$userId, $action, $description, $ip, $ua]);
}

// ============================================
//  Pagination Helper
// ============================================
function paginate($total, $perPage, $currentPage) {
    $totalPages = max(1, ceil($total / $perPage));
    $currentPage = max(1, min($currentPage, $totalPages));
    $offset = ($currentPage - 1) * $perPage;
    return ['totalPages' => $totalPages, 'currentPage' => $currentPage, 'offset' => $offset];
}

// ============================================
//  E-mel (dengan lampiran)
// ============================================
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function sendEmail($to, $subject, $body, $attachments = []) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_ENCRYPTION;
        $mail->Port       = SMTP_PORT;

        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;

        foreach ($attachments as $filePath) {
            if (file_exists($filePath)) {
                $mail->addAttachment($filePath);
            }
        }

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Email gagal dihantar ke $to: " . $mail->ErrorInfo);
        return false;
    }
}

// ============================================
//  Fungsi jana dokumen penerimaan (Akuan Terima & Aku Janji)
// ============================================
use PhpOffice\PhpWord\TemplateProcessor;

function generateAcceptanceDocuments($applicationId) {
    global $pdo;
    
    $stmt = $pdo->prepare("SELECT a.*, r.project_name, r.start_date, r.end_date, r.place, r.scope, r.supervisor_name, r.supervisor_email, r.applicant_name, r.applicant_email 
                           FROM applications a 
                           JOIN requests r ON a.request_id = r.id 
                           WHERE a.id = ?");
    $stmt->execute([$applicationId]);
    $data = $stmt->fetch();
    if (!$data) return false;

    function formatDateMalay($date) {
        $months = ['01'=>'Januari','02'=>'Februari','03'=>'Mac','04'=>'April','05'=>'Mei','06'=>'Jun',
                   '07'=>'Julai','08'=>'Ogos','09'=>'September','10'=>'Oktober','11'=>'November','12'=>'Disember'];
        $d = date('d', strtotime($date));
        $m = date('m', strtotime($date));
        $y = date('Y', strtotime($date));
        return $d . ' ' . $months[$m] . ' ' . $y;
    }

    $placeholders = [
        'NAMA_PELATIH'      => $data['name'],
        'NO_MATRIK'         => $data['matric'],
        'FAKULTI'           => $data['faculty'],
        'NAMA_PROJEK'       => $data['project_name'],
        'SKOP_KERJA'        => $data['scope'],
        'TEMPAT_BERTUGAS'   => $data['place'],
        'TARIKH_MULA'       => formatDateMalay($data['start_date']),
        'TARIKH_TAMAT'      => formatDateMalay($data['end_date']),
        'TARIKH_SURAT'      => formatDateMalay(date('Y-m-d')),
        'NAMA_PENYELIA'     => $data['supervisor_name'] ?: $data['applicant_name'],
        'EMEL_PENYELIA'     => $data['supervisor_email'] ?: $data['applicant_email'],
        'NO_IC'              => $data['ic'],
        'SEMESTER_TAHUN'    => 'Semester ' . $data['semester'] . ' / Tahun ' . $data['year_of_study'],
        'JENIS_LATIHAN'     => $data['project_name'],
        'ELAUN'            => 'RM 6 / Jam',
    ];

    $targetDir = '../uploads/acceptance_docs/';
    if (!is_dir($targetDir)) mkdir($targetDir, 0777, true);

    $file1 = null;
    $file2 = null;

    // Dokumen 1: Akuan Terima Tawaran
    $template1 = '../templates/akuan_terima_template.docx';
    if (file_exists($template1)) {
        $processor = new TemplateProcessor($template1);
        foreach ($placeholders as $key => $value) {
            $processor->setValue($key, $value);
        }
        $filename1 = 'Akuan_terima_' . $data['matric'] . '_' . date('Ymd_His') . '.docx';
        $path1 = $targetDir . $filename1;
        $processor->saveAs($path1);
        $file1 = $filename1;
    }

    // Dokumen 2: Aku Janji (Deklarasi)
    $template2 = '../templates/aku_janji_template.docx';
    if (file_exists($template2)) {
        $processor = new TemplateProcessor($template2);
        foreach ($placeholders as $key => $value) {
            $processor->setValue($key, $value);
        }
        $filename2 = 'Aku_janji_' . $data['matric'] . '_' . date('Ymd_His') . '.docx';
        $path2 = $targetDir . $filename2;
        $processor->saveAs($path2);
        $file2 = $filename2;
    }

    // Simpan ke database
    $update = $pdo->prepare("UPDATE applications 
                             SET acceptance_letter_file = ?, declaration_file = ? 
                             WHERE id = ?");
    $update->execute([$file1, $file2, $applicationId]);

    return ['acceptance_letter' => $file1, 'declaration' => $file2];
}

function getAppStatusLabel($status) {
    $labels = [
        'pending'    => 'Pelajar Baru Memohon',
        'shortlisted'=> 'Senarai Pendek',
        'selected'   => 'Pelajar Terpilih',
        'saved'      => 'Simpanan',
        'rejected'   => 'Pelajar Ditolak',
        'submitted'  => '📤 Telah Dihantar ke Jawatankuasa',  // 🔥 Status ini sekarang dicapai terus dari pelajar terima tawaran
        'appointed'  => '✅ Selesai - Berjaya Ditawarkan',
        'accepted'   => '📄 Terima Tawaran & Dokumen Siap',
        'notinterested'   => 'Pelajar Tolak Tawaran',
        'offer_accepted' => 'Pelajar Terima Tawaran (Perantaraan)',
        'cancelled'  => 'Dibatalkan – Pelajar Terima Tawaran Projek Lain',
        'pending_revival' => 'Dihidupkan Semula' // 🔥 TAMBAH
    ];
    return $labels[$status] ?? $status;
}

// ============================================
//  LABEL SEMESTER (Semester Pendek untuk 3)
// ============================================
function getSemesterLabel($semester) {
    if ($semester == 3) {
        return 'Semester Pendek';
    }
    return 'Sem ' . $semester;
}

// ============================================
//  Fungsi untuk semak status clock hari ini
// ============================================
function getTodayClockStatus($applicationId, $userId) {
    global $pdo;
    $today = date('Y-m-d');
    $stmt = $pdo->prepare("SELECT id, clock_in_time, clock_out_time, status 
                           FROM attendance_logs 
                           WHERE application_id = ? AND user_id = ? AND date = ? 
                           ORDER BY id DESC LIMIT 1");
    $stmt->execute([$applicationId, $userId, $today]);
    return $stmt->fetch();
}

function isProjectActive($applicationId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT r.end_date 
                           FROM applications a 
                           JOIN requests r ON a.request_id = r.id 
                           WHERE a.id = ?");
    $stmt->execute([$applicationId]);
    $result = $stmt->fetch();
    if (!$result) return false;
    return strtotime($result['end_date']) >= strtotime(date('Y-m-d'));
}

// ============================================
//  Fungsi kira jam mingguan (7 hari terkini)
// ============================================
function getWeeklyHours($pdo, $applicationId, $userId) {
    $startOfWeek = date('Y-m-d', strtotime('-7 days'));
    $stmt = $pdo->prepare("SELECT SUM(hours_worked) as total FROM attendance_logs 
                           WHERE application_id = ? AND user_id = ? 
                           AND date >= ? AND status = 'clocked_out'");
    $stmt->execute([$applicationId, $userId, $startOfWeek]);
    $result = $stmt->fetch();
    return $result['total'] ?? 0;
}

function getTotalHoursByApplication($applicationId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT SUM(hours_worked) as total FROM attendance_logs WHERE application_id = ? AND status = 'clocked_out'");
    $stmt->execute([$applicationId]);
    $result = $stmt->fetch();
    return $result['total'] ?? 0;
}

// ============================================
//  FUNGSI HELPER UNTUK DATA SENSITIF
// ============================================

/**
 * Set data sensitif (auto encrypt)
 */
function setSensitiveData($value) {
    if (empty($value)) return null;
    return encryptData($value);
}

/**
 * Get data sensitif (auto decrypt)
 */
function getSensitiveData($encryptedValue) {
    if (empty($encryptedValue)) return null;
    return decryptData($encryptedValue);
}

/**
 * Compare sensitive data with plain text
 */
function compareSensitiveData($plainText, $encryptedValue) {
    if (empty($plainText) || empty($encryptedValue)) return false;
    $decrypted = decryptData($encryptedValue);
    return $decrypted === $plainText;
}

// ============================================
//  LOGIN ATTEMPTS / RATE LIMITING
// ============================================

/**
 * Semak status login attempts untuk user
 * @param string $username
 * @return array { can_attempt: bool, remaining: int, blocked_until: string|null, message: string|null }
 */
function checkLoginAttempts($username) {
    global $pdo;
    
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    
    // Dapatkan rekod terkini
    $stmt = $pdo->prepare("SELECT * FROM login_attempts WHERE username = ? AND ip_address = ?");
    $stmt->execute([$username, $ip]);
    $record = $stmt->fetch();
    
    // Jika tiada rekod, boleh cuba
    if (!$record) {
        return [
            'can_attempt' => true,
            'remaining' => 5,
            'blocked_until' => null,
            'message' => null
        ];
    }
    
    // Jika sedang diblock
    if ($record['is_blocked'] == 1) {
        $now = new DateTime();
        $blockedUntil = new DateTime($record['blocked_until']);
        
        if ($now < $blockedUntil) {
            // Masih dalam tempoh block
            $remainingSeconds = $now->diff($blockedUntil)->s + ($now->diff($blockedUntil)->i * 60) + ($now->diff($blockedUntil)->h * 3600);
            $minutes = ceil($remainingSeconds / 60);
            
            return [
                'can_attempt' => false,
                'remaining' => 0,
                'blocked_until' => $record['blocked_until'],
                'message' => "⛔ Akaun anda telah dibekukan. Sila cuba lagi selepas {$minutes} minit."
            ];
        } else {
            // Tempoh block tamat - reset
            $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE username = ? AND ip_address = ?");
            $stmt->execute([$username, $ip]);
            
            return [
                'can_attempt' => true,
                'remaining' => 5,
                'blocked_until' => null,
                'message' => null
            ];
        }
    }
    
    // Tidak diblock - semak baki percubaan
    $attempts = (int)$record['attempts'];
    $remaining = 5 - $attempts;
    
    if ($remaining <= 0) {
        // Block user
        $blockedUntil = new DateTime('+5 minutes');
        $stmt = $pdo->prepare("UPDATE login_attempts SET is_blocked = 1, blocked_until = ? WHERE username = ? AND ip_address = ?");
        $stmt->execute([$blockedUntil->format('Y-m-d H:i:s'), $username, $ip]);
        
        return [
            'can_attempt' => false,
            'remaining' => 0,
            'blocked_until' => $blockedUntil->format('Y-m-d H:i:s'),
            'message' => "⛔ Terlalu banyak percubaan gagal. Akaun dibekukan selama 5 minit."
        ];
    }
    
    return [
        'can_attempt' => true,
        'remaining' => $remaining,
        'blocked_until' => null,
        'message' => "⚠️ Anda mempunyai {$remaining} percubaan lagi."
    ];
}

/**
 * Rekod percubaan login GAGAL
 * @param string $username
 */
function recordFailedAttempt($username) {
    global $pdo;
    
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $now = date('Y-m-d H:i:s');
    
    // Cek jika rekod wujud
    $stmt = $pdo->prepare("SELECT * FROM login_attempts WHERE username = ? AND ip_address = ?");
    $stmt->execute([$username, $ip]);
    $record = $stmt->fetch();
    
    if ($record) {
        // Update rekod sedia ada
        $stmt = $pdo->prepare("UPDATE login_attempts SET attempts = attempts + 1, last_attempt = ? WHERE username = ? AND ip_address = ?");
        $stmt->execute([$now, $username, $ip]);
    } else {
        // Rekod baharu
        $stmt = $pdo->prepare("INSERT INTO login_attempts (username, ip_address, attempts, last_attempt) VALUES (?, ?, 1, ?)");
        $stmt->execute([$username, $ip, $now]);
    }
}

/**
 * Clear login attempts selepas berjaya login (SUCCESS)
 * @param string $username
 */
function clearLoginAttempts($username) {
    global $pdo;
    
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    
    // Hapus rekod untuk username dan IP ini
    $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE username = ? AND ip_address = ?");
    $stmt->execute([$username, $ip]);
}

/**
 * Dapatkan baki percubaan untuk paparan
 * @param string $username
 * @return int
 */
function getRemainingAttempts($username) {
    global $pdo;
    
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    
    $stmt = $pdo->prepare("SELECT attempts FROM login_attempts WHERE username = ? AND ip_address = ? AND is_blocked = 0");
    $stmt->execute([$username, $ip]);
    $record = $stmt->fetch();
    
    if (!$record) {
        return 5;
    }
    
    return 5 - (int)$record['attempts'];
}

/**
 * Safe decrypt - jika data encrypted, decrypt. Jika tidak, return asal.
 */
function safeDecrypt($data) {
    if (empty($data)) {
        return null;
    }
    
    // Cuba decrypt
    $decrypted = decryptData($data);
    
    // Jika decrypt return null atau kosong, return data asal
    if (empty($decrypted)) {
        return $data;
    }
    
    // Jika decrypt return data yang sama (bermakna plain text), return data asal
    // TAPI jika data adalah base64 encrypted, return hasil decrypt
    if ($decrypted === $data) {
        // Ini mungkin plain text, return asal
        return $data;
    }
    
    return $decrypted;
}

function generateRandomPassword($length = 12) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()_+-=';
    $password = '';
    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $password;
}

// ============================================
//  FUNGSI SEMAK PERMOHONAN AKTIF PELAJAR
// ============================================

/**
 * Semak sama ada pelajar mempunyai permohonan aktif
 * @return array|false Data permohonan aktif atau false jika tiada
 */
function hasActiveApplication($pdo, $userId) {
    $stmt = $pdo->prepare("
        SELECT a.id, a.request_id, a.status, r.project_name, r.end_date
        FROM applications a 
        JOIN requests r ON a.request_id = r.id 
        WHERE a.user_id = ? 
        AND a.status IN ('offer_accepted', 'appointed', 'accepted', 'submitted')
        AND r.end_date >= CURDATE()
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    return $stmt->fetch();
}

// ============================================
//  🔥 PERUBAHAN 1: CANCEL OTHER APPLICATIONS (TUKAR KE 'PENDING')
// ============================================
/**
 * Batalkan semua permohonan lain untuk pelajar (TAPI tukar ke pending, bukan cancelled)
 * Ini membolehkan permohonan dihidupkan semula selepas projek aktif tamat.
 */
function cancelOtherApplications($pdo, $userId, $excludeAppId) {
    // Tukar kepada 'pending' supaya boleh diproses semula kemudian
    $stmt = $pdo->prepare("
        UPDATE applications 
        SET status = 'pending' 
        WHERE user_id = ? 
        AND id != ? 
        AND status IN ('selected', 'offer_accepted', 'saved')
    ");
    $result = $stmt->execute([$userId, $excludeAppId]);
    
    logActivity('CANCEL_OTHER_PENDING', "Permohonan lain untuk user $userId ditukar ke 'pending' (bukan 'cancelled')");
    return $result;
}

// ============================================
//  🔥 PERUBAHAN 2: HIDUPKAN SEMULA PERMOHONAN 'CANCELLED' 
// ============================================
/**
 * Hidupkan semula permohonan pelajar yang dibatalkan ('cancelled') 
 * kepada 'pending' jika projek masih aktif.
 * Fungsi ini akan dipanggil di apply.php dan dashboard.php.
 */
function reviveCancelledApplications($pdo, $userId) {
    // Cari semua permohonan 'cancelled' untuk projek yang masih aktif (belum tamat)
    $stmt = $pdo->prepare("
        SELECT a.id, r.end_date
        FROM applications a
        JOIN requests r ON a.request_id = r.id
        WHERE a.user_id = ? AND a.status = 'cancelled' AND r.end_date >= CURDATE()
    ");
    $stmt->execute([$userId]);
    $cancelled = $stmt->fetchAll();
    
    if (count($cancelled) > 0) {
        // Tukar status 'cancelled' kepada 'pending' untuk semua
        $update = $pdo->prepare("
            UPDATE applications 
            SET status = 'pending' 
            WHERE user_id = ? AND status = 'cancelled'
        ");
        $update->execute([$userId]);
        logActivity('REVIVE_CANCELLED', "Menghidupkan semula " . count($cancelled) . " permohonan 'cancelled' ke 'pending' untuk user $userId");
        return count($cancelled);
    }
    return 0;
}

/**
 * Semak sama ada pelajar boleh memohon kerja baharu
 */
function canStudentApply($pdo, $userId) {
    $active = hasActiveApplication($pdo, $userId);
    if (!$active) {
        return ['can_apply' => true, 'message' => ''];
    }
    
    // Semak sama ada projek aktif sudah tamat
    if (strtotime($active['end_date']) < strtotime(date('Y-m-d'))) {
        return ['can_apply' => true, 'message' => ''];
    }
    
    return [
        'can_apply' => false,
        'message' => "⚠️ Anda masih mempunyai permohonan aktif untuk projek <strong>" . htmlspecialchars($active['project_name']) . "</strong> sehingga " . date('d/m/Y', strtotime($active['end_date'])) . ". Sila tunggu projek tamat sebelum memohon kerja baharu."
    ];
}

/**
 * Auto-cancel applications that have expired (project start date has passed)
 * This prevents stale pending/saved/selected applications from clogging the system.
 */
function cleanupExpiredApplications($pdo) {
    // Cari semua permohonan yang statusnya masih 'pending', 'saved', atau 'selected'
    // tetapi projeknya sudah mula (start_date < CURDATE())
    $stmt = $pdo->prepare("
        UPDATE applications a
        JOIN requests r ON a.request_id = r.id
        SET a.status = 'cancelled'
        WHERE a.status IN ('pending', 'saved', 'selected')
        AND r.start_date < CURDATE()
    ");
    $stmt->execute();
    $affected = $stmt->rowCount();
    
    if ($affected > 0) {
        logActivity('SYSTEM_CLEANUP', "Auto-cancelled $affected expired applications (start_date passed)");
    }
    return $affected;
}

function getStudentPhase($status) {
    $phases = [
        'pending' => 1,
        'saved' => 1,
        'selected' => 2,
        'submitted' => 3,
        'appointed' => 4,
        'accepted' => 5,
        'rejected' => 0,
        'notinterested' => 0,
        'cancelled' => 0
    ];
    return $phases[$status] ?? 0;
}

function getPhaseLabel($phase) {
    $labels = [
        0 => 'Tiada Permohonan Aktif',
        1 => '📝 Mohon',
        2 => '📩 Tawaran Diterima',
        3 => '📤 Di JOC',
        4 => '✅ Dilantik',
        5 => '⏰ Rekod Kehadiran'
    ];
    return $labels[$phase] ?? 'Tidak Diketahui';
}

/**
 * Hantar emel reminder kepada staf dan admin tentang kekurangan pelatih
 */
function sendReminderEmail($pdo, $requestId, $needed, $current, $missing) {
    // Dapatkan maklumat projek
    $stmt = $pdo->prepare("SELECT r.*, u.name as staff_name, u.email as staff_email 
                           FROM requests r 
                           JOIN users u ON r.user_id = u.id 
                           WHERE r.id = ?");
    $stmt->execute([$requestId]);
    $request = $stmt->fetch();
    if (!$request) return false;

    $staffEmail = !empty($request['staff_email']) ? decryptData($request['staff_email']) : '';
    if (empty($staffEmail) || !filter_var($staffEmail, FILTER_VALIDATE_EMAIL)) {
        return false; // Email staff tidak sah
    }

    $subject = "PERINGATAN: Kekurangan bilangan pelatih untuk pengeluaran surat lantikan - " . $request['project_name'];
    $body = "
    <html>
    <head><meta charset='UTF-8'></head>
    <body style='font-family: Arial, sans-serif; background:#f4f7fc; padding:20px;'>
        <div style='max-width:600px; margin:auto; background:#fff; border-radius:12px; padding:30px; box-shadow:0 4px 12px rgba(0,0,0,0.08);'>
            <h2 style='color:#b22234;'>⚠️ Reminder Kuota Pelatih</h2>
            <p>Salam sejahtera <strong>" . htmlspecialchars($request['staff_name']) . "</strong>,</p>
            <p>Projek <strong>" . htmlspecialchars($request['project_name']) . "</strong> masih memerlukan <strong style='color:#b22234;'>$missing</strong> orang pelatih lagi untuk mencapai kuota yang ditetapkan/belum memberi respon Terima/Tolak tawaran.</p>
            <div style='background:#f8f9fa; padding:15px; border-radius:6px; margin:15px 0;'>
                <p><strong>Bilangan Diperlukan:</strong> $needed</p>
                <p><strong>Bilangan Sedia Ada (Dilantik/Dihantar):</strong> $current</p>
                <p><strong>Kekurangan:</strong> $missing</p>
            </div>
            <p>Sila hubungi pelajar yang telah dipilih.</p>
            <p><a href='" . BASE_URL . "requests/view.php?id=$requestId' style='display:inline-block; background:#1b4a7a; color:#fff; padding:10px 30px; border-radius:50px; text-decoration:none;'>Lihat Projek</a></p>
            <p style='font-size:12px; color:#888;'>Email ini dijana secara automatik. Jangan balas email ini.</p>
        </div>
    </body>
    </html>
    ";

    // Hantar kepada staff
    $sent = sendEmail($staffEmail, $subject, $body);

    // Hantar juga kepada semua admin
    $adminStmt = $pdo->query("SELECT email FROM users WHERE role = 'admin'");
    while ($admin = $adminStmt->fetch()) {
        $adminEmail = !empty($admin['email']) ? decryptData($admin['email']) : '';
        if (!empty($adminEmail) && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            sendEmail($adminEmail, $subject, $body);
        }
    }

    return $sent;
}

?>