<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'includes/config.php';

// ============================================
//  EMAIL ADMIN UNTUK HUBUNGI
// ============================================
define('ADMIN_EMAIL', 'sekretariat@example.com'); // Gantikan dengan email sebenar

// Jika sudah login, redirect ke dashboard
if (isLoggedIn()) {
    redirect(BASE_URL);
}

$errors = [];
$success = false;
$formData = [];

// ============================================
//  CEK MESEJ KEJAYAAN DARI SESSION
// ============================================
$successMessage = '';
if (isset($_SESSION['register_success'])) {
    $successMessage = $_SESSION['register_success'];
    unset($_SESSION['register_success']);
}

// ============================================
//  SENARAI BANK UNTUK DROPDOWN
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
//  JUMLAH DIGIT AKAUN MENGIKUT BANK
// ============================================
$bankAccountLength = [
    'Affin Bank' => '10-20',
    'Agrobank' => '10-20',
    'Alliance Bank' => '10-20',
    'AmBank' => '10-20',
    'Bank Islam' => '10-20',
    'Bank Muamalat' => '10-20',
    'Bank Rakyat' => '10-20',
    'Bank Simpanan Nasional (BSN)' => '10-20',
    'CIMB Bank' => '10-20',
    'Hong Leong Bank' => '10-20',
    'HSBC Bank' => '10-20',
    'Kuwait Finance House' => '10-20',
    'Maybank' => '10-20',
    'OCBC Bank' => '10-20',
    'Public Bank' => '10-20',
    'RHB Bank' => '10-20',
    'Standard Chartered' => '10-20',
    'United Overseas Bank (UOB)' => '10-20'
];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }

    // Ambil data
    $formData = [
        'username' => trim($_POST['username'] ?? ''),
        'name' => trim($_POST['name'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'phone' => trim($_POST['phone'] ?? ''),
        'faculty' => trim($_POST['faculty'] ?? ''),
        'position' => trim($_POST['position'] ?? ''),
        'role' => trim($_POST['role'] ?? 'staff'),
        'password' => $_POST['password'] ?? '',
        'password_confirm' => $_POST['password_confirm'] ?? '',
        'matric' => trim($_POST['matric'] ?? ''),
        'ic' => trim($_POST['ic'] ?? ''),
        'semester' => !empty($_POST['semester']) ? (int)$_POST['semester'] : null,
        'year_of_study' => !empty($_POST['year_of_study']) ? (int)$_POST['year_of_study'] : null,
        'pngk' => !empty($_POST['pngk']) ? (float)$_POST['pngk'] : null,
        'category' => trim($_POST['category'] ?? ''),
        'bank_name' => trim($_POST['bank_name'] ?? ''),
        'bank_account' => trim($_POST['bank_account'] ?? '')
    ];

    // ============================================
    //  VALIDASI
    // ============================================
    
    // Username
    if (empty($formData['username'])) {
        $errors[] = "Nama pengguna wajib diisi.";
    } elseif (strlen($formData['username']) < 3) {
        $errors[] = "Nama pengguna mestilah sekurang-kurangnya 3 aksara.";
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $formData['username'])) {
        $errors[] = "Nama pengguna hanya boleh mengandungi huruf, nombor dan underscore.";
    }

    // Nama penuh
    if (empty($formData['name'])) {
        $errors[] = "Nama penuh wajib diisi.";
    }

    // Email
    if (empty($formData['email'])) {
        $errors[] = "Emel wajib diisi.";
    } elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Format emel tidak sah.";
    }

    // No Telefon - Format Malaysia (tanpa -)
    if (empty($formData['phone'])) {
        $errors[] = "No. telefon wajib diisi.";
    } else {
        $phoneClean = preg_replace('/[^0-9]/', '', $formData['phone']);
        if (strlen($phoneClean) < 10 || strlen($phoneClean) > 11) {
            $errors[] = "No. telefon mestilah 10 hingga 11 digit (tanpa '-').";
        }
        if (!preg_match('/^0[0-9]{9,10}$/', $phoneClean)) {
            $errors[] = "No. telefon mestilah bermula dengan 0 dan diikuti 9-10 digit.";
        }
        $formData['phone'] = $phoneClean;
    }

    // Fakulti - dropdown (validation)
    $faculties = [
'AKADEMI KECERGASAN PERTAHANAN',
'AKADEMI PENGAJIAN PERTAHANAN ISLAM',
'BAHAGIAN KENDERAAN',
'BAHAGIAN KESELAMATAN',
'FAKULTI KEJURUTERAAN',
'FAKULTI PENGAJIAN & PENGURUSAN PERTAHANAN',
'FAKULTI PERUBATAN & KESIHATAN PERTAHANAN',
'FAKULTI SAINS & TEKNOLOGI PERTAHANAN',
'HAL EHWAL PELAJAR & ALUMNI',
'INSTITUT PENGAJIAN EKSEKUTIF UPNM (NIEED)',
'JABATAN PEMBANGUNAN & PENYELENGGARAAN',
'JABATAN PENGURUSAN PENYELIDIKAN DAN INOVASI',
'PEJABAT BENDAHARI',
'PEJABAT NAIB CANSELOR',
'PEJABAT PENDAFTAR',
'PEJABAT PENOLONG NAIB CANSELOR (JARINGAN INDUSTRI DAN PERHUBUNGAN KORPORAT)',
'PEJABAT PENOLONG NAIB CANSELOR (PENGURUSAN DATA DAN KUALITI)',
'PEJABAT PENOLONG NAIB CANSELOR KANAN (PEMBANGUNAN STRATEGI)',
'PEJABAT TNC AKADEMIK & ANTARABANGSA',
'PEJABAT TNC PENYELIDIKAN & INOVASI',
'PENERBIT UPNM',
'PERPUSTAKAAN JENERAL TUN IBRAHIM',
'PUSAT APEL',
'PUSAT ASASI PERTAHANAN',
'PUSAT BAHASA',
'PUSAT ISLAM',
'PUSAT JAMINAN KUALITI DAN PENGURUSAN DATA',
'PUSAT JARINGAN AKADEMIK DAN ANTARABANGSA',
'PUSAT KECEMERLANGAN PENYELIDIKAN DAN INOVASI SULTAN IBRAHIM (PAKSI)',
'PUSAT KESIHATAN UPNM',
'PUSAT PEMBANGUNAN AKADEMIK',
'PUSAT PEMBANGUNAN KEUSAHAWANAN DAN INOVASI',
'PUSAT PEMBELAJARAN SEPANJANG HAYAT',
'PUSAT PEMBELAJARAN DAN PENGAJARAN',
'PUSAT PENGAJIAN SISWAZAH',
'PUSAT PENGURUSAN AKADEMIK DAN PENGIJAZAHAN',
'PUSAT PENGURUSAN WAKAF',
'PUSAT TEKNOLOGI MAKLUMAT DAN KOMUNIKASI',
'STRATEGIC BUSINESS UNIT (SBU)'
    ];
    if (empty($formData['faculty'])) {
        $errors[] = "Fakulti/Pusat/Jabatan/Bahagian wajib diisi.";
    } elseif (!in_array($formData['faculty'], $faculties)) {
        $errors[] = "Sila pilih fakulti yang sah.";
    }

    // Role
    if (!in_array($formData['role'], ['staff', 'student'])) {
        $errors[] = "Peranan tidak sah.";
    }

    // Password
    if (empty($formData['password'])) {
        $errors[] = "Kata laluan wajib diisi.";
    } elseif (strlen($formData['password']) < 6) {
        $errors[] = "Kata laluan mestilah sekurang-kurangnya 6 aksara.";
    }
    if ($formData['password'] !== $formData['password_confirm']) {
        $errors[] = "Kata laluan dan pengesahan kata laluan tidak sepadan.";
    }

    // Validasi tambahan untuk student
    if ($formData['role'] == 'student') {
        // No Matrik - 7 digit
        if (empty($formData['matric'])) {
            $errors[] = "No. Matrik wajib diisi untuk pelajar.";
        } elseif (!preg_match('/^[0-9]{7}$/', $formData['matric'])) {
            $errors[] = "No. Matrik mestilah tepat 7 digit nombor.";
        }

        // ============================================
        //  🔥 CEK NO. MATRIK SUDAH WUJUD (UNTUK STUDENT SAHAJA)
        // ============================================
        if (empty($errors)) { // Only check if matric format is valid
            $stmt = $pdo->prepare("SELECT id FROM users WHERE matric = ?");
            $stmt->execute([$formData['matric']]);
            if ($stmt->fetch()) {
                $errors[] = "No. Matrik '" . htmlspecialchars($formData['matric']) . "' telah wujud dalam rekod kami. Anda dilarang mencipta akaun baharu. Sila hubungi admin di sekretariat@example.com untuk maklumat lanjut.";
            }
        }

        // No IC - format 000000-00-0000 (12 nombor + 2 -)
        if (empty($formData['ic'])) {
            $errors[] = "No. K/P wajib diisi untuk pelajar.";
        } else {
            $icClean = preg_replace('/[^0-9]/', '', $formData['ic']);
            if (strlen($icClean) !== 12) {
                $errors[] = "No. K/P mestilah 12 digit nombor.";
            }
            $formData['ic'] = substr($icClean, 0, 6) . '-' . substr($icClean, 6, 2) . '-' . substr($icClean, 8, 4);
        }

        // Semester - dropdown (1-3)
        if (empty($formData['semester']) || !in_array($formData['semester'], [1, 2, 3])) {
            $errors[] = "Sila pilih semester terkini yang sah.";
        }

        // Tahun Pengajian - dropdown (1-5)
        if (empty($formData['year_of_study']) || !in_array($formData['year_of_study'], [1, 2, 3, 4, 5])) {
            $errors[] = "Sila pilih tahun pengajian yang sah.";
        }

        // PNGK
        if (empty($formData['pngk']) || $formData['pngk'] < 2.50 || $formData['pngk'] > 4.00) {
            $errors[] = "PNGK mestilah antara 2.50 dan 4.00.";
        }

        // Kategori
        if (empty($formData['category']) || !in_array($formData['category'], ['B40', 'M40', 'T20', 'OKU'])) {
            $errors[] = "Sila pilih kategori golongan.";
        }

        // Bank Name
        if (empty($formData['bank_name']) || !in_array($formData['bank_name'], $banks)) {
            $errors[] = "Sila pilih nama bank.";
        }

        // No Akaun Bank - based on bank
        if (empty($formData['bank_account'])) {
            $errors[] = "No. Akaun Bank wajib diisi.";
        } else {
            $accountClean = preg_replace('/[^0-9]/', '', $formData['bank_account']);
            $length = strlen($accountClean);
            $expectedLength = $bankAccountLength[$formData['bank_name']] ?? '10-20';
            list($min, $max) = explode('-', $expectedLength);
            if ($length < (int)$min || $length > (int)$max) {
                $errors[] = "Sila isi No. Akaun Bank untuk {$formData['bank_name']} dengan BETUL.";
            }
            $formData['bank_account'] = $accountClean;
        }
    }

    // ============================================
    //  CEK DUPLICATE UNTUK USERNAME & EMAIL
    // ============================================
    
    // Semak username wujud
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$formData['username']]);
        if ($stmt->fetch()) {
            $errors[] = "Nama pengguna '" . htmlspecialchars($formData['username']) . "' telah digunakan. Sila pilih nama lain.";
        }
    }

    // Semak pendua pada medan terenkripsi (perlu decrypt dahulu)
    if (empty($errors)) {
        $uniqueFields = ['email' => 'Emel', 'phone' => 'No. Telefon'];
        if ($formData['role'] == 'student') {
            $uniqueFields += ['ic' => 'No. K/P', 'bank_account' => 'No. Akaun Bank'];
        }
        foreach (findDuplicateFields($pdo, array_intersect_key($formData, $uniqueFields)) as $field) {
            $errors[] = $uniqueFields[$field] . " telah digunakan oleh akaun lain. Sila semak semula atau hubungi admin.";
        }
    }

    // ============================================
    //  SIMPAN
    // ============================================
    if (empty($errors)) {
        $hashedPassword = password_hash($formData['password'], PASSWORD_DEFAULT);
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("INSERT INTO users 
            (username, password, name, role, email, phone, faculty, position, matric, ic, semester, year_of_study, pngk, category, bank_name, bank_account) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $formData['username'], 
            $hashedPassword, 
            strtoupper($formData['name']), 
            $formData['role'], 
            encryptData($formData['email']),
            encryptData($formData['phone']),
            $formData['faculty'], 
            $formData['position'],
            $formData['matric'] ?? null, 
            encryptData($formData['ic'] ?? null),
            $formData['semester'] ?? null, 
            $formData['year_of_study'] ?? null, 
            $formData['pngk'] ?? null, 
            $formData['category'] ?? null,
            $formData['bank_name'] ?? null,
            encryptData($formData['bank_account'] ?? null)
        ]);

        // Akaun staf perlu diluluskan oleh admin sebelum boleh log masuk
        if ($formData['role'] === 'staff') {
            $pdo->prepare("UPDATE users SET is_approved = 0 WHERE id = ?")->execute([$pdo->lastInsertId()]);
        }
        $pdo->commit();

        logActivity('REGISTER',"Pengguna baharu '{$formData['username']}' mendaftar sebagai {$formData['role']}");

        $_SESSION['register_success'] = $formData['role'] === 'staff'
            ? "✅ Pendaftaran diterima. Akaun staf anda perlu diluluskan oleh admin sebelum boleh log masuk."
            : "✅ Pendaftaran berjaya! Sila log masuk dengan nama pengguna dan kata laluan anda.";
        
        redirect('register.php');
        exit;
    }
}

