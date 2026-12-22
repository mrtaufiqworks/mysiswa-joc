<?php
require_once '../includes/config.php';

// ============================================
//  1. Terima token
// ============================================
$token = $_GET['token'] ?? '';
if (empty($token)) {
    if (isset($_GET['request_id']) && is_numeric($_GET['request_id'])) {
        $id = (int)$_GET['request_id'];
        $stmt = $pdo->prepare("SELECT apply_token FROM requests WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row && $row['apply_token']) {
            redirect('applications/apply.php?token=' . $row['apply_token']);
        } else {
            die("Pautan permohonan tidak sah atau projek ini tidak aktif.");
        }
    } else {
        die("Pautan permohonan tidak sah.");
    }
}

// ============================================
//  2. Cari projek berdasarkan token
// ============================================
$stmt = $pdo->prepare("SELECT * FROM requests WHERE apply_token = ? AND status = 'approved'");
$stmt->execute([$token]);
$request = $stmt->fetch();
if (!$request) {
    die("Pautan permohonan tidak sah atau projek ini tidak aktif.");
}

$request_id = $request['id'];

// ============================================
//  2.5 Semak status tutup
// ============================================
if ($request['is_closed'] == 1) {
    die("Maaf, permohonan untuk projek ini telah ditutup oleh pihak FPJB.");
}

// ============================================
//  SEMAK LOGIN
// ============================================
if (!isLoggedIn()) {
    $_SESSION['apply_redirect_token'] = $token;
    $_SESSION['apply_redirect_url'] = 'applications/apply.php?token=' . $token;
    redirect('login.php');
}

if (!isStudent()) {
    die("Akses ditolak. Sila log masuk sebagai pelajar untuk memohon.");
}

// ============================================
//  🔥 PERUBAHAN: HIDUPKAN SEMULA PERMOHONAN 'CANCELLED' SEBELUM SEMAK
// ============================================
$revived = reviveCancelledApplications($pdo, $_SESSION['user_id']);
if ($revived > 0) {
    // Set mesej info, tapi jangan redirect. Biar pelajar nampak status berubah.
    $_SESSION['info_message'] = "🔔 " . $revived . " permohonan yang dibatalkan telah dihidupkan semula kerana projek masih aktif.";
}

// ============================================
//  SEMAK SAMA ADA PELAJAR SUDAH ADA PERMOHONAN AKTIF
// ============================================
$canApply = canStudentApply($pdo, $_SESSION['user_id']);
if (!$canApply['can_apply']) {
    ?>
    <div class="card" style="border-left:5px solid var(--danger); background:#fff8f8; padding:30px 25px; text-align:center;">
        <div style="font-size:4rem; margin-bottom:10px;">⛔</div>
        <h3 style="color:var(--danger); margin:0 0 12px 0;">Permohonan Tidak Dapat Diteruskan</h3>
        <div style="background:#fce4ec; padding:15px 20px; border-radius:4px; margin-bottom:20px; text-align:left;">
            <p style="margin:0; font-size:1rem; color:#b71c1c;">
                <?php echo $canApply['message']; ?>
            </p>
        </div>
        <div style="display:flex; gap:10px; justify-content:center; flex-wrap:wrap;">
            <a href="<?php echo BASE_URL; ?>dashboard.php" class="btn btn-secondary">⬅ Kembali ke Dashboard</a>
            <?php if ($activeApp = hasActiveApplication($pdo, $_SESSION['user_id'])): ?>
                <a href="<?php echo BASE_URL; ?>clock.php?id=<?php echo $activeApp['id']; ?>" class="btn btn-primary">📋 Lihat Rekod Kehadiran</a>
            <?php endif; ?>
        </div>
    </div>
    <?php
    include 'includes/footer.php';
    exit;
}

