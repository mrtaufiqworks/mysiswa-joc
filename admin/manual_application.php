<?php
// ============================================
//  MANUAL KEY IN APPLICATIONS (ADMIN ONLY)
//  File: admin/manual_application.php
// ============================================
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../includes/config.php';
if (!isAdmin()) redirect('login.php');

// ============================================
//  SENARAI BANK
// ============================================
$banks = [
    'Affin Bank', 'Agrobank', 'Alliance Bank', 'AmBank', 'Bank Islam',
    'Bank Muamalat', 'Bank Rakyat', 'Bank Simpanan Nasional (BSN)',
    'CIMB Bank', 'Hong Leong Bank', 'HSBC Bank', 'Kuwait Finance House',
    'Maybank', 'OCBC Bank', 'Public Bank', 'RHB Bank',
    'Standard Chartered', 'United Overseas Bank (UOB)'
];

// ============================================
//  SENARAI FAKULTI
// ============================================
$faculties = [
    'FAKULTI KEJURUTERAAN',
    'FAKULTI PENGAJIAN & PENGURUSAN PERTAHANAN',
    'FAKULTI PERUBATAN & KESIHATAN PERTAHANAN',
    'FAKULTI SAINS & TEKNOLOGI PERTAHANAN',
    'AKADEMI KECERGASAN PERTAHANAN',
    'AKADEMI PENGAJIAN PERTAHANAN ISLAM',
    'PUSAT ASASI PERTAHANAN',
    'PUSAT BAHASA'
];

function safeDecryptField($value) {
    if (empty($value)) return '';
    $decrypted = decryptData($value);
    if (!empty($decrypted) && preg_match('/^[A-Za-z0-9+\/=]+$/', $decrypted) && strlen($decrypted) > 30) {
        return '';
    }
    return $decrypted;
}

// ============================================
//  DAPATKAN SENARAI PROJEK
// ============================================
$stmtProj = $pdo->query("SELECT id, project_name, status FROM requests ORDER BY id DESC");
$projects = $stmtProj->fetchAll();

// ============================================
//  DAPATKAN SENARAI PELAJAR SEDIA ADA
// ============================================
$stmtStudents = $pdo->query("SELECT id, username, name, matric FROM users WHERE role = 'student' ORDER BY name ASC");
$students = $stmtStudents->fetchAll();

$selectedRequestId = isset($_GET['request_id']) ? (int)$_GET['request_id'] : 0;
$selectedStudentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$message = '';
$error = '';

// ============================================
//  AUTO POPULATE
// ============================================
$studentData = [];
if ($selectedStudentId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'student'");
    $stmt->execute([$selectedStudentId]);
    $user = $stmt->fetch();
    if ($user) {
        $studentData = [
            'name' => $user['name'],
            'matric' => $user['matric'],
            'ic' => safeDecryptField($user['ic']),
            'phone' => safeDecryptField($user['phone']),
            'email' => safeDecryptField($user['email']),
            'semester' => $user['semester'],
            'year_of_study' => $user['year_of_study'],
            'pngk' => $user['pngk'],
            'faculty' => $user['faculty'],
            'category' => $user['category'],
            'bank_name' => $user['bank_name'],
            'bank_account' => safeDecryptField($user['bank_account'])
        ];
    }
}