include 'includes/header.php';
?>

<?php if ($successMessage): ?>
    <div class="success" id="successMessage">
        <?= htmlspecialchars($successMessage) ?>
    </div>
    <script>
        // Hilang selepas 4 saat dengan efek fade
        setTimeout(function() {
            var msg = document.getElementById('successMessage');
            if (msg) {
                msg.style.transition = 'opacity 0.8s ease';
                msg.style.opacity = '0';
                setTimeout(function() {
                    msg.style.display = 'none';
                }, 800);
            }
        }, 4000);
    </script>
<?php endif; ?>

<h2>Daftar Akaun Baharu</h2>
<p style="margin-bottom:20px;">Isi maklumat di bawah untuk mendaftar sebagai pengguna sistem MySISWA@JoC.</p>

<?php if (!empty($errors)): ?>
    <div class="error">
        <ul style="margin:0; padding-left:20px;">
        <?php foreach ($errors as $e): ?>
            <li><?= htmlspecialchars($e) ?></li>
        <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= BASE_URL ?>register.php" id="registerForm">
    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
    
    <!-- ==========================================
         BAHAGIAN 1: MAKLUMAT LOG MASUK
         ========================================== -->
    <fieldset>
        <legend>Maklumat Log Masuk</legend>
        <label>Nama Pengguna <span style="color:var(--danger);">*</span>:</label>
        <input type="text" name="username" value="<?= htmlspecialchars($formData['username'] ?? '') ?>" required placeholder="Cth: ahmad_25">
        <small style="display:block; color:var(--gray-600); margin-top:-2px; margin-bottom:8px;">Hanya huruf, nombor dan underscore</small>

        <label>Kata Laluan <span style="color:var(--danger);">*</span>:</label>
        <input type="password" name="password" required minlength="6">
        <small style="display:block; color:var(--gray-600); margin-top:-2px; margin-bottom:8px;">Sekurang-kurangnya 6 aksara</small>

        <label>Sahkan Kata Laluan <span style="color:var(--danger);">*</span>:</label>
        <input type="password" name="password_confirm" required>

        <label>Peranan <span style="color:var(--danger);">*</span>:</label>
        <select name="role" id="role" required onchange="toggleFields()">
            <option value="staff" <?= ($formData['role'] ?? 'staff') == 'staff' ? 'selected' : '' ?>>Staf / Pensyarah</option>
            <option value="student" <?= ($formData['role'] ?? '') == 'student' ? 'selected' : '' ?>>Pelajar</option>
        </select>
    </fieldset>

    <!-- ==========================================
         BAHAGIAN 2: MAKLUMAT PERIBADI
         ========================================== -->
    <fieldset>
        <legend>Maklumat Peribadi</legend>
        <label>Nama Penuh <span style="color:var(--danger);">*</span>:</label>
        <input type="text" name="name" value="<?= htmlspecialchars($formData['name'] ?? '') ?>" required placeholder="Cth: Ahmad bin Aziz">

        <label>Emel <span style="color:var(--danger);">*</span>:</label>
        <input type="email" name="email" value="<?= htmlspecialchars($formData['email'] ?? '') ?>" required placeholder="Cth: ahmad@gmail.com">

        <label>No. Telefon <span style="color:var(--danger);">*</span>:</label>
        <input type="text" name="phone" value="<?= htmlspecialchars($formData['phone'] ?? '') ?>" required placeholder="Cth: 0123456789">
        <small style="display:block; color:var(--gray-600); margin-top:-2px; margin-bottom:8px;">Tanpa simbol (+ atau -)</small>

        <label>Fakulti/Pusat/Jabatan/Bahagian <span style="color:var(--danger);">*</span>:</label>
        <select name="faculty" required>
            <option value="">-- Sila Pilih --</option>
            <?php
            $facultyList = [
'AKADEMI KECERGASAN PERTAHANAN',
'AKADEMI PENGAJIAN PERTAHANAN ISLAM',
'BAHAGIAN KENDERAAN',
'BAHAGIAN KESELAMATAN',
'FAKULTI KEJURUTERAAN',
'FAKULTI PENGAJIAN & PENGURUSAN PERTAHANAN',
'FAKULTI PERUBATAN & KESIHATAN PERTAHANAN',
'FAKULTI SAINS & TEKNOLOGI PERTAHANAN',
'HAL EHWAL PELAJAR & ALUMNI',
'INSTITUT PENGAJIAN EKSEKUTIF UPNM (NIEED)',
'JABATAN PEMBANGUNAN & PENYELENGGARAAN',
'JABATAN PENGURUSAN PENYELIDIKAN DAN INOVASI',
'PEJABAT BENDAHARI',
'PEJABAT NAIB CANSELOR',
'PEJABAT PENDAFTAR',
'PEJABAT PENOLONG NAIB CANSELOR (JARINGAN INDUSTRI DAN PERHUBUNGAN KORPORAT)',
'PEJABAT PENOLONG NAIB CANSELOR (PENGURUSAN DATA DAN KUALITI)',
'PEJABAT PENOLONG NAIB CANSELOR KANAN (PEMBANGUNAN STRATEGI)',
'PEJABAT TNC AKADEMIK & ANTARABANGSA',
'PEJABAT TNC PENYELIDIKAN & INOVASI',
'PENERBIT UPNM',
'PERPUSTAKAAN JENERAL TUN IBRAHIM',
'PUSAT APEL',
'PUSAT ASASI PERTAHANAN',
'PUSAT BAHASA',
'PUSAT ISLAM',
'PUSAT JAMINAN KUALITI DAN PENGURUSAN DATA',
'PUSAT JARINGAN AKADEMIK DAN ANTARABANGSA',
'PUSAT KECEMERLANGAN PENYELIDIKAN DAN INOVASI SULTAN IBRAHIM (PAKSI)',
'PUSAT KESIHATAN UPNM',
'PUSAT PEMBANGUNAN AKADEMIK',
'PUSAT PEMBANGUNAN KEUSAHAWANAN DAN INOVASI',
'PUSAT PEMBELAJARAN SEPANJANG HAYAT',
'PUSAT PEMBELAJARAN DAN PENGAJARAN',
'PUSAT PENGAJIAN SISWAZAH',
'PUSAT PENGURUSAN AKADEMIK DAN PENGIJAZAHAN',
'PUSAT PENGURUSAN WAKAF',
'PUSAT TEKNOLOGI MAKLUMAT DAN KOMUNIKASI',
'STRATEGIC BUSINESS UNIT (SBU)'
            ];
            $selectedFaculty = $formData['faculty'] ?? '';
            foreach ($facultyList as $f): ?>
                <option value="<?= $f ?>" <?= $selectedFaculty == $f ? 'selected' : '' ?>><?= $f ?></option>
            <?php endforeach; ?>
        </select>
    </fieldset>

    <!-- ==========================================
         BAHAGIAN 3: MAKLUMAT TAMBAHAN MENGIKUT PERANAN
         ========================================== -->
    <div id="extraFields">
        <!-- Borang untuk Staff -->
        <fieldset id="staffFields" style="<?= ($formData['role'] ?? 'staff') == 'staff' ? 'display:block;' : 'display:none;' ?>">
            <legend>Maklumat Staf</legend>
            <label>Jawatan:</label>
            <input type="text" name="position" value="<?= htmlspecialchars($formData['position'] ?? '') ?>" placeholder="Cth: Penolong Pendaftar">
        </fieldset>

        <!-- Borang untuk Student -->
        <fieldset id="studentFields" style="<?= ($formData['role'] ?? '') == 'student' ? 'display:block;' : 'display:none;' ?>">
            <legend>Maklumat Pelajar</legend>
            <label>No. Matrik <span style="color:var(--danger);">*</span>:</label>
            <input type="text" name="matric" id="matric" value="<?= htmlspecialchars($formData['matric'] ?? '') ?>" placeholder="Cth: 2210122">

            <label>No. IC <span style="color:var(--danger);">*</span>:</label>
            <input type="text" name="ic" id="ic" value="<?= htmlspecialchars($formData['ic'] ?? '') ?>" placeholder="Cth: 000101-10-1234">

            <label>Semester Terkini <span style="color:var(--danger);">*</span>:</label>
            <select name="semester" id="semester">
                <option value="">-- Sila Pilih --</option>
                <option value="1" <?= ($formData['semester'] ?? '') == 1 ? 'selected' : '' ?>>Semester 1</option>
                <option value="2" <?= ($formData['semester'] ?? '') == 2 ? 'selected' : '' ?>>Semester 2</option>
                <option value="3" <?= ($formData['semester'] ?? '') == 3 ? 'selected' : '' ?>>Semester Pendek</option>
            </select>

            <label>Tahun Pengajian <span style="color:var(--danger);">*</span>:</label>
            <select name="year_of_study" id="year_of_study">
                <option value="">-- Sila Pilih --</option>
                <option value="1" <?= ($formData['year_of_study'] ?? '') == 1 ? 'selected' : '' ?>>Tahun 1</option>
                <option value="2" <?= ($formData['year_of_study'] ?? '') == 2 ? 'selected' : '' ?>>Tahun 2</option>
                <option value="3" <?= ($formData['year_of_study'] ?? '') == 3 ? 'selected' : '' ?>>Tahun 3</option>
                <option value="4" <?= ($formData['year_of_study'] ?? '') == 4 ? 'selected' : '' ?>>Tahun 4</option>
                <option value="5" <?= ($formData['year_of_study'] ?? '') == 5 ? 'selected' : '' ?>>Tahun 5</option>
            </select>

            <label>PNGK (2.50 - 4.00) <span style="color:var(--danger);">*</span>:</label>
            <input type="number" step="0.01" name="pngk" id="pngk" min="2.50" max="4.00" value="<?= htmlspecialchars($formData['pngk'] ?? '') ?>">

            <label>Kategori Golongan <span style="color:var(--danger);">*</span>:</label>
            <select name="category" id="category">
                <option value="">-- Sila Pilih --</option>
                <option value="B40" <?= ($formData['category'] ?? '') == 'B40' ? 'selected' : '' ?>>B40</option>
                <option value="M40" <?= ($formData['category'] ?? '') == 'M40' ? 'selected' : '' ?>>M40</option>
                <option value="T20" <?= ($formData['category'] ?? '') == 'T20' ? 'selected' : '' ?>>T20</option>
                <option value="OKU" <?= ($formData['category'] ?? '') == 'OKU' ? 'selected' : '' ?>>OKU</option>
            </select>

            <label>Nama Bank <span style="color:var(--danger);">*</span>:</label>
            <select name="bank_name" id="bank_name" onchange="updateBankAccountHint()">
                <option value="">-- Sila Pilih Bank --</option>
                <?php foreach ($banks as $bank): ?>
                    <option value="<?= $bank ?>" <?= ($formData['bank_name'] ?? '') == $bank ? 'selected' : '' ?>><?= $bank ?></option>
                <?php endforeach; ?>
            </select>

            <label>No. Akaun Bank <span style="color:var(--danger);">*</span>:</label>
            <input type="text" name="bank_account" id="bank_account" value="<?= htmlspecialchars($formData['bank_account'] ?? '') ?>" placeholder="Cth: 1234567890">
            <!--<small style="display:block; color:var(--gray-600); margin-top:-2px; margin-bottom:8px;" id="bankAccountHint"></small>-->
            <small style="display:block; color:var(--gray-600); margin-top:-2px; margin-bottom:8px;">Nombor sahaja TANPA simbol</small>
        </fieldset>
    </div>

    <div style="text-align:center; margin:20px 0;">
        <button type="submit" id="registerBtn">Daftar</button>
    </div>