// ============================================
//  SENARAI BANK
// ============================================
$banks = [
    'Affin Bank',
    'Agrobank',
    'Alliance Bank',
    'AmBank',
    'Bank Islam',
    'Bank Muamalat',
    'Bank Rakyat',
    'Bank Simpanan Nasional (BSN)',
    'CIMB Bank',
    'Hong Leong Bank',
    'HSBC Bank',
    'Kuwait Finance House',
    'Maybank',
    'OCBC Bank',
    'Public Bank',
    'RHB Bank',
    'Standard Chartered',
    'United Overseas Bank (UOB)'
];

// ============================================
//  FUNGSI HELPER UNTUK DECRYPT DENGAN FALLBACK
// ============================================
function safeDecryptField($value) {
    if (empty($value)) return '';
    $decrypted = decryptData($value);
    if (!empty($decrypted) && preg_match('/^[A-Za-z0-9+\/=]+$/', $decrypted) && strlen($decrypted) > 30) {
        return '';
    }
    return $decrypted;
}

// ============================================
//  AMBIL DATA PENGGUNA & DECRYPT
// ============================================
$stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmtUser->execute([$_SESSION['user_id']]);
$user = $stmtUser->fetch();

if (!$user) {
    die("Data pengguna tidak dijumpai.");
}

$user['email'] = safeDecryptField($user['email'] ?? '');
$user['phone'] = safeDecryptField($user['phone'] ?? '');
$user['ic'] = safeDecryptField($user['ic'] ?? '');
$user['bank_account'] = safeDecryptField($user['bank_account'] ?? '');

// ============================================
//  SEMAK DATA NULL - PERLU LENGKAPKAN
// ============================================
$requiredFields = ['name', 'matric', 'ic', 'phone', 'email', 'semester', 'year_of_study', 'pngk', 'faculty', 'category', 'bank_name', 'bank_account'];
$missingFields = [];
$hasNullData = false;

foreach ($requiredFields as $field) {
    if (empty($user[$field])) {
        $missingFields[] = $field;
        $hasNullData = true;
    }
}

