<?php
require_once 'includes/config.php';
if (!isAdmin() && !isHQ()) redirect('login.php');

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

function safeDecryptField($value) {
    if (empty($value)) return '';
    $decrypted = decryptData($value);
    if (!empty($decrypted) && preg_match('/^[A-Za-z0-9+\/=]+$/', $decrypted) && strlen($decrypted) > 30) {
        return '';
    }
    return $decrypted;
}

// ============================================
//  SENARAI PELAJAR
// ============================================
$stmtUsers = $pdo->query("SELECT id, username, name, matric FROM users WHERE role = 'student' ORDER BY name ASC");
$students = $stmtUsers->fetchAll();

$message = '';
$error = '';
$selectedUserId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// ============================================
//  PROSES UPDATE
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // CEK DUPLICATE SUBMISSION
    if (isset($_SESSION['eup_processing']) && $_SESSION['eup_processing'] === true) {
        $error = "⏳ Permintaan sedang diproses. Sila tunggu.";
    } else {
        $_SESSION['eup_processing'] = true;

        if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
            unset($_SESSION['eup_processing']);
            die("CSRF token tidak sah.");
        }

        $selectedUserId = (int)$_POST['user_id'];
        
        if ($selectedUserId <= 0) {
            $error = "Sila pilih pelajar.";
            unset($_SESSION['eup_processing']);
        } else {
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
    foreach (findDuplicateFields($pdo, array_intersect_key($updateData, $dupLabels), $selectedUserId) as $field) {
        $errors[] = $dupLabels[$field] . " telah digunakan oleh akaun lain.";
    }
            

            // UPLOAD BANK STATEMENT
            $bankFile = null;
            $removeBank = isset($_POST['remove_bank']) ? true : false;

            if (isset($_FILES['bank_statement']) && $_FILES['bank_statement']['error'] == UPLOAD_ERR_OK) {
                $uploadDir = __DIR__ . '/uploads/bank_statements/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $bankFile = uploadFile($_FILES['bank_statement'], $uploadDir);
                if (!$bankFile) {
                    $errors[] = "Gagal memuat naik penyata bank.";
                } else {
                }
            }

            if ($removeBank) {
                $stmtGet = $pdo->prepare("SELECT bank_statement_file FROM applications WHERE user_id = ? AND bank_statement_file IS NOT NULL LIMIT 1");
                $stmtGet->execute([$selectedUserId]);
                $oldFile = $stmtGet->fetchColumn();
                if ($oldFile && file_exists(__DIR__ . '/uploads/bank_statements/' . $oldFile)) {
                    @unlink(__DIR__ . '/uploads/bank_statements/' . $oldFile);
                }
                $bankFile = null;
            }

            if (empty($errors)) {
                try {
                    $pdo->beginTransaction();

                    // UPDATE USERS
                    $stmtUpdateUser = $pdo->prepare("
                        UPDATE users SET 
                            name = ?, matric = ?, ic = ?, phone = ?, email = ?,
                            semester = ?, year_of_study = ?, pngk = ?, faculty = ?,
                            category = ?, bank_name = ?, bank_account = ?
                        WHERE id = ?
                    ");
                    $resultUser = $stmtUpdateUser->execute([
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
                        $selectedUserId
                    ]);

                    // UPDATE APPLICATIONS
                    $stmtApps = $pdo->prepare("SELECT id FROM applications WHERE user_id = ?");
                    $stmtApps->execute([$selectedUserId]);
                    $apps = $stmtApps->fetchAll(PDO::FETCH_COLUMN);

                    if (count($apps) > 0) {
                        if ($bankFile !== null || $removeBank) {
                            $updateApp = $pdo->prepare("
                                UPDATE applications SET 
                                    name = ?, matric = ?, ic = ?, phone = ?, email = ?,
                                    semester = ?, year_of_study = ?, pngk = ?, faculty = ?,
                                    category = ?, bank_name = ?, bank_account = ?, bank_statement_file = ?
                                WHERE user_id = ?
                            ");
                            $resultApp = $updateApp->execute([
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
                                $bankFile,
                                $selectedUserId
                            ]);
                        } else {
                            $updateApp = $pdo->prepare("
                                UPDATE applications SET 
                                    name = ?, matric = ?, ic = ?, phone = ?, email = ?,
                                    semester = ?, year_of_study = ?, pngk = ?, faculty = ?,
                                    category = ?, bank_name = ?, bank_account = ?
                                WHERE user_id = ?
                            ");
                            $resultApp = $updateApp->execute([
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
                                $selectedUserId
                            ]);
                        }
                    }

                    $pdo->commit();
                    $message = "✅ Profil pelajar berjaya dikemaskini. " . count($apps) . " permohonan juga telah dikemaskini.";
                    logActivity('ADMIN_EDIT_USER', "Admin " . $_SESSION['name'] . " mengemaskini profil pelajar ID: $selectedUserId");

                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = "❌ Ralat: " . $e->getMessage();
                    logActivity('ADMIN_EDIT_USER_ERROR', "ID $selectedUserId: " . $e->getMessage());
                }
            } else {
                $error = implode('<br>', $errors);
            }
        }

        unset($_SESSION['eup_processing']);
    }
}

// ============================================
//  DAPATKAN DATA USER UNTUK PAPARAN
// ============================================
$userData = null;
if ($selectedUserId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'student'");
    $stmt->execute([$selectedUserId]);
    $userData = $stmt->fetch();
    if ($userData) {
        $userData['email'] = safeDecryptField($userData['email']);
        $userData['phone'] = safeDecryptField($userData['phone']);
        $userData['ic'] = safeDecryptField($userData['ic']);
        $userData['bank_account'] = safeDecryptField($userData['bank_account']);
    }
}

include 'includes/header.php';
?>

<h2>✏️ Kemaskini Profil Pelajar</h2>

<?php if ($message): ?>
    <div class="success"><?= $message ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="error"><?= $error ?></div>
<?php endif; ?>

<div style="display:flex; flex-wrap:wrap; gap:30px;">

    <!-- SIDE: PILIH PELAJAR -->
    <div style="flex:1; min-width:250px;">
        <div class="card">
            <h3>Pilih Pelajar</h3>
            <form method="get" action="<?= BASE_URL ?>edit_student_profile.php">
                <select name="id" style="width:100%; padding:10px; border-radius:6px; border:1px solid var(--gray-300);" onchange="this.form.submit()">
                    <option value="">-- Pilih Pelajar --</option>
                    <?php foreach ($students as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= $selectedUserId == $s['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($s['name']) ?> (<?= htmlspecialchars($s['matric'] ?? '') ?>) - <?= htmlspecialchars($s['username'] ?? '') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <p style="font-size:0.85rem; color:var(--gray-500); margin-top:8px;">
                💡 Pilih pelajar dari senarai untuk melihat dan mengemaskini profil.
            </p>
        </div>
    </div>

    <!-- MAIN: FORM UPDATE -->
    <div style="flex:2; min-width:400px;">
        <?php if ($userData): ?>
            <div class="card">
                <h3>Profil: <?= htmlspecialchars($userData['name']) ?></h3>
                <form method="post" action="<?= BASE_URL ?>edit_student_profile.php" enctype="multipart/form-data" id="eupForm">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                    <input type="hidden" name="user_id" value="<?= $selectedUserId ?>">

                    <fieldset>
                        <legend>Maklumat Peribadi</legend>

                        <label>Nama Penuh <span style="color:var(--danger);">*</span>:</label>
                        <input type="text" name="name" value="<?= htmlspecialchars($userData['name'] ?? '') ?>" required>

                        <label>No. Matrik <span style="color:var(--danger);">*</span>:</label>
                        <input type="text" name="matric" value="<?= htmlspecialchars($userData['matric'] ?? '') ?>" required>

                        <label>No. IC <span style="color:var(--danger);">*</span>:</label>
                        <input type="text" name="ic" value="<?= htmlspecialchars($userData['ic'] ?? '') ?>" required placeholder="Contoh: 000101-10-1234">

                        <label>No. Telefon <span style="color:var(--danger);">*</span>:</label>
                        <input type="text" name="phone" value="<?= htmlspecialchars($userData['phone'] ?? '') ?>" required>

                        <label>Emel <span style="color:var(--danger);">*</span>:</label>
                        <input type="email" name="email" value="<?= htmlspecialchars($userData['email'] ?? '') ?>" required>

                        <label>Semester Terkini <span style="color:var(--danger);">*</span>:</label>
                        <select name="semester" required>
                            <option value="">-- Sila Pilih --</option>
                            <option value="1" <?= ($userData['semester'] ?? '') == 1 ? 'selected' : '' ?>>Semester 1</option>
                            <option value="2" <?= ($userData['semester'] ?? '') == 2 ? 'selected' : '' ?>>Semester 2</option>
                            <option value="3" <?= ($userData['semester'] ?? '') == 3 ? 'selected' : '' ?>>Semester Pendek</option>
                        </select>

                        <label>Tahun Pengajian <span style="color:var(--danger);">*</span>:</label>
                        <select name="year_of_study" required>
                            <option value="">-- Sila Pilih --</option>
                            <option value="1" <?= ($userData['year_of_study'] ?? '') == 1 ? 'selected' : '' ?>>Tahun 1</option>
                            <option value="2" <?= ($userData['year_of_study'] ?? '') == 2 ? 'selected' : '' ?>>Tahun 2</option>
                            <option value="3" <?= ($userData['year_of_study'] ?? '') == 3 ? 'selected' : '' ?>>Tahun 3</option>
                            <option value="4" <?= ($userData['year_of_study'] ?? '') == 4 ? 'selected' : '' ?>>Tahun 4</option>
                            <option value="5" <?= ($userData['year_of_study'] ?? '') == 5 ? 'selected' : '' ?>>Tahun 5</option>
                        </select>

                        <label>PNGK Semasa (2.50 - 4.00) <span style="color:var(--danger);">*</span>:</label>
                        <input type="number" step="0.01" name="pngk" min="2.50" max="4.00" value="<?= htmlspecialchars($userData['pngk'] ?? '') ?>" required>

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
                            $selectedFaculty = $userData['faculty'] ?? '';
                            foreach ($faculties as $f): ?>
                                <option value="<?= $f ?>" <?= $selectedFaculty == $f ? 'selected' : '' ?>><?= $f ?></option>
                            <?php endforeach; ?>
                        </select>

                        <label>Kategori Golongan <span style="color:var(--danger);">*</span>:</label>
                        <select name="category" required>
                            <option value="">-- Sila Pilih --</option>
                            <option value="B40" <?= ($userData['category'] ?? '') == 'B40' ? 'selected' : '' ?>>B40</option>
                            <option value="M40" <?= ($userData['category'] ?? '') == 'M40' ? 'selected' : '' ?>>M40</option>
                            <option value="T20" <?= ($userData['category'] ?? '') == 'T20' ? 'selected' : '' ?>>T20</option>
                            <option value="OKU" <?= ($userData['category'] ?? '') == 'OKU' ? 'selected' : '' ?>>OKU</option>
                        </select>

                        <label>Nama Bank <span style="color:var(--danger);">*</span>:</label>
                        <select name="bank_name" required>
                            <option value="">-- Sila Pilih Bank --</option>
                            <?php foreach ($banks as $bank): ?>
                                <option value="<?= $bank ?>" <?= ($userData['bank_name'] ?? '') == $bank ? 'selected' : '' ?>><?= $bank ?></option>
                            <?php endforeach; ?>
                        </select>

                        <label>No. Akaun Bank <span style="color:var(--danger);">*</span>:</label>
                        <input type="text" name="bank_account" value="<?= htmlspecialchars($userData['bank_account'] ?? '') ?>" required>

                        <!-- ========================================== -->
                        <!--  🔥 BANK STATEMENT FIELD                 -->
                        <!-- ========================================== -->
                        <label style="margin-top:15px;">Penyata Bank (PDF/JPG/PNG):</label>

                        <?php
                        $stmtCheckBank = $pdo->prepare("SELECT bank_statement_file FROM applications WHERE user_id = ? AND bank_statement_file IS NOT NULL LIMIT 1");
                        $stmtCheckBank->execute([$selectedUserId]);
                        $currentBankFile = $stmtCheckBank->fetchColumn();
                        ?>

                        <?php if ($currentBankFile): ?>
                            <div style="display:flex; align-items:center; gap:10px; margin-bottom:8px; background:#f0f7f4; padding:8px 12px; border-radius:6px;">
                                <a href="<?= BASE_URL ?>uploads/bank_statements/<?= $currentBankFile ?>" target="_blank" class="btn btn-sm btn-info">📄 Lihat Bank Statement</a>
                                <label style="display:flex; align-items:center; gap:6px; font-weight:normal; font-size:0.9rem;">
                                    <input type="checkbox" name="remove_bank" value="1"> Padam fail sedia ada
                                </label>
                            </div>
                        <?php else: ?>
                            <div style="background:#fef9e7; padding:8px 12px; border-radius:6px; margin-bottom:8px; font-size:0.9rem; color:#7d6608;">
                                ⚠️ Tiada fail bank statement. Sila upload jika ada.
                            </div>
                        <?php endif; ?>

                        <input type="file" name="bank_statement" accept=".pdf,.jpg,.jpeg,.png" style="display:block; margin-top:5px; padding:6px;">
                        <small style="display:block; color:var(--gray-600); margin-top:4px;">Format PDF, JPG atau PNG. Saiz maksimum 5MB. Biarkan kosong jika tidak mahu mengubah.</small>

                    </fieldset>

                    <div style="text-align:center; margin:20px 0;">
                        <button type="submit" id="submitBtn" class="btn btn-primary">💾 Kemaskini Profil</button>
                        <a href="<?= BASE_URL ?>edit_student_profile.php" class="btn btn-secondary">Reset</a>
                    </div>
                </form>
            </div>
        <?php else: ?>
            <div class="info">
                <p>Sila pilih pelajar dari senarai di sebelah kiri untuk mengemaskini profil.</p>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- ========================================== -->
<!--  🔥 JAVASCRIPT UNTUK PREVENT DOUBLE CLICK  -->
<!-- ========================================== -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('eupForm');
    var btn = document.getElementById('submitBtn');
    
    if (form && btn) {
        form.addEventListener('submit', function(e) {
            // Disable button
            btn.disabled = true;
            btn.textContent = '⏳ Sedang diproses...';
            btn.style.opacity = '0.7';
            btn.style.cursor = 'not-allowed';
            // Allow form submission
            return true;
        });
    }
});
</script>

<?php include 'includes/footer.php'; ?>