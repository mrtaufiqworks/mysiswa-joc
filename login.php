<?php
require_once 'includes/config.php';

// Jika sudah login, redirect ke dashboard
if (isLoggedIn()) {
    redirect('dashboard.php');
}

$error = '';
$remaining_attempts = 5;
$is_blocked = false;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    // ============================================
    //  SEMAK RATE LIMITING
    // ============================================
    if (!empty($username)) {
        $check = checkLoginAttempts($username);
        
        if (!$check['can_attempt']) {
            $error = $check['message'];
            $is_blocked = true;
            // Log percubaan semasa diblock
            logActivity('LOGIN_BLOCKED', "Percubaan login untuk '$username' ditolak - dalam tempoh freeze");
        } else {
            $remaining_attempts = $check['remaining'];
            
            // ============================================
            //  PROSES LOGIN SEBENAR
            // ============================================
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            $passwordOk = $user && password_verify($password, $user['password']);

            if ($passwordOk && isset($user['is_approved']) && (int)$user['is_approved'] === 0) {
                clearLoginAttempts($username);
                $error = "Akaun staf anda masih menunggu kelulusan admin.";
                logActivity('LOGIN_PENDING', "Percubaan log masuk akaun belum diluluskan: '$username'");
            } elseif ($passwordOk) {
                // Elak session fixation
                session_regenerate_id(true);
                // 🔐 SUCCESS - Clear login attempts
                clearLoginAttempts($username);
                
                // Decrypt sensitive data untuk session
                $user['email'] = decryptData($user['email']);
                $user['phone'] = decryptData($user['phone']);
                $user['ic'] = decryptData($user['ic']);
                $user['bank_account'] = decryptData($user['bank_account']);
                
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['name'] = $user['name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['phone'] = $user['phone'];
                
                $_SESSION['show_contact_popup'] = true;
                
                logActivity('LOGIN', "Pengguna $username log masuk");
                redirect('dashboard.php');
            } else {
                // ❌ GAGAL - Rekod percubaan
                if (!empty($username)) {
                    recordFailedAttempt($username);
                    
                    // Semak semula baki selepas rekod
                    $newCheck = checkLoginAttempts($username);
                    if (!$newCheck['can_attempt']) {
                        $error = $newCheck['message'];
                        $is_blocked = true;
                    } else {
                        $remaining_attempts = $newCheck['remaining'];
                        $error = "Nama pengguna atau kata laluan salah. Percubaan berbaki: {$remaining_attempts}";
                    }
                } else {
                    $error = "Nama pengguna atau kata laluan salah.";
                }
                
                logActivity('LOGIN_FAILED', "Percubaan login gagal untuk '$username' dari IP " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
            }
        }
    } else {
        $error = "Sila masukkan nama pengguna.";
    }
}

// Untuk paparan GET - jika ada username dari sebelumnya
$last_username = $_POST['username'] ?? '';

include 'includes/header.php';
?>

<h2>Log Masuk</h2>

<?php if ($error): ?>
    <div class="error" id="errorMessage">
        <?= htmlspecialchars($error) ?>
    </div>
    <script>
        // Hilang selepas 5 saat
        setTimeout(function() {
            var msg = document.getElementById('errorMessage');
            if (msg) {
                msg.style.transition = 'opacity 0.8s ease';
                msg.style.opacity = '0';
                setTimeout(function() {
                    msg.style.display = 'none';
                }, 800);
            }
        }, 5000);
    </script>
<?php endif; ?>

<?php if ($is_blocked): ?>
    <div class="warning" style="border-left-color: var(--danger);">
        <strong>⛔ Akaun Dibekukan</strong>
        <p style="margin-top:8px;">Terlalu banyak percubaan gagal. Sila tunggu <strong>5 minit</strong> sebelum mencuba lagi.</p>
    </div>
<?php endif; ?>

<form method="post" action="<?= BASE_URL ?>login.php">
    <fieldset>

        <label>Nama Pengguna <span style="color:var(--danger);">*</span>:</label>
        <input type="text" name="username" value="<?= htmlspecialchars($last_username) ?>" required <?= $is_blocked ? 'disabled' : '' ?>>

        <label>Kata Laluan <span style="color:var(--danger);">*</span>:</label>
        <input type="password" name="password" required <?= $is_blocked ? 'disabled' : '' ?>>

        <?php if (!$is_blocked && $remaining_attempts < 5): ?>
            <div style="margin-top:10px; font-size:0.85rem; color:var(--gray-600);">
                Percubaan berbaki: <strong><?= $remaining_attempts ?></strong> daripada 5
            </div>
        <?php endif; ?>

        <div style="text-align:center; margin:35px 0;">
            
            <button type="submit" <?= $is_blocked ? 'disabled style="opacity:0.5; cursor:not-allowed;"' : '' ?>>
                <?= $is_blocked ? '⛔ Dibekukan' : 'Log Masuk' ?>
            </button>
             <div style="text-align:center; margin-top:25px;"><a href="<?= BASE_URL ?>forgot_password.php" style="font-size:0.9rem;">Lupa Kata Laluan?</a></div>
        </div>
    </fieldset>
</form>

<p style="margin-top:15px; text-align:center;">
    Belum ada akaun? <a href="<?= BASE_URL ?>register.php">Daftar di sini</a><br>
    Pelajar yang belum ada emel berdaftar? <a href="<?= BASE_URL ?>student_email_update.php">Kemaskini emel</a>
</p>

<script>
// Auto-enable form selepas 5 minit (refresh page)
<?php if ($is_blocked): ?>
    setTimeout(function() {
        location.reload();
    }, 300000); // 5 minit = 300,000ms
<?php endif; ?>
</script>

<?php include 'includes/footer.php'; ?>