// ============================================
//  PROSES UPDATE DATA PELAJAR (jika ada null)
// ============================================
$updateSuccess = false;
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    
    $updateData = [
        'name' => trim($_POST['name'] ?? ''),
        'matric' => trim($_POST['matric'] ?? ''),
        'ic' => trim($_POST['ic'] ?? ''),
        'phone' => trim($_POST['phone'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'semester' => !empty($_POST['semester']) ? (int)$_POST['semester'] : null,
        'year_of_study' => !empty($_POST['year_of_study']) ? (int)$_POST['year_of_study'] : null,
        'pngk' => !empty($_POST['pngk']) ? (float)$_POST['pngk'] : null,
        'faculty' => trim($_POST['faculty'] ?? ''),
        'category' => trim($_POST['category'] ?? ''),
        'bank_name' => trim($_POST['bank_name'] ?? ''),
        'bank_account' => trim($_POST['bank_account'] ?? '')
    ];
    
    $errors = [];
    
    if (empty($updateData['name'])) $errors[] = "Nama penuh wajib diisi.";
    if (empty($updateData['matric'])) $errors[] = "No. Matrik wajib diisi.";
    if (empty($updateData['ic'])) $errors[] = "No. IC wajib diisi.";
    if (empty($updateData['phone'])) $errors[] = "No. Telefon wajib diisi.";
    if (empty($updateData['email']) || !filter_var($updateData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Emel yang sah wajib diisi.";
    }
    if (empty($updateData['semester']) || !in_array($updateData['semester'], [1, 2, 3])) {
        $errors[] = "Semester terkini wajib diisi (1-3).";
    }
    if (empty($updateData['year_of_study']) || !in_array($updateData['year_of_study'], [1, 2, 3, 4, 5])) {
        $errors[] = "Tahun pengajian wajib diisi (1-5).";
    }
    if (empty($updateData['pngk']) || $updateData['pngk'] < 2.50 || $updateData['pngk'] > 4.00) {
        $errors[] = "PNGK mestilah antara 2.50 dan 4.00.";
    }
    if (empty($updateData['faculty'])) $errors[] = "Fakulti wajib diisi.";
    if (empty($updateData['category']) || !in_array($updateData['category'], ['B40', 'M40', 'T20', 'OKU'])) {
        $errors[] = "Kategori golongan wajib diisi.";
    }
    if (empty($updateData['bank_name']) || !in_array($updateData['bank_name'], $banks)) {
        $errors[] = "Nama bank wajib diisi.";
    }
    if (empty($updateData['bank_account'])) $errors[] = "No. Akaun Bank wajib diisi.";
    
    if (empty($errors)) {
        $stmtUpdate = $pdo->prepare("
            UPDATE users SET 
                name = ?, matric = ?, ic = ?, phone = ?, email = ?,
                semester = ?, year_of_study = ?, pngk = ?, faculty = ?,
                category = ?, bank_name = ?, bank_account = ?
            WHERE id = ?
        ");
        $stmtUpdate->execute([
            $updateData['name'],
            $updateData['matric'],
            encryptData($updateData['ic']),
            encryptData($updateData['phone']),
            encryptData($updateData['email']),
            $updateData['semester'],
            $updateData['year_of_study'],
            $updateData['pngk'],
            $updateData['faculty'],
            $updateData['category'],
            $updateData['bank_name'],
            encryptData($updateData['bank_account']),
            $_SESSION['user_id']
        ]);
        
        logActivity('UPDATE_PROFILE', "Pelajar {$updateData['name']} mengemaskini profil sebelum memohon.");
        
        $stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmtUser->execute([$_SESSION['user_id']]);
        $user = $stmtUser->fetch();
        $user['email'] = safeDecryptField($user['email'] ?? '');
        $user['phone'] = safeDecryptField($user['phone'] ?? '');
        $user['ic'] = safeDecryptField($user['ic'] ?? '');
        $user['bank_account'] = safeDecryptField($user['bank_account'] ?? '');
        
        $updateSuccess = true;
        $hasNullData = false;
        $_SESSION['success_message'] = "✅ Profil anda telah dikemaskini. Sila teruskan permohonan.";
        
        redirect('applications/apply.php?token=' . $token);
        exit;
    } else {
        $_SESSION['profile_errors'] = $errors;
        redirect('applications/apply.php?token=' . $token);
        exit;
    }
}

$profileErrors = [];
if (isset($_SESSION['profile_errors'])) {
    $profileErrors = $_SESSION['profile_errors'];
    unset($_SESSION['profile_errors']);
}

$successMessage = '';
if (isset($_SESSION['success_message'])) {
    $successMessage = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

$isSuccess = isset($_GET['success']) && $_GET['success'] == 1;

$stmtCheck = $pdo->prepare("SELECT id FROM applications WHERE request_id = ? AND user_id = ?");
$stmtCheck->execute([$request_id, $_SESSION['user_id']]);
$existingApp = $stmtCheck->fetch();

$errors = [];
if (!$isSuccess && $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_application'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }

    $stmtCheckUser = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmtCheckUser->execute([$_SESSION['user_id']]);
    $checkUser = $stmtCheckUser->fetch();
    
    $checkFields = ['name', 'matric', 'ic', 'phone', 'email', 'semester', 'year_of_study', 'pngk', 'faculty', 'category', 'bank_name', 'bank_account'];
    $hasMissing = false;
    foreach ($checkFields as $f) {
        if (empty($checkUser[$f])) {
            $hasMissing = true;
            break;
        }
    }
    
    if ($hasMissing) {
        $errors[] = "Sila lengkapkan semua maklumat profil anda terlebih dahulu.";
    }

    $stmtCheck2 = $pdo->prepare("SELECT id FROM applications WHERE request_id = ? AND user_id = ?");
    $stmtCheck2->execute([$request_id, $_SESSION['user_id']]);
    if ($stmtCheck2->fetch()) {
        $errors[] = "Anda telah memohon untuk projek ini sebelum ini.";
    }

    $pngk = floatval($_POST['pngk'] ?? 0);
    if ($pngk < 2.50 || $pngk > 4.00) {
        $errors[] = "PNGK mestilah antara 2.50 dan 4.00.";
    }

    if (empty($errors)) {
        $fields = ['name','matric','ic','phone','email','semester','year_of_study','faculty','category','bank_name','bank_account'];
        $data = [];
        foreach ($fields as $f) {
            $data[$f] = trim($_POST[$f] ?? '');
        }
        $data['request_id'] = $request_id;
        $data['pngk'] = $pngk;
        $data['user_id'] = $_SESSION['user_id'];

        $bankFile = null;
        if (isset($_FILES['bank_statement']) && $_FILES['bank_statement']['error'] == UPLOAD_ERR_OK) {
            $bankFile = uploadFile($_FILES['bank_statement'], '../uploads/bank_statements/');
        }

        // 🔥 TAMBAH bank_name dalam INSERT
        $sql = "INSERT INTO applications (request_id, user_id, name, matric, ic, phone, email, semester, year_of_study, pngk, faculty, category, bank_name, bank_account, bank_statement_file)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $data['request_id'], 
            $data['user_id'], 
            $data['name'], 
            $data['matric'],
            encryptData($data['ic']), 
            encryptData($data['phone']), 
            encryptData($data['email']), 
            $data['semester'],
            $data['year_of_study'], 
            $data['pngk'], 
            $data['faculty'], 
            $data['category'],
            $data['bank_name'],
            encryptData($data['bank_account']), 
            $bankFile
        ]);

        logActivity('APPLY_STUDENT', "Pelajar {$data['name']} (ID: {$_SESSION['user_id']}) memohon untuk projek #$request_id");

        redirect('applications/apply.php?token=' . $token . '&success=1');
    }
}

include '../includes/header.php';
?>

<?php if ($isSuccess): ?>
    <div class="success">
        <strong>✅ Permohonan anda telah berjaya dihantar!</strong>
        <p style="margin-top:10px;">Terima kasih. Pihak kami akan memproses permohonan anda.</p>
    </div>
    <div style="text-align:center; margin:20px 0;">
        <a href="<?= BASE_URL ?>dashboard.php" class="btn btn-secondary">Kembali ke Dashboard</a>
    </div>

<?php elseif ($existingApp): ?>
    <div class="warning">
        <strong>⚠️ Anda telah memohon untuk projek ini sebelum ini.</strong>
        <p style="margin-top:10px;">Sila semak status permohonan anda di <a href="<?= BASE_URL ?>dashboard.php">Dashboard</a>.</p>
    </div>
    <div style="text-align:center; margin:20px 0;">
        <a href="<?= BASE_URL ?>dashboard.php" class="btn btn-secondary">Dashboard Saya</a>
    </div>

<?php else: ?>

    <?php if ($hasNullData): ?>
        <div class="warning" style="border-left-color:var(--warning);">
            <strong>⚠️ Maklumat Profil Tidak Lengkap</strong>
            <p style="margin-top:8px;">Sila lengkapkan semua maklumat di bawah sebelum memohon.</p>
        </div>
        
        <?php if ($profileErrors): ?>
            <div class="error">
                <ul style="margin:0; padding-left:20px;">
                <?php foreach ($profileErrors as $e): ?>
                    <li><?= htmlspecialchars($e) ?></li>
                <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        
        <?php if ($successMessage): ?>
            <div class="success"><?= htmlspecialchars($successMessage) ?></div>
        <?php endif; ?>
        
        <h2>📝 Lengkapkan Profil Anda</h2>
        <p style="margin-bottom:20px;">Sila lengkapkan semua maklumat di bawah sebelum meneruskan permohonan.</p>
        
        <form method="post" action="<?= BASE_URL ?>applications/apply.php?token=<?= $token ?>" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
            <input type="hidden" name="update_profile" value="1">
            
            <fieldset>
                <legend>Maklumat Peribadi</legend>
                
                <label>Nama Penuh <span style="color:var(--danger);">*</span>:</label>
                <input type="text" name="name" value="<?= htmlspecialchars($_POST['name'] ?? $user['name'] ?? '') ?>" required disabled>
                
                <label>No. Matrik <span style="color:var(--danger);">*</span>:</label>
                <input type="text" name="matric" value="<?= htmlspecialchars($_POST['matric'] ?? $user['matric'] ?? '') ?>" required disabled>
                
                <label>No. IC <span style="color:var(--danger);">*</span>:</label>
                <input type="text" name="ic" value="<?= htmlspecialchars($_POST['ic'] ?? $user['ic'] ?? '') ?>" required disabled>
                
                <label>No. Telefon <span style="color:var(--danger);">*</span>:</label>
                <input type="text" name="phone" value="<?= htmlspecialchars($_POST['phone'] ?? $user['phone'] ?? '') ?>" required disabled>
                
                <label>Emel <span style="color:var(--danger);">*</span>:</label>
                <input type="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? $user['email'] ?? '') ?>" required disabled>
                
                <label>Semester Terkini <span style="color:var(--danger);">*</span>:</label>
                <select name="semester" required disabled>
                    <option value="">-- Sila Pilih --</option>
                    <option value="1" <?= ($_POST['semester'] ?? $user['semester'] ?? '') == 1 ? 'selected' : '' ?>>Semester 1</option>
                    <option value="2" <?= ($_POST['semester'] ?? $user['semester'] ?? '') == 2 ? 'selected' : '' ?>>Semester 2</option>
                    <option value="3" <?= ($_POST['semester'] ?? $user['semester'] ?? '') == 3 ? 'selected' : '' ?>>Semester Pendek</option>
                </select>
                
                <label>Tahun Pengajian <span style="color:var(--danger);">*</span>:</label>
                <select name="year_of_study" required disabled>
                    <option value="">-- Sila Pilih --</option>
                    <option value="1" <?= ($_POST['year_of_study'] ?? $user['year_of_study'] ?? '') == 1 ? 'selected' : '' ?>>Tahun 1</option>
                    <option value="2" <?= ($_POST['year_of_study'] ?? $user['year_of_study'] ?? '') == 2 ? 'selected' : '' ?>>Tahun 2</option>
                    <option value="3" <?= ($_POST['year_of_study'] ?? $user['year_of_study'] ?? '') == 3 ? 'selected' : '' ?>>Tahun 3</option>
                    <option value="4" <?= ($_POST['year_of_study'] ?? $user['year_of_study'] ?? '') == 4 ? 'selected' : '' ?>>Tahun 4</option>
                    <option value="5" <?= ($_POST['year_of_study'] ?? $user['year_of_study'] ?? '') == 5 ? 'selected' : '' ?>>Tahun 5</option>
                </select>
                
                <label>PNGK Semasa (2.50 - 4.00) <span style="color:var(--danger);">*</span>:</label>
                <input type="number" step="0.01" name="pngk" min="2.50" max="4.00" value="<?= htmlspecialchars($_POST['pngk'] ?? $user['pngk'] ?? '') ?>" required disabled>
                
                <label>Fakulti <span style="color:var(--danger);">*</span>:</label>
                <select name="faculty" required disabled>
                    <option value="">-- Pilih Fakulti --</option>
                    <?php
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
                    $selectedFaculty = $_POST['faculty'] ?? $user['faculty'] ?? '';
                    foreach ($faculties as $f): ?>
                        <option value="<?= $f ?>" <?= $selectedFaculty == $f ? 'selected' : '' ?>><?= $f ?></option>
                    <?php endforeach; ?>
                </select>
                
                <label>Kategori Golongan <span style="color:var(--danger);">*</span>:</label>
                <select name="category" required disabled>
                    <option value="">-- Sila Pilih --</option>
                    <option value="B40" <?= ($_POST['category'] ?? $user['category'] ?? '') == 'B40' ? 'selected' : '' ?>>B40</option>
                    <option value="M40" <?= ($_POST['category'] ?? $user['category'] ?? '') == 'M40' ? 'selected' : '' ?>>M40</option>
                    <option value="T20" <?= ($_POST['category'] ?? $user['category'] ?? '') == 'T20' ? 'selected' : '' ?>>T20</option>
                    <option value="OKU" <?= ($_POST['category'] ?? $user['category'] ?? '') == 'OKU' ? 'selected' : '' ?>>OKU</option>
                </select>
                
                <label>Nama Bank <span style="color:var(--danger);">*</span>:</label>
                <select name="bank_name" required disabled>
                    <option value="">-- Sila Pilih Bank --</option>
                    <?php foreach ($banks as $bank): ?>
                        <option value="<?= $bank ?>" <?= ($_POST['bank_name'] ?? $user['bank_name'] ?? '') == $bank ? 'selected' : '' ?>><?= $bank ?></option>
                    <?php endforeach; ?>
                </select>
                
                <label>No. Akaun Bank <span style="color:var(--danger);">*</span>:</label>
                <input type="text" name="bank_account" value="<?= htmlspecialchars($_POST['bank_account'] ?? $user['bank_account'] ?? '') ?>" required disabled>
            </fieldset>
            
            <div style="text-align:center; margin:20px 0;">
                <button type="submit" class="btn btn-primary">💾 Kemaskini Profil & Teruskan</button>
            </div>
        </form>
        
    <?php else: ?>
    
        <h2>Permohonan Pelatih MySISWA@JoC</h2>
        <p><strong>Projek:</strong> <?= htmlspecialchars($request['project_name']) ?></p>
        <p><strong>Bilangan Pelatih Diperlukan:</strong> <?= $request['number_needed'] ?></p>
        <p><strong>Tempoh Lantikan:</strong> <?= $request['duration_days'] ?> hari</p>
        <p><strong>Skop Kerja:</strong> <?= htmlspecialchars($request['scope']) ?></p>

        <?php if (!empty($errors)): ?>
            <div class="error">
                <ul>
                <?php foreach ($errors as $e): ?>
                    <li><?= htmlspecialchars($e) ?></li>
                <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form style="margin-top:25px;" method="post" action="<?= BASE_URL ?>applications/apply.php?token=<?= $token ?>" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
            <input type="hidden" name="submit_application" value="1">
            
            <fieldset>
                <legend>Maklumat Diri</legend>
                <label>Nama Calon:</label>
                <input type="text" name="name" value="<?= htmlspecialchars($_POST['name'] ?? $user['name'] ?? '') ?>" required>

                <label>No. Matrik:</label>
                <input type="text" name="matric" value="<?= htmlspecialchars($_POST['matric'] ?? $user['matric'] ?? '') ?>" required>

                <label>No. IC:</label>
                <input type="text" name="ic" value="<?= htmlspecialchars($_POST['ic'] ?? $user['ic'] ?? '') ?>" required>

                <label>No. Telefon:</label>
                <input type="text" name="phone" value="<?= htmlspecialchars($_POST['phone'] ?? $user['phone'] ?? '') ?>" required>

                <label>Emel:</label>
                <input type="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? $user['email'] ?? '') ?>" required>

                <label>Semester Terkini:</label>
                <select name="semester" required>
                    <option value="">-- Sila Pilih --</option>
                    <option value="1" <?= ($_POST['semester'] ?? $user['semester'] ?? '') == 1 ? 'selected' : '' ?>>Semester 1</option>
                    <option value="2" <?= ($_POST['semester'] ?? $user['semester'] ?? '') == 2 ? 'selected' : '' ?>>Semester 2</option>
                    <option value="3" <?= ($_POST['semester'] ?? $user['semester'] ?? '') == 3 ? 'selected' : '' ?>>Semester Pendek</option>
                </select>

                <label>Tahun Pengajian:</label>
                <select name="year_of_study" required>
                    <option value="">-- Sila Pilih --</option>
                    <option value="1" <?= ($_POST['year_of_study'] ?? $user['year_of_study'] ?? '') == 1 ? 'selected' : '' ?>>Tahun 1</option>
                    <option value="2" <?= ($_POST['year_of_study'] ?? $user['year_of_study'] ?? '') == 2 ? 'selected' : '' ?>>Tahun 2</option>
                    <option value="3" <?= ($_POST['year_of_study'] ?? $user['year_of_study'] ?? '') == 3 ? 'selected' : '' ?>>Tahun 3</option>
                    <option value="4" <?= ($_POST['year_of_study'] ?? $user['year_of_study'] ?? '') == 4 ? 'selected' : '' ?>>Tahun 4</option>
                    <option value="5" <?= ($_POST['year_of_study'] ?? $user['year_of_study'] ?? '') == 5 ? 'selected' : '' ?>>Tahun 5</option>
                </select>

                <label>PNGK Semasa (2.50 - 4.00):</label>
                <input type="number" step="0.01" name="pngk" min="2.50" max="4.00" value="<?= htmlspecialchars($_POST['pngk'] ?? $user['pngk'] ?? '') ?>" required>

                <label>Fakulti:</label>
                <select name="faculty" required>
                    <option value="">-- Pilih Fakulti --</option>
                    <?php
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
                    $selectedFaculty = $_POST['faculty'] ?? $user['faculty'] ?? '';
                    foreach ($faculties as $f): ?>
                        <option value="<?= $f ?>" <?= $selectedFaculty == $f ? 'selected' : '' ?>><?= $f ?></option>
                    <?php endforeach; ?>
                </select>

                <label>Kategori Golongan:</label>
                <select name="category" required>
                    <option value="">-- Sila Pilih --</option>
                    <option value="B40" <?= ($_POST['category'] ?? $user['category'] ?? '') == 'B40' ? 'selected' : '' ?>>B40</option>
                    <option value="M40" <?= ($_POST['category'] ?? $user['category'] ?? '') == 'M40' ? 'selected' : '' ?>>M40</option>
                    <option value="T20" <?= ($_POST['category'] ?? $user['category'] ?? '') == 'T20' ? 'selected' : '' ?>>T20</option>
                    <option value="OKU" <?= ($_POST['category'] ?? $user['category'] ?? '') == 'OKU' ? 'selected' : '' ?>>OKU</option>
                </select>

                <label>Nama Bank:</label>
                <select name="bank_name" required>
                    <option value="">-- Sila Pilih Bank --</option>
                    <?php foreach ($banks as $bank): ?>
                        <option value="<?= $bank ?>" <?= ($_POST['bank_name'] ?? $user['bank_name'] ?? '') == $bank ? 'selected' : '' ?>><?= $bank ?></option>
                    <?php endforeach; ?>
                </select>

                <label>No. Akaun Bank:</label>
                <input type="text" name="bank_account" value="<?= htmlspecialchars($_POST['bank_account'] ?? $user['bank_account'] ?? '') ?>" required>

                <label>Salinan Penyata Akaun Bank (PDF/JPG/PNG):</label>
                <input type="file" name="bank_statement" accept=".pdf,.jpg,.jpeg,.png" required>
                <small style="display:block; color:var(--gray-600); margin-top:-2px; margin-bottom:8px;">Format PDF, JPG atau PNG. Saiz maksimum 5MB.</small>
            </fieldset>
            <div style="text-align:center; margin:20px 0;">
                <button type="submit">Hantar Permohonan</button>
            </div>
        </form>

        <div style="text-align:center; margin:20px 0;">
            <a href="<?= BASE_URL ?>index.php" class="btn btn-secondary">Kembali Laman Utama</a>
        </div>
        
    <?php endif; ?>

<?php endif; ?>

<?php include '../includes/footer.php'; ?>