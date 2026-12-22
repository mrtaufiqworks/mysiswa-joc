<?php
require_once 'includes/config.php';
if (!isLoggedIn()) redirect('login.php');
if (!isStudent()) redirect('dashboard.php');

// ============================================
//  SEMAK PROFIL LENGKAP? JIKA LENGKAP, REDIRECT
// ============================================
$stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmtUser->execute([$_SESSION['user_id']]);
$user = $stmtUser->fetch();

// Decrypt data
$user['email'] = !empty($user['email']) ? decryptData($user['email']) : '';
$user['phone'] = !empty($user['phone']) ? decryptData($user['phone']) : '';
$user['ic'] = !empty($user['ic']) ? decryptData($user['ic']) : '';
$user['bank_account'] = !empty($user['bank_account']) ? decryptData($user['bank_account']) : '';

// Semak sama ada profil lengkap
$requiredFields = ['name', 'matric', 'ic', 'phone', 'email', 'semester', 'year_of_study', 'pngk', 'faculty', 'category', 'bank_name', 'bank_account'];
$allFilled = true;
foreach ($requiredFields as $f) {
    if (empty($user[$f])) {
        $allFilled = false;
        break;
    }
}

if ($allFilled) {
    $_SESSION['info_message'] = "✅ Profil anda sudah lengkap.";
    redirect('dashboard.php');
}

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
//  PROSES UPDATE PROFIL
// ============================================
$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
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

    // Validation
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
    $dupLabels = ['email' => 'Emel', 'phone' => 'No. Telefon', 'ic' => 'No. IC', 'bank_account' => 'No. Akaun Bank'];
    foreach (findDuplicateFields($pdo, array_intersect_key($updateData, $dupLabels), (int)$_SESSION['user_id']) as $field) {
        $errors[] = $dupLabels[$field] . " telah digunakan oleh akaun lain.";
    }

    if (empty($errors)) {
        // 🔐 ENCRYPT sebelum update users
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

        // ============================================
        //  UPDATE APPLICATIONS UNTUK PELAJAR INI
        // ============================================
        try {
            $stmtApps = $pdo->prepare("SELECT id FROM applications WHERE user_id = ?");
            $stmtApps->execute([$_SESSION['user_id']]);
            $apps = $stmtApps->fetchAll();

            if (count($apps) > 0) {
                $updateApp = $pdo->prepare("
                    UPDATE applications SET 
                        ic = ?, phone = ?, email = ?, semester = ?, year_of_study = ?,  pngk = ?, faculty = ?, bank_name = ?, bank_account = ?
                    WHERE id = ?
                ");

                foreach ($apps as $app) {
                    $updateApp->execute([
                        encryptData($updateData['ic']),
                        encryptData($updateData['phone']),
                        encryptData($updateData['email']),
                        $updateData['semester'],
                        $updateData['year_of_study'],
                        $updateData['pngk'],
                        $updateData['faculty'],
                        $updateData['bank_name'],
                        encryptData($updateData['bank_account']),
                        $app['id']
                    ]);
                }
                logActivity('UPDATE_PROFILE_APPS', "Maklumat dikemaskini dalam " . count($apps) . " aplikasi untuk pelajar {$updateData['name']}");
            }
        } catch (Exception $e) {
            logActivity('UPDATE_PROFILE_APPS_ERROR', "Gagal update applications: " . $e->getMessage());
        }

        logActivity('UPDATE_PROFILE', "Pelajar {$updateData['name']} mengemaskini profil melalui halaman profil.");

        $_SESSION['success_message'] = "✅ Profil anda telah berjaya dikemaskini!";
        redirect('dashboard.php');
        exit;
    }
}

include 'includes/header.php';
?>

<h2>📝 Lengkapkan Profil Anda</h2>
<p style="margin-bottom:20px;">Anda perlu melengkapkan semua maklumat di bawah sebelum boleh menggunakan sistem.</p>

