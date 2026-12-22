<?php
require_once 'includes/config.php';
if (!isLoggedIn()) redirect('login.php');

$error = '';
$success = '';


// ============================================
//  SERVER-SIDE: CEK DUPLICATE SUBMISSION
//  Menggunakan session token
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }

    // Cek jika form sudah di-submit (prevent double submit)
    if (isset($_SESSION['form_submitted']) && $_SESSION['form_submitted'] === true) {
        $error = "Permintaan telah diproses. Sila tunggu sebentar.";
        // Reset flag selepas beberapa saat (optional)
        // unset($_SESSION['form_submitted']);
    } else {
        // Set flag bahawa form sedang diproses
        $_SESSION['form_submitted'] = true;

        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        // Validasi
        if (empty($current_password)) {
            $error = "Sila masukkan kata laluan semasa.";
        } elseif (strlen($new_password) < 6) {
            $error = "Kata laluan baharu mestilah sekurang-kurangnya 6 aksara.";
        } elseif ($new_password !== $confirm_password) {
            $error = "Kata laluan baharu dan pengesahan tidak sepadan.";
        } else {
            // Semak kata laluan semasa
            $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($current_password, $user['password'])) {
                $error = "Kata laluan semasa tidak sah.";
            } else {
                // ============================================
                //  CHECK: Password Baru TAK BOLEH SAMA dengan Password Lama
                // ============================================
                if (password_verify($new_password, $user['password'])) {
                    $error = "Kata laluan baharu tidak boleh sama dengan kata laluan semasa. Sila pilih kata laluan yang berbeza.";
                } else {
                    // Kemaskini password
                    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                    $update = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $update->execute([$hashed, $_SESSION['user_id']]);

                    logActivity('CHANGE_PASSWORD', "Pengguna " . $_SESSION['name'] . " menukar kata laluan sendiri.");

                    $success = "✅ Kata laluan anda telah berjaya ditukar.";

                    // Reset flag selepas berjaya
                    unset($_SESSION['form_submitted']);
                }
            }
        }

        // Jika ada error, reset flag supaya user boleh cuba lagi
        if (!empty($error)) {
            unset($_SESSION['form_submitted']);
        }
    }
}

include 'includes/header.php';

// ============================================
//  SEMAK PROFIL PELAJAR - JIKA TIDAK LENGKAP, REDIRECT
// ============================================
if (isStudent()) {
    $stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmtUser->execute([$_SESSION['user_id']]);
    $user = $stmtUser->fetch();
    
    // Decrypt data untuk semak
    $user['email'] = !empty($user['email']) ? decryptData($user['email']) : '';
    $user['phone'] = !empty($user['phone']) ? decryptData($user['phone']) : '';
    $user['ic'] = !empty($user['ic']) ? decryptData($user['ic']) : '';
    $user['bank_account'] = !empty($user['bank_account']) ? decryptData($user['bank_account']) : '';
    
    $requiredFields = ['name', 'matric', 'ic', 'phone', 'email', 'semester', 'year_of_study', 'pngk', 'faculty', 'category', 'bank_name', 'bank_account'];
    $incomplete = false;
    foreach ($requiredFields as $f) {
        if (empty($user[$f])) {
            $incomplete = true;
            break;
        }
    }
    
    if ($incomplete) {
        $_SESSION['warning_message'] = "⚠️ Sila lengkapkan profil anda sebelum menggunakan sistem.";
        redirect('profile_update.php');
    }
}
?>

<h2>Tukar Kata Laluan</h2>

<?php if ($error): ?>
    <div class="error" id="errorMessage"><?= htmlspecialchars($error) ?></div>
    <script>
        // Hilang selepas 4 saat
        setTimeout(function() {
            var msg = document.getElementById('errorMessage');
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

<?php if ($success): ?>
    <div class="success" id="successMessage"><?= $success ?></div>
    <script>
        // Hilang selepas 4 saat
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

<form method="post" action="<?= BASE_URL ?>change_password.php" id="changePasswordForm">
    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">

    <fieldset>
        <legend>Ubah Kata Laluan</legend>

        <label>Kata Laluan Semasa <span style="color:var(--danger);">*</span>:</label>
        <input type="password" name="current_password" id="current_password" required>

        <label>Kata Laluan Baharu (minimum 6 aksara) <span style="color:var(--danger);">*</span>:</label>
        <input type="password" name="new_password" id="new_password" required minlength="6">
        <small style="display:block; color:var(--gray-600); margin-top:-2px; margin-bottom:8px;">Tidak boleh sama dengan kata laluan semasa</small>

        <label>Sahkan Kata Laluan Baharu <span style="color:var(--danger);">*</span>:</label>
        <input type="password" name="confirm_password" id="confirm_password" required minlength="6">

        <div style="text-align:center; margin-top:15px;">
            <button type="submit" class="btn btn-primary" id="submitBtn">Tukar Kata Laluan</button>
        </div>
    </fieldset>
</form>

<script>
// ============================================
//  CLIENT-SIDE: PREVENT DUPLICATE SUBMISSION
//  - Disable button selepas click
//  - Tukar text button
//  - Prevent multiple clicks
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('changePasswordForm');
    var submitBtn = document.getElementById('submitBtn');
    var isSubmitting = false;
    
    if (form) {
        form.addEventListener('submit', function(e) {
            // Cek jika sudah dalam proses submit
            if (isSubmitting) {
                e.preventDefault();
                return false;
            }
            
            // Validation sebelum submit (client-side)
            var currentPass = document.getElementById('current_password').value.trim();
            var newPass = document.getElementById('new_password').value.trim();
            var confirmPass = document.getElementById('confirm_password').value.trim();
            
            if (!currentPass) {
                alert('Sila masukkan kata laluan semasa.');
                return false;
            }
            
            if (newPass.length < 6) {
                alert('Kata laluan baharu mestilah sekurang-kurangnya 6 aksara.');
                return false;
            }
            
            if (newPass !== confirmPass) {
                alert('Kata laluan baharu dan pengesahan tidak sepadan.');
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
                    submitBtn.textContent = 'Tukar Kata Laluan';
                    submitBtn.style.opacity = '1';
                    submitBtn.style.cursor = 'pointer';
                }
            }, 10000);
            
            return true;
        });
    }
});

// ============================================
//  OPTIONAL: Real-time validation
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    var newPass = document.getElementById('new_password');
    var confirmPass = document.getElementById('confirm_password');
    var currentPass = document.getElementById('current_password');
    
    // Password match indicator (optional)
    if (confirmPass) {
        confirmPass.addEventListener('input', function() {
            if (newPass.value && confirmPass.value) {
                if (newPass.value !== confirmPass.value) {
                    confirmPass.style.borderColor = 'var(--danger)';
                } else {
                    confirmPass.style.borderColor = 'var(--success)';
                }
            } else {
                confirmPass.style.borderColor = '';
            }
        });
    }
});
</script>

<?php include 'includes/footer.php'; ?>