<?php
// ============================================
//  SET MEMORY & TIME LIMIT
// ============================================
ini_set('memory_limit', '512M');
set_time_limit(600);
error_reporting(E_ALL);
ini_set('display_errors', 0);

if (ob_get_level()) ob_end_clean();

require_once '../includes/config.php';
if (!isAdmin() && !isHQ()) redirect('login.php');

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

// ============================================
//  SEMAK PARAMETER
// ============================================
$request_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($request_id <= 0) die("ID permohonan tidak sah.");

// Semak projek
$stmtProj = $pdo->prepare("SELECT * FROM requests WHERE id = ?");
$stmtProj->execute([$request_id]);
$project = $stmtProj->fetch();
if (!$project) die("Projek tidak dijumpai.");

// Semak template
$templatePath = '../templates/surat_lantikan_template.docx';
if (!file_exists($templatePath)) die("❌ Template tidak dijumpai.");
if (filesize($templatePath) < 5000) die("❌ Template rosak.");

require_once '../vendor/autoload.php';
use PhpOffice\PhpWord\TemplateProcessor;

// ============================================
//  DAPATKAN PELAJAR (APPOINTED / ACCEPTED)
// ============================================
$stmt = $pdo->prepare("
    SELECT a.*, r.id AS request_id, r.project_name,
           r.start_date, r.end_date, r.place, r.scope,
           r.supervisor_name, r.supervisor_email,
           r.applicant_name, r.applicant_email
    FROM applications a
    JOIN requests r ON a.request_id = r.id
    WHERE a.request_id = ? AND a.status IN ('appointed', 'accepted')
    ORDER BY a.name ASC
");
$stmt->execute([$request_id]);
$students = $stmt->fetchAll();

if (count($students) == 0) die("Tiada pelajar yang telah dilantik/diterima.");

logActivity('LETTERS_ONLY_START', "Projek #$request_id, " . count($students) . " pelajar");

// ============================================
//  BUAT FOLDER SEMENTARA
// ============================================
$tempBase = __DIR__ . '/../tmp';
if (!is_dir($tempBase)) mkdir($tempBase, 0777, true);
$tempDir = $tempBase . '/surat_' . time() . '_' . uniqid();
if (!mkdir($tempDir, 0777, true)) die("❌ Gagal buat folder sementara.");

// ============================================
//  PROSES SETIAP PELAJAR (TIADA EMAIL, TIADA UPDATE STATUS)
// ============================================
$generatedFiles = [];
$failedStudents = [];

foreach ($students as $student) {
    try {
        $templateProcessor = new TemplateProcessor($templatePath);

        $icDecrypted = !empty($student['ic']) ? decryptData($student['ic']) : '-';
        $supervisorEmail = !empty($student['supervisor_email']) ? decryptData($student['supervisor_email']) : '';
        $applicantEmail = !empty($student['applicant_email']) ? decryptData($student['applicant_email']) : '';

        $placeholders = [
            'NAMA_PELATIH' => $student['name'] ?? '-',
            'NO_IC' => $icDecrypted,
            'NO_MATRIK' => $student['matric'] ?? '-',
            'FAKULTI' => $student['faculty'] ?? '-',
            'TARIKH_SURAT' => formatDateMalay(date('Y-m-d')),
            'JENIS_LATIHAN' => $student['project_name'] ?? '-',
            'SKOP_KERJA' => $student['scope'] ?? '-',
            'TEMPAT_BERTUGAS' => $student['place'] ?? '-',
            'ELAUN' => 'RM 6 / Jam',
            'TARIKH_MULA' => formatDateMalay($student['start_date']),
            'TARIKH_TAMAT' => formatDateMalay($student['end_date']),
            'SEMESTER_TAHUN' => getSemesterLabel($student['semester'] ?? 0) . ' / Tahun ' . ($student['year_of_study'] ?? '?'),
            'NAMA_PENYELIA' => ($student['supervisor_name'] ?? $student['applicant_name']) ?: '-',
            'EMEL_PENYELIA' => $supervisorEmail ?: $applicantEmail ?: '-'
        ];

        foreach ($placeholders as $key => $value) {
            $templateProcessor->setValue($key, (string)$value);
        }

        $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $student['name']);
        $docxPath = $tempDir . '/' . $safeName . '.docx';
        $templateProcessor->saveAs($docxPath);
        unset($templateProcessor);

        if (file_exists($docxPath) && filesize($docxPath) > 1000) {
            $generatedFiles[] = [
                'name' => $student['name'],
                'file' => basename($docxPath)
            ];
            logActivity('LETTERS_ONLY_CREATED', "{$student['name']} - " . basename($docxPath));
        } else {
            $failedStudents[] = $student['name'];
            logActivity('LETTERS_ONLY_FAILED', "{$student['name']} - saiz fail " . (file_exists($docxPath) ? filesize($docxPath) : 0));
            @unlink($docxPath);
        }

    } catch (Exception $e) {
        $failedStudents[] = $student['name'];
        logActivity('LETTERS_ONLY_ERROR', "{$student['name']}: " . $e->getMessage());
    }
}