<?php if ($errors): ?>
    <div class="error">
        <ul style="margin:0; padding-left:20px;">
        <?php foreach ($errors as $e): ?>
            <li><?= htmlspecialchars($e) ?></li>
        <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= BASE_URL ?>profile_update.php">
    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">

    <fieldset>
        <legend>Maklumat Peribadi</legend>

        <label>Nama Penuh <span style="color:var(--danger);">*</span>:</label>
        <input type="text" name="name" value="<?= htmlspecialchars($user['name'] ?? '') ?>" required>

        <label>No. Matrik <span style="color:var(--danger);">*</span>:</label>
        <input type="text" name="matric" value="<?= htmlspecialchars($user['matric'] ?? '') ?>" required>

        <label>No. IC <span style="color:var(--danger);">*</span>:</label>
        <input type="text" name="ic" value="<?= htmlspecialchars($user['ic'] ?? '') ?>" required placeholder="Contoh: 000101-10-1234">

        <label>No. Telefon <span style="color:var(--danger);">*</span>:</label>
        <input type="text" name="phone" value="<?= htmlspecialchars($user['phone'] ?? '') ?>" required placeholder="Tanpa (-)">

        <label>Emel <span style="color:var(--danger);">*</span>:</label>
        <input type="email" name="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>

        <label>Semester Terkini <span style="color:var(--danger);">*</span>:</label>
        <select name="semester" required>
            <option value="">-- Sila Pilih --</option>
            <option value="1" <?= ($user['semester'] ?? '') == 1 ? 'selected' : '' ?>>Semester 1</option>
            <option value="2" <?= ($user['semester'] ?? '') == 2 ? 'selected' : '' ?>>Semester 2</option>
            <option value="3" <?= ($user['semester'] ?? '') == 3 ? 'selected' : '' ?>>Semester Pendek</option>
        </select>

        <label>Tahun Pengajian <span style="color:var(--danger);">*</span>:</label>
        <select name="year_of_study" required>
            <option value="">-- Sila Pilih --</option>
            <option value="1" <?= ($user['year_of_study'] ?? '') == 1 ? 'selected' : '' ?>>Tahun 1</option>
            <option value="2" <?= ($user['year_of_study'] ?? '') == 2 ? 'selected' : '' ?>>Tahun 2</option>
            <option value="3" <?= ($user['year_of_study'] ?? '') == 3 ? 'selected' : '' ?>>Tahun 3</option>
            <option value="4" <?= ($user['year_of_study'] ?? '') == 4 ? 'selected' : '' ?>>Tahun 4</option>
            <option value="5" <?= ($user['year_of_study'] ?? '') == 5 ? 'selected' : '' ?>>Tahun 5</option>
        </select>

        <label>PNGK Semasa (2.50 - 4.00) <span style="color:var(--danger);">*</span>:</label>
        <input type="number" step="0.01" name="pngk" min="2.50" max="4.00" value="<?= htmlspecialchars($user['pngk'] ?? '') ?>" required>

        <label>Fakulti <span style="color:var(--danger);">*</span>:</label>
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
            $selectedFaculty = $user['faculty'] ?? '';
            foreach ($faculties as $f): ?>
                <option value="<?= $f ?>" <?= $selectedFaculty == $f ? 'selected' : '' ?>><?= $f ?></option>
            <?php endforeach; ?>
        </select>

        <label>Kategori Golongan <span style="color:var(--danger);">*</span>:</label>
        <select name="category" required>
            <option value="">-- Sila Pilih --</option>
            <option value="B40" <?= ($user['category'] ?? '') == 'B40' ? 'selected' : '' ?>>B40</option>
            <option value="M40" <?= ($user['category'] ?? '') == 'M40' ? 'selected' : '' ?>>M40</option>
            <option value="T20" <?= ($user['category'] ?? '') == 'T20' ? 'selected' : '' ?>>T20</option>
            <option value="OKU" <?= ($user['category'] ?? '') == 'OKU' ? 'selected' : '' ?>>OKU</option>
        </select>

        <label>Nama Bank <span style="color:var(--danger);">*</span>:</label>
        <select name="bank_name" required>
            <option value="">-- Sila Pilih Bank --</option>
            <?php foreach ($banks as $bank): ?>
                <option value="<?= $bank ?>" <?= ($user['bank_name'] ?? '') == $bank ? 'selected' : '' ?>><?= $bank ?></option>
            <?php endforeach; ?>
        </select>

        <label>No. Akaun Bank <span style="color:var(--danger);">*</span>:</label>
        <input type="text" name="bank_account" value="<?= htmlspecialchars($user['bank_account'] ?? '') ?>" required>
    </fieldset>

    <div style="text-align:center; margin:20px 0;">
        <button type="submit" class="btn btn-primary">💾 Kemaskini Profil</button>
    </div>
</form>

<?php include 'includes/footer.php'; ?>