</form>

<p style="margin-top:20px; text-align:center;">
    Sudah ada akaun? <a href="<?= BASE_URL ?>login.php">Log Masuk di sini</a>
</p>

<script>
function toggleFields() {
    var role = document.getElementById('role').value;
    var staffFields = document.getElementById('staffFields');
    var studentFields = document.getElementById('studentFields');
    
    // Senarai ID untuk medan pelajar
    var studentInputs = ['matric', 'ic', 'semester', 'year_of_study', 'pngk', 'category', 'bank_name', 'bank_account'];
    
    if (role === 'staff') {
        staffFields.style.display = 'block';
        studentFields.style.display = 'none';
        // Buang atribut required dari semua medan pelajar
        studentInputs.forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.removeAttribute('required');
        });
    } else if (role === 'student') {
        staffFields.style.display = 'none';
        studentFields.style.display = 'block';
        // Tambah atribut required pada semua medan pelajar
        studentInputs.forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.setAttribute('required', 'required');
        });
    }
}

function updateBankAccountHint() {
    var bank = document.getElementById('bank_name').value;
    var hint = document.getElementById('bankAccountHint');
    var accountInput = document.getElementById('bank_account');
    
    // Reset placeholder
    accountInput.placeholder = 'Contoh: 1234567890';
    
    // Bank account length mapping
    var bankLengths = <?= json_encode($bankAccountLength) ?>;
    
    if (bank && bankLengths[bank]) {
        hint.textContent = 'No. Akaun untuk ' + bank + ' mestilah ' + bankLengths[bank] + ' digit.';
    } else {
        hint.textContent = '';
    }
}

