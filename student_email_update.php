<?php
// ============================================
//  STUDENT EMAIL UPDATE & PASSWORD RESET
//  Untuk student yang emailnya NULL
// ============================================
require_once 'includes/config.php';

$message = '';
$error = '';
$showForm = true;

// Jika sudah login, redirect ke dashboard
if (isLoggedIn()) {
    redirect('dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }

    $matric = trim($_POST['matric'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $confirm_email = trim($_POST['confirm_email'] ?? '');
    $ic = preg_replace('/[^0-9]/', '', $_POST['ic'] ?? '');
    $limitKey = substr('emel:' . $matric, 0, 50);

    // Validation
    $limit = checkLoginAttempts($limitKey);
    if (!$limit['can_attempt']) {
        $error = "Terlalu banyak percubaan. Sila cuba lagi selepas 5 minit.";
    } elseif (empty($matric)) {
        $error = "Sila masukkan No. Matrik.";
    } elseif (strlen($ic) !== 12) {
        $error = "Sila masukkan No. K/P 12 digit.";
    } elseif (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Sila masukkan emel yang sah.";
    } elseif ($email !== $confirm_email) {
        $error = "Emel dan pengesahan emel tidak sepadan.";
    } else {
        $stmt = $pdo->prepare("SELECT id, username, name, email, ic FROM users WHERE matric = ? AND role = 'student'");
        $stmt->execute([$matric]);
        $user = $stmt->fetch();

        // Hanya untuk pelajar yang BELUM mempunyai emel, dan No. K/P mesti sepadan
        $verified = $user
            && empty($user['email'])
            && preg_replace('/[^0-9]/', '', (string) decryptData($user['ic'])) === $ic;

        if (!$verified) {
            recordFailedAttempt($limitKey);
            $error = "Maklumat tidak dapat disahkan, atau akaun ini sudah mempunyai emel. Guna 'Lupa Kata Laluan' atau hubungi admin.";
        } elseif (findDuplicateFields($pdo, ['email' => $email], $user['id'])) {
            $error = "Emel ini telah digunakan oleh pengguna lain. Sila guna emel lain.";
        } else {
            try {
                $pdo->beginTransaction();
                $encryptedEmail = encryptData($email);
                $pdo->prepare("UPDATE users SET email = ? WHERE id = ?")->execute([$encryptedEmail, $user['id']]);
                $pdo->prepare("UPDATE applications SET email = ? WHERE user_id = ?")->execute([$encryptedEmail, $user['id']]);

                // Hantar pautan tetapan kata laluan (bukan kata laluan)
                if (sendPasswordSetupLink($pdo, $user, $email, 1)) {
                    $pdo->commit();
                    clearLoginAttempts($limitKey);
                    logActivity('STUDENT_EMAIL_UPDATE', "Pelajar {$user['name']} (ID: {$user['id']}) mendaftarkan emel.", $user['id']);
                    $message = "✅ Emel berjaya dikemaskini. Sila semak emel anda (termasuk Spam/Junk) untuk pautan menetapkan kata laluan.";
                    $showForm = false;
                } else {
                    $pdo->rollBack();
                    $error = "❌ Gagal menghantar emel. Sila cuba lagi atau hubungi admin.";
                }
            } catch (Exception $e) {
                $pdo->rollBack();
                error_log('STUDENT_EMAIL_UPDATE: ' . $e->getMessage());
                $error = "❌ Ralat sistem. Sila hubungi admin.";
            }
        }
    }
}

include 'includes/header.php';
?>

<h2>📧 Kemaskini Emel & Dapatkan Maklumat Log Masuk (Pelajar SAHAJA)</h2>

<?php if ($message): ?>
    <div class="success"><?= $message ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($showForm): ?>
    <p style="margin-bottom:20px;">Masukkan No. Matrik dan emel anda. Sistem akan menghantar password baharu ke emel tersebut.</p>

    <form method="post" action="<?= BASE_URL ?>student_email_update.php">
        <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">

        <fieldset>
            <legend>Maklumat Pelajar</legend>

            <label>No. Matrik <span style="color:var(--danger);">*</span>:</label>
            <input type="text" name="matric" value="<?= htmlspecialchars($_POST['matric'] ?? '') ?>" required placeholder="Contoh: 2240572">

            <label>Emel Baharu <span style="color:var(--danger);">*</span>:</label>
            <input type="text" name="ic" required inputmode="numeric" placeholder="No. K/P (12 digit)" autocomplete="off">

            <label>Emel:</label>
            <input type="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required placeholder="Contoh: ali@gmail.com">

            <label>Sahkan Emel Baharu <span style="color:var(--danger);">*</span>:</label>
            <input type="email" name="confirm_email" value="<?= htmlspecialchars($_POST['confirm_email'] ?? '') ?>" required placeholder="Guna Gmail anda">

            <div style="text-align:center; margin:20px 0;">
                <button type="submit" class="btn btn-primary">Kemaskini</button>
            </div>
        </fieldset>
    </form>

    <p style="text-align:center; margin-top:15px;">
        Sudah ada akaun? <a href="<?= BASE_URL ?>login.php">Log Masuk di sini</a>
    </p>
<?php else: ?>
    <div style="text-align:center; margin-top:20px;">
        <a href="<?= BASE_URL ?>login.php" class="btn btn-secondary">Log Masuk Sekarang</a>
    </div>
<?php endif; ?>

<?php include 'popup_notice.php'; ?>
<?php include 'includes/footer.php'; ?>