<?php
require_once 'includes/config.php';

if (isLoggedIn()) {
    redirect('dashboard.php');
}

$error = '';
$success = '';
$token = $_GET['token'] ?? '';

if (empty($token)) {
    die('Pautan tidak sah.');
}

// Sahkan token
$stmt = $pdo->prepare("SELECT id, name FROM users WHERE reset_token = ? AND reset_token_expiry > NOW()");
$stmt->execute([$token]);
$user = $stmt->fetch();
if (!$user) {
    die('Token tidak sah atau telah tamat tempoh. Sila buat permohonan baharu.');
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die('CSRF token tidak sah.');
    }
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (strlen($password) < 6) {
        $error = 'Kata laluan mesti sekurang-kurangnya 6 aksara.';
    } elseif ($password !== $confirm) {
        $error = 'Kata laluan dan pengesahan tidak sepadan.';
    } else {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $update = $pdo->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_token_expiry = NULL WHERE id = ?");
        $update->execute([$hashed, $user['id']]);
        logActivity('RESET_PASSWORD_TOKEN', "Pengguna {$user['name']} menetapkan semula kata laluan melalui token.");
        $success = 'Kata laluan berjaya ditetapkan semula. Sila log masuk.';
        // Clear token
    }
}

include 'includes/header.php';
?>
<h2>Set Semula Kata Laluan</h2>

<?php if ($success): ?>
    <div class="success"><?= htmlspecialchars($success) ?></div>
    <p style="text-align: center;"><a href="<?= BASE_URL ?>login.php">Log Masuk Sekarang</a></p>
<?php else: ?>
    <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
        <fieldset>
            <legend>Masukkan Kata Laluan Baharu</legend>
            <label>Kata Laluan Baharu (min 6 aksara):</label>
            <input type="password" name="password" required minlength="6">
            <label>Sahkan Kata Laluan:</label>
            <input type="password" name="confirm_password" required minlength="6">
            <div style="text-align:center; margin:20px 0;">
                <button type="submit">Set Semula</button>
            </div>
        </fieldset>
    </form>
<?php endif; ?>
<?php include 'includes/footer.php'; ?>