// Format IC input
document.getElementById('ic')?.addEventListener('input', function(e) {
    var value = this.value.replace(/[^0-9]/g, '');
    var formatted = '';
    
    if (value.length > 0) {
        formatted += value.substring(0, 6);
    }
    if (value.length > 6) {
        formatted += '-' + value.substring(6, 8);
    }
    if (value.length > 8) {
        formatted += '-' + value.substring(8, 12);
    }
    
    this.value = formatted;
});

// Format Phone input - hanya digit
document.querySelector('input[name="phone"]')?.addEventListener('input', function(e) {
    this.value = this.value.replace(/[^0-9]/g, '');
});

// Format Matric - hanya digit
document.querySelector('input[name="matric"]')?.addEventListener('input', function(e) {
    this.value = this.value.replace(/[^0-9]/g, '').substring(0, 7);
});

// Format Bank Account - hanya digit
document.querySelector('input[name="bank_account"]')?.addEventListener('input', function(e) {
    this.value = this.value.replace(/[^0-9]/g, '');
});

// ============================================
//  PREVENT DUPLICATE SUBMISSION
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('registerForm');
    var submitBtn = document.getElementById('registerBtn');
    var isSubmitting = false;
    
    form.addEventListener('submit', function(e) {
        if (isSubmitting) {
            e.preventDefault();
            return false;
        }
        
        // Disable button and show loading
        isSubmitting = true;
        submitBtn.disabled = true;
        submitBtn.textContent = '⏳ Sedang diproses...';
        
        // Re-enable after 5 seconds (in case of error)
        setTimeout(function() {
            isSubmitting = false;
            submitBtn.disabled = false;
            submitBtn.textContent = 'Daftar';
        }, 5000);
    });
});

// Trigger on page load
document.addEventListener('DOMContentLoaded', function() {
    toggleFields();
    updateBankAccountHint();
});
</script>

<?php include 'includes/footer.php'; ?>