// ============================================
//  PAPAR HALAMAN DENGAN SENARAI LINK DOWNLOAD
// ============================================
include '../includes/header.php';
?>

<style>
.download-list {
    margin: 20px 0;
}
.download-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 15px;
    border-bottom: 1px solid var(--gray-200);
}
.download-item:hover {
    background: var(--gray-50);
}
.download-item .name {
    font-weight: 500;
}
.download-item .btn {
    padding: 4px 16px;
    font-size: 0.8rem;
}
.summary-box {
    background: var(--gray-50);
    border-radius: var(--border-radius);
    padding: 20px;
    margin-bottom: 20px;
    border-left: 4px solid var(--primary);
}
.summary-box .count {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--primary);
}
</style>

<h2>📄 Muat Turun Surat Lantikan (Semula) - <?= htmlspecialchars($project['project_name']) ?></h2>

<div class="summary-box">
    <p>
        <span class="count"><?= count($generatedFiles) ?></span> surat berjaya dijana
        <?php if (count($failedStudents) > 0): ?>
            <span style="color:var(--danger);">| <?= count($failedStudents) ?> gagal</span>
        <?php endif; ?>
    </p>
    <?php if (count($failedStudents) > 0): ?>
        <p style="color:var(--danger); font-size:0.9rem;">
            ⚠️ Gagal untuk: <?= implode(', ', $failedStudents) ?>
        </p>
    <?php endif; ?>
    <p style="font-size:0.85rem; color:var(--gray-600);">
        💡 Ini adalah surat untuk pelajar yang telah <strong>dilantik/diterima</strong>. Tiada email baru akan dihantar dan status tidak berubah.
    </p>
</div>

<?php if (count($generatedFiles) > 0): ?>
    <div class="download-list">
        <?php foreach ($generatedFiles as $file): ?>
            <div class="download-item">
                <span class="name">📄 <?= htmlspecialchars($file['name']) ?></span>
                <a href="<?= BASE_URL ?>admin/download_letter.php?file=<?= urlencode($file['file']) ?>" 
                   class="btn btn-sm btn-primary">
                    ⬇️ Muat Turun
                </a>
            </div>
        <?php endforeach; ?>
    </div>
    
    <div style="text-align:center; margin-top:20px;">
        <a href="<?= BASE_URL ?>admin/submitted_candidates.php" class="btn btn-secondary">Kembali ke Senarai</a>
    </div>
    
<?php else: ?>
    <div class="error">
        <p>❌ Tiada surat berjaya dijana. Sila semak log aktiviti.</p>
    </div>
    <div style="text-align:center; margin-top:20px;">
        <a href="<?= BASE_URL ?>admin/submitted_candidates.php" class="btn btn-secondary">Kembali ke Senarai</a>
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>