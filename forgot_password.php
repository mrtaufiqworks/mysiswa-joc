<?php
require_once 'includes/config.php';

// Jika sudah login, redirect
if (isLoggedIn()) {
    redirect('dashboard.php');
}

$message = '';
$error = '';

// ============================================
//  CEK DUPLICATE SUBMISSION (SERVER-SIDE)
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Cek CSRF
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }

    // Cek jika form sudah di-submit (prevent double submit)
    if (isset($_SESSION['forgot_submitted']) && $_SESSION['forgot_submitted'] === true) {
        $error = "Permintaan telah diproses. Sila tunggu sebentar.";
    } else {
        // Set flag bahawa form sedang diproses
        $_SESSION['forgot_submitted'] = true;

        $input = trim($_POST['email_or_username'] ?? '');
        $limit = checkLoginAttempts('forgot_password');
        if (!$limit['can_attempt']) {
            $error = 'Terlalu banyak permintaan. Sila cuba lagi selepas 5 minit.';
        } elseif (empty($input)) {
            $error = 'Sila masukkan username atau emel.';
        } else {
            recordFailedAttempt('forgot_password');
            // ============================================
            //  1. CUBA CARI MENGIKUT USERNAME
            // ============================================
            $stmt = $pdo->prepare("SELECT id, username, name, email FROM users WHERE username = ?");
            $stmt->execute([$input]);
            $user = $stmt->fetch();

            // ============================================
            //  2. JIKA TIDAK JUMPA, CUBA CARI MENGIKUT EMEL
            //     (Dengan mendekripsi setiap emel dan bandingkan)
            // ============================================
            if (!$user) {
                // Ambil semua pengguna (anggaran tidak terlalu ramai)
                $allUsers = $pdo->query("SELECT id, username, name, email FROM users")->fetchAll();
                foreach ($allUsers as $u) {
                    $decryptedEmail = decryptData($u['email']);
                    if (strcasecmp($decryptedEmail, $input) === 0) {
                        $user = $u;
                        break;
                    }
                }
            }

            // Mesej sama untuk semua kes supaya kewujudan akaun tidak terdedah
            $genericMessage = 'Jika akaun wujud, pautan tetapan semula telah dihantar ke emel berdaftar. Sila semak peti masuk (atau spam/junk). Jika tiada, hubungi admin.';
            if (!$user) {
                $message = $genericMessage;
            } else {
                // Jana token
                $token = bin2hex(random_bytes(32));
                $expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));
                $update = $pdo->prepare("UPDATE users SET reset_token = ?, reset_token_expiry = ? WHERE id = ?");
                $update->execute([$token, $expiry, $user['id']]);
                
                // Hantar emel
                $resetLink = BASE_URL . "reset_password.php?token=" . $token;
                $subject = "Tetapan Semula Kata Laluan - MySISWA@JoC";
                $body = '
                <!DOCTYPE html>
                <html>
                <head><meta charset="UTF-8"></head>
                <body style="font-family: Arial, sans-serif; background:#f4f7fc; padding:20px;">
                    <div style="max-width:600px; margin:auto; background:#fff; border-radius:12px; padding:30px; box-shadow:0 4px 12px rgba(0,0,0,0.08);">
                        <h2 style="color:#2a7f62;">Tetapan Semula Kata Laluan</h2>
                        <p>Salam sejahtera <strong>' . htmlspecialchars($user['name']) . '</strong>,</p>
                        <p>Kami menerima permintaan untuk menetapkan semula kata laluan anda. Sila klik pautan di bawah untuk menetapkan kata laluan baharu. Pautan ini sah selama 1 jam.</p>
                        <p><a href="' . $resetLink . '" style="display:inline-block; background:#1b4a7a; color:#fff; padding:10px 30px; border-radius:50px; text-decoration:none;">Tetapkan Semula</a></p>
                        <p style="font-size:12px; color:#888;">Jika anda tidak meminta ini, abaikan emel ini.</p>
                    </div>
                </body>
                </html>
                ';
                $userEmail = decryptData($user['email']);
                if (!empty($userEmail) && filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
                    sendEmail($userEmail, $subject, $body);
                }
                $message = $genericMessage;
            }
        }

        // Reset flag selepas proses selesai (kecuali ada error, kita reset juga)
        unset($_SESSION['forgot_submitted']);
    }
}

include 'includes/header.php';
?>
<h2>Lupa Kata Laluan</h2>

<?php if ($message): ?>
    <div class="success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<form method="post" action="<?= BASE_URL ?>forgot_password.php" id="forgotForm">
    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
    <fieldset>
        <legend>Masukkan Username atau Emel</legend>
        <label>Username atau Emel <span style="color:var(--danger);">*</span>:</label>
        <input type="text" name="email_or_username" value="<?= htmlspecialchars($_POST['email_or_username'] ?? '') ?>" required>
        <div style="text-align:center; margin:20px 0;">
            <button type="submit" id="submitBtn">Hantar Pautan</button>
        </div>
    </fieldset>
</form>
<p style="text-align:center;"><a href="<?= BASE_URL ?>login.php">Kembali ke Log Masuk</a></p>

<!-- ========================================== -->
<!--  JAVASCRIPT UNTUK PREVENT DOUBLE CLICK    -->
<!-- ========================================== -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('forgotForm');
    var submitBtn = document.getElementById('submitBtn');
    var isSubmitting = false;
    
    if (form && submitBtn) {
        form.addEventListener('submit', function(e) {
            // Cek jika sudah dalam proses submit
            if (isSubmitting) {
                e.preventDefault();
                return false;
            }
            
            // Validation client-side (optional)
            var input = document.querySelector('input[name="email_or_username"]');
            if (input && input.value.trim() === '') {
                alert('Sila masukkan username atau emel.');
                return false;
            }
            
            // Disable button and show loading
            isSubmitting = true;
            submitBtn.disabled = true;
            submitBtn.textContent = '⏳ Sedang diproses...';
            submitBtn.style.opacity = '0.7';
            submitBtn.style.cursor = 'not-allowed';
            
            // Re-enable after 10 seconds (in case of network issue)
            setTimeout(function() {
                if (isSubmitting) {
                    isSubmitting = false;
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Hantar Pautan';
                    submitBtn.style.opacity = '1';
                    submitBtn.style.cursor = 'pointer';
                }
            }, 10000);
            
            return true;
        });
    }
});
</script>

<?php include 'includes/footer.php'; ?>