// ============================================
//  PROSES SUBMIT
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_application'])) {
    // Prevent duplicate (server-side)
    if (isset($_SESSION['mki_submitting']) && $_SESSION['mki_submitting'] === true) {
        $error = "⏳ Permintaan sedang diproses. Sila tunggu.";
    } else {
        $_SESSION['mki_submitting'] = true;

        if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
            unset($_SESSION['mki_submitting']);
            die("CSRF token tidak sah.");
        }

        $request_id = (int)$_POST['request_id'];
        $user_id = !empty($_POST['user_id']) ? (int)$_POST['user_id'] : null;
        $name = trim($_POST['name'] ?? '');
        $matric = trim($_POST['matric'] ?? '');
        $ic = trim($_POST['ic'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $semester = !empty($_POST['semester']) ? (int)$_POST['semester'] : null;
        $year_of_study = !empty($_POST['year_of_study']) ? (int)$_POST['year_of_study'] : null;
        $pngk = !empty($_POST['pngk']) ? (float)$_POST['pngk'] : null;
        $faculty = trim($_POST['faculty'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $bank_name = trim($_POST['bank_name'] ?? '');
        $bank_account = trim($_POST['bank_account'] ?? '');
        $status = 'pending';

        $bankFile = null;
        if (isset($_FILES['bank_statement']) && $_FILES['bank_statement']['error'] == UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/../uploads/bank_statements/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
            $bankFile = uploadFile($_FILES['bank_statement'], $uploadDir);
            if (!$bankFile) {
                $error = "Gagal memuat naik penyata bank.";
            }
        }

        $errors = [];
        if (empty($request_id)) $errors[] = "Projek wajib dipilih.";
        if (empty($name)) $errors[] = "Nama pelajar wajib diisi.";
        if (empty($matric)) $errors[] = "No. Matrik wajib diisi.";

        // Optional fields validation
        if (!empty($ic)) {
            $icClean = preg_replace('/[^0-9]/', '', $ic);
            if (strlen($icClean) !== 12) $errors[] = "No. IC mestilah 12 digit nombor.";
        }
        if (!empty($phone)) {
            $phoneClean = preg_replace('/[^0-9]/', '', $phone);
            if (strlen($phoneClean) < 10 || strlen($phoneClean) > 11) $errors[] = "No. Telefon mestilah 10-11 digit.";
            if (!preg_match('/^0[0-9]{9,10}$/', $phoneClean)) $errors[] = "No. Telefon mestilah bermula dengan 0.";
        }
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Format emel tidak sah.";
        if (!empty($semester) && !in_array($semester, [1,2,3])) $errors[] = "Semester mestilah 1, 2, atau 3.";
        if (!empty($year_of_study) && !in_array($year_of_study, [1,2,3,4,5])) $errors[] = "Tahun pengajian mestilah 1-5.";
        if (!empty($pngk) && ($pngk < 2.50 || $pngk > 4.00)) $errors[] = "PNGK mestilah antara 2.50 dan 4.00.";
        if (!empty($category) && !in_array($category, ['B40','M40','T20','OKU'])) $errors[] = "Kategori golongan tidak sah.";
        if (!empty($bank_name) && !in_array($bank_name, $banks)) $errors[] = "Nama bank tidak sah.";

        // Duplicate check
        if (empty($errors)) {
            $duplicateCheck = $pdo->prepare("SELECT id FROM applications WHERE request_id = ? AND (matric = ? OR user_id = ?)");
            $duplicateCheck->execute([$request_id, $matric, $user_id]);
            if ($duplicateCheck->fetch()) {
                $errors[] = "Pelajar ini sudah memohon untuk projek ini.";
            }
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                $insertStmt = $pdo->prepare("
                    INSERT INTO applications (
                        request_id, user_id, name, matric, ic, phone, email,
                        semester, year_of_study, pngk, faculty, category,
                        bank_name, bank_account, bank_statement_file, status, applied_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");

                $insertStmt->execute([
                    $request_id,
                    $user_id,
                    $name,
                    $matric,
                    !empty($ic) ? encryptData($ic) : null,
                    !empty($phone) ? encryptData($phone) : null,
                    !empty($email) ? encryptData($email) : null,
                    $semester,
                    $year_of_study,
                    $pngk,
                    $faculty,
                    $category,
                    $bank_name,
                    !empty($bank_account) ? encryptData($bank_account) : null,
                    $bankFile,
                    $status
                ]);

                $pdo->commit();
                logActivity('ADMIN_MKI_APP', "Admin " . $_SESSION['name'] . " menambah permohonan untuk pelajar $name ke projek #$request_id");
                $message = "✅ Permohonan berjaya ditambah untuk pelajar <strong>$name</strong> ke projek #$request_id.";

                // Reset
                $studentData = [];
                $selectedStudentId = 0;

            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "❌ Ralat: " . $e->getMessage();
                logActivity('ADMIN_MKI_APP_ERROR', "Gagal tambah permohonan: " . $e->getMessage());
            }
        } else {
            $error = implode('<br>', $errors);
        }

        unset($_SESSION['mki_submitting']);
    }
}

include '../includes/header.php';
?>

<h2>📝 Manual Key In Permohonan Pelajar</h2>

<?php if ($message): ?>
    <div class="success"><?= $message ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="error"><?= $error ?></div>
<?php endif; ?>

<div style="display:flex; flex-wrap:wrap; gap:30px;">

    <div style="flex:1; min-width:250px;">
        <div class="card">
            <h3>Pilih Projek</h3>
            <form method="get" action="<?= BASE_URL ?>admin/manual_application.php">
                <select name="request_id" style="width:100%; padding:10px; border-radius:6px; border:1px solid var(--gray-300);" onchange="this.form.submit()">
                    <option value="">-- Pilih Projek --</option>
                    <?php foreach ($projects as $p): ?>
                        <option value="<?= $p['id'] ?>" <?= $selectedRequestId == $p['id'] ? 'selected' : '' ?>>
                            #<?= $p['id'] ?> - <?= htmlspecialchars($p['project_name']) ?> (<?= $p['status'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <?php if ($selectedRequestId > 0): ?>
        <div class="card" style="margin-top:15px;">
            <h3>Pilih Pelajar Sedia Ada</h3>
            <form method="get" action="<?= BASE_URL ?>admin/manual_application.php">
                <input type="hidden" name="request_id" value="<?= $selectedRequestId ?>">
                <select name="student_id" style="width:100%; padding:10px; border-radius:6px; border:1px solid var(--gray-300);" onchange="this.form.submit()">
                    <option value="">-- Pilih Pelajar --</option>
                    <?php foreach ($students as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= $selectedStudentId == $s['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($s['name']) ?> (<?= htmlspecialchars($s['matric']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <small style="display:block; color:var(--gray-500); margin-top:8px;">Pilih pelajar untuk autofill.</small>
        </div>
        <?php endif; ?>
    </div>

    <div style="flex:2; min-width:400px;">
        <?php if ($selectedRequestId > 0): ?>
        <div class="card">
            <h3>Isi Maklumat Permohonan</h3>
            <form method="post" action="<?= BASE_URL ?>admin/manual_application.php" enctype="multipart/form-data" id="mkiForm">
                <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                <input type="hidden" name="submit_application" value="1">
                <input type="hidden" name="request_id" value="<?= $selectedRequestId ?>">
                <input type="hidden" name="user_id" id="user_id" value="<?= $selectedStudentId ?>">

                <fieldset>
                    <legend>Maklumat Pelajar</legend>

                    <label>Nama Penuh <span style="color:var(--danger);">*</span>:</label>
                    <input type="text" name="name" id="name" value="<?= htmlspecialchars($studentData['name'] ?? '') ?>" required>

                    <label>No. Matrik <span style="color:var(--danger);">*</span>:</label>
                    <input type="text" name="matric" id="matric" value="<?= htmlspecialchars($studentData['matric'] ?? '') ?>" required>

                    <label>No. IC:</label>
                    <input type="text" name="ic" id="ic" value="<?= htmlspecialchars($studentData['ic'] ?? '') ?>" placeholder="Contoh: 000101-10-1234">

                    <label>No. Telefon:</label>
                    <input type="text" name="phone" id="phone" value="<?= htmlspecialchars($studentData['phone'] ?? '') ?>">

                    <label>Emel:</label>
                    <input type="email" name="email" id="email" value="<?= htmlspecialchars($studentData['email'] ?? '') ?>">

                    <label>Semester Terkini:</label>
                    <select name="semester" id="semester">
                        <option value="">-- Pilihan --</option>
                        <option value="1" <?= ($studentData['semester'] ?? '') == 1 ? 'selected' : '' ?>>Semester 1</option>
                        <option value="2" <?= ($studentData['semester'] ?? '') == 2 ? 'selected' : '' ?>>Semester 2</option>
                        <option value="3" <?= ($studentData['semester'] ?? '') == 3 ? 'selected' : '' ?>>Semester Pendek</option>
                    </select>

                    <label>Tahun Pengajian:</label>
                    <select name="year_of_study" id="year_of_study">
                        <option value="">-- Pilihan --</option>
                        <option value="1" <?= ($studentData['year_of_study'] ?? '') == 1 ? 'selected' : '' ?>>Tahun 1</option>
                        <option value="2" <?= ($studentData['year_of_study'] ?? '') == 2 ? 'selected' : '' ?>>Tahun 2</option>
                        <option value="3" <?= ($studentData['year_of_study'] ?? '') == 3 ? 'selected' : '' ?>>Tahun 3</option>
                        <option value="4" <?= ($studentData['year_of_study'] ?? '') == 4 ? 'selected' : '' ?>>Tahun 4</option>
                        <option value="5" <?= ($studentData['year_of_study'] ?? '') == 5 ? 'selected' : '' ?>>Tahun 5</option>
                    </select>

                    <label>PNGK:</label>
                    <input type="number" step="0.01" name="pngk" id="pngk" min="2.50" max="4.00" value="<?= htmlspecialchars($studentData['pngk'] ?? '') ?>">

                    <label>Fakulti:</label>
                    <select name="faculty" id="faculty">
                        <option value="">-- Pilihan --</option>
                        <?php foreach ($faculties as $f): ?>
                            <option value="<?= $f ?>" <?= ($studentData['faculty'] ?? '') == $f ? 'selected' : '' ?>><?= $f ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label>Kategori Golongan:</label>
                    <select name="category" id="category">
                        <option value="">-- Pilihan --</option>
                        <option value="B40" <?= ($studentData['category'] ?? '') == 'B40' ? 'selected' : '' ?>>B40</option>
                        <option value="M40" <?= ($studentData['category'] ?? '') == 'M40' ? 'selected' : '' ?>>M40</option>
                        <option value="T20" <?= ($studentData['category'] ?? '') == 'T20' ? 'selected' : '' ?>>T20</option>
                        <option value="OKU" <?= ($studentData['category'] ?? '') == 'OKU' ? 'selected' : '' ?>>OKU</option>
                    </select>

                    <label>Nama Bank:</label>
                    <select name="bank_name" id="bank_name">
                        <option value="">-- Pilihan --</option>
                        <?php foreach ($banks as $bank): ?>
                            <option value="<?= $bank ?>" <?= ($studentData['bank_name'] ?? '') == $bank ? 'selected' : '' ?>><?= $bank ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label>No. Akaun Bank:</label>
                    <input type="text" name="bank_account" id="bank_account" value="<?= htmlspecialchars($studentData['bank_account'] ?? '') ?>">

                    <label>Penyata Bank (PDF/JPG/PNG):</label>
                    <input type="file" name="bank_statement" accept=".pdf,.jpg,.jpeg,.png">
                </fieldset>

                <div style="text-align:center; margin:20px 0;">
                    <!-- 🔥 BUTANG TANPA JAVASCRIPT – SERVER-SIDE SAHAJA -->
                    <button type="submit" id="submitBtn" class="btn btn-primary">💾 Tambah Permohonan</button>
                    <a href="<?= BASE_URL ?>admin/manual_application.php" class="btn btn-secondary">Reset</a>
                </div>
            </form>
        </div>
        <?php else: ?>
            <div class="info">
                <p>Sila pilih projek dari senarai di sebelah kiri.</p>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- JavaScript untuk formatting sahaja (tanpa disable button) -->
<script>
// IC formatting
document.getElementById('ic')?.addEventListener('input', function(e) {
    var value = this.value.replace(/[^0-9]/g, '');
    var formatted = '';
    if (value.length > 0) formatted += value.substring(0, 6);
    if (value.length > 6) formatted += '-' + value.substring(6, 8);
    if (value.length > 8) formatted += '-' + value.substring(8, 12);
    this.value = formatted;
});

// Phone only digits
document.querySelector('input[name="phone"]')?.addEventListener('input', function(e) {
    this.value = this.value.replace(/[^0-9]/g, '');
});

// Matric only digits
document.querySelector('input[name="matric"]')?.addEventListener('input', function(e) {
    this.value = this.value.replace(/[^0-9]/g, '').substring(0, 7);
});

// Bank account only digits
document.querySelector('input[name="bank_account"]')?.addEventListener('input', function(e) {
    this.value = this.value.replace(/[^0-9]/g, '');
});
</script>

<?php include '../includes/footer.php'; ?>