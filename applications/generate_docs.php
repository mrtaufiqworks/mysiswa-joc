<?php
require_once '../includes/config.php';
require_once '../vendor/autoload.php';
use PhpOffice\PhpWord\TemplateProcessor;

if (!isLoggedIn()) redirect('login.php');

// ============================================
//  FUNGSI FORMAT TARIKH
// ============================================
function formatDateMalay($date) {
    if (empty($date) || $date == '0000-00-00') return '-';
    $months = ['01'=>'Januari','02'=>'Februari','03'=>'Mac','04'=>'April',
               '05'=>'Mei','06'=>'Jun','07'=>'Julai','08'=>'Ogos',
               '09'=>'September','10'=>'Oktober','11'=>'November','12'=>'Disember'];
    $d = date('d', strtotime($date));
    $m = $months[date('m', strtotime($date))];
    $y = date('Y', strtotime($date));
    return "$d $m $y";
}

$id = (int)($_GET['id'] ?? 0);
$type = $_GET['type'] ?? ''; 

// ============================================
//  DAPATKAN DATA PELAJAR
// ============================================
$stmt = $pdo->prepare("
    SELECT a.*, r.project_name, r.start_date, r.end_date, r.place, r.scope,
           r.user_id as staff_user_id, r.supervisor_name, r.supervisor_email,
           r.applicant_name, r.applicant_email
    FROM applications a 
    JOIN requests r ON a.request_id = r.id 
    WHERE a.id = ?
");
$stmt->execute([$id]);
$data = $stmt->fetch();

if (!$data) die("Dokumen tidak sah.");

// Semak kebenaran
$allowed = false;
if (isAdmin() || isHQ()) {
    $allowed = true;
} elseif (isStaff() && $data['staff_user_id'] == $_SESSION['user_id']) {
    $allowed = true;
} elseif (isStudent() && $data['user_id'] == $_SESSION['user_id']) {
    $allowed = true;
}
if (!$allowed) die("Anda tidak dibenarkan.");

// Status yang dibenarkan: appointed atau accepted
if (!in_array($data['status'], ['appointed', 'accepted'])) {
    die("Dokumen hanya tersedia untuk pelajar yang telah dilantik/diterima.");
}

// ============================================
//  TENTUKAN TEMPLATE
// ============================================
if ($type == 'akuan') {
    $templatePath = '../templates/akuan_terima_template.docx';
    $outputName = 'Akuan_Terima_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $data['name']) . '.docx';
} elseif ($type == 'akujanji') {
    $templatePath = '../templates/aku_janji_template.docx';
    $outputName = 'Aku_Janji_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $data['name']) . '.docx';
} else {
    die("Jenis dokumen tidak sah.");
}

// ============================================
//  SEMAK TEMPLATE
// ============================================
if (!file_exists($templatePath)) {
    die("❌ Template surat ($templatePath) tidak dijumpai.");
}

// ============================================
//  PROSES TEMPLATE
// ============================================
try {
    $templateProcessor = new TemplateProcessor($templatePath);
    
    // ============================================
    //  SET SEMUA PLACEHOLDER
    // ============================================
    $placeholders = [
        'NAMA_PELATIH' => $data['name'],
        'NO_IC' => decryptData($data['ic']),
        'NO_MATRIK' => $data['matric'],
        'JENIS_LATIHAN' => $data['project_name'],
        'TEMPAT' => $data['place'],
        'FAKULTI' => $data['faculty'],
        'ELAUN' => 'RM 6/jam',
        'SKOP_KERJA' => $data['scope'] ?? '',  // 🔥 GUNA TERUS DARI DATABASE
        'TEMPAT_BERTUGAS' => $data['place'],
        'TARIKH_SURAT' => formatDateMalay(date('Y-m-d')),
        'SEMESTER_TAHUN' => getSemesterLabel($data['semester'] ?? 0) . ' / Tahun ' . ($data['year_of_study'] ?? '?'),
        'NAMA_PENYELIA' => $data['supervisor_name'] ?: $data['applicant_name'],
        'EMEL_PENYELIA' => decryptData($data['supervisor_email'] ?: $data['applicant_email']),
        'TARIKH_MULA' => formatDateMalay($data['start_date']),
        'TARIKH_TAMAT' => formatDateMalay($data['end_date']),
        'TARIKH_TERIMA' => formatDateMalay($data['accepted_at'] ?? date('Y-m-d'))
    ];
    
    // Set setiap placeholder (SKOP_KERJA tanpa htmlspecialchars)
    foreach ($placeholders as $key => $value) {
        // JANGAN guna htmlspecialchars untuk SKOP_KERJA (supaya koma kekal)
        if ($key == 'SKOP_KERJA') {
            $templateProcessor->setValue($key, $value ?? '');
        } else {
            $safeValue = htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
            $templateProcessor->setValue($key, $safeValue);
        }
    }
    
    // ============================================
    //  OUTPUT
    // ============================================
    header("Content-Description: File Transfer");
    header('Content-Disposition: attachment; filename="' . $outputName . '"');
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Transfer-Encoding: binary');
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Expires: 0');
    
    $templateProcessor->saveAs('php://output');
    exit;
    
} catch (Exception $e) {
    die("❌ Ralat menjana dokumen: " . $e->getMessage());
}
?>