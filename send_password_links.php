<?php
// ============================================
//  HIDUPKAN PAPARAN RALAT (untuk debug)
// ============================================
ini_set('display_errors', 0);

// ============================================
//  LOAD KONFIGURASI (PATH BETUL UNTUK ROOT)
// ============================================
require_once 'includes/config.php';

// ============================================
//  SEMAK LOGIN ADMIN
// ============================================
if (!isAdmin()) {
    redirect('login.php');
}

// ============================================
//  PROSES HANTAR NOTIFIKASI
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['notify'])) {
    // CSRF check
    if (!isset($_POST['csrf_token']) || !verifyCSRF($_POST['csrf_token'])) {
        die("CSRF token tidak sah.");
    }

    $user_ids = $_POST['user_ids'] ?? [];
    if (empty($user_ids)) {
        $_SESSION['error_message'] = "Sila pilih sekurang-kurangnya seorang pengguna.";
    } else {
        $success_count = 0;
        $fail_count = 0;
        $failed_emails = [];

        foreach ($user_ids as $uid) {
            $uid = (int)$uid;
            $stmt = $pdo->prepare("SELECT id, username, name, email, role FROM users WHERE id = ?");
            $stmt->execute([$uid]);
            $user = $stmt->fetch();
            
            if (!$user) {
                $fail_count++;
                $failed_emails[] = "ID #$uid (pengguna tidak dijumpai)";
                continue;
            }

            // ============================================
            //  🔐 DECRYPT EMAIL SEBELUM GUNA
            // ============================================
            $user['email'] = decryptData($user['email']);
            
            // ============================================
            //  SEMAK EMAIL VALID SELEPAS DECRYPT
            // ============================================
            if (empty($user['email']) || !filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
                $fail_count++;
                $failed_emails[] = $user['name'] . " (email tidak sah)";
                continue;
            }

            // Hantar pautan tetapan kata laluan (sah 24 jam). Kata laluan sedia ada tidak diubah.
            $sent = sendPasswordSetupLink($pdo, $user, $user['email'], 24);
            logActivity('NOTIFY_USER', "Admin " . $_SESSION['name'] . " menghantar pautan kata laluan kepada {$user['name']} (ID: $uid)");
            if ($sent) {
                $success_count++;
            } else {
                $fail_count++;
                $failed_emails[] = $user['name'] . " (" . $user['email'] . ")";
            }
        }

        // Set mesej dalam session
        if ($success_count > 0) {
            $_SESSION['success_message'] = "✅ $success_count pengguna berjaya dihantar notifikasi.";
        }
        if ($fail_count > 0) {
            $_SESSION['error_message'] = "⚠️ $fail_count pengguna gagal dihantar. " . implode('; ', $failed_emails);
        }
        if ($success_count == 0 && $fail_count > 0) {
            $_SESSION['error_message'] = "❌ Semua pengguna gagal dihantar. " . implode('; ', $failed_emails);
        }
    }

    // ============================================
    //  REDIRECT UNTUK ELAK DOUBLE SUBMISSION (PRG)
    // ============================================
    redirect('send_password_links.php');
}

// ============================================
//  AMBIL MESEJ DARI SESSION (lepas redirect)
// ============================================
$message = $_SESSION['success_message'] ?? '';
$error = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

// ============================================
//  SENARAI SEMUA PENGGUNA
// ============================================
$stmt = $pdo->query("SELECT id, username, name, email, role FROM users ORDER BY id DESC");
$users = $stmt->fetchAll();

// ============================================
//  DECRYPT EMAIL UNTUK PAPARAN DI SENARAI
// ============================================
foreach ($users as &$user) {
    $user['email'] = decryptData($user['email']);
}
unset($user);

// ============================================
//  PAPARAN
// ============================================
include 'includes/header.php';
?>

<h2>📧 Hantar Notifikasi Maklumat kepada Pengguna</h2>

<p style="margin-bottom:20px; color:var(--gray-600);">
    Pilih pengguna yang ingin dihantar email. Sistem akan menghantar <strong>nama pengguna dan pautan untuk menetapkan kata laluan</strong> (sah 24 jam) melalui email.
</p>

<?php if ($message): ?>
    <div class="success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<form method="post" action="<?= BASE_URL ?>send_password_links.php">
    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
    <input type="hidden" name="notify" value="1">

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th style="width:40px;"><input type="checkbox" id="selectAll" onclick="toggleAll(this)"></th>
                    <th>ID</th>
                    <th>Nama</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Peranan</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                <tr>
                    <td><input type="checkbox" name="user_ids[]" value="<?= $u['id'] ?>" class="user-checkbox"></td>
                    <td><?= $u['id'] ?></td>
                    <td><?= htmlspecialchars($u['name']) ?></td>
                    <td><?= htmlspecialchars($u['username']) ?></td>
                    <td><?= htmlspecialchars($u['email'] ?: '-') ?></td>
                    <td><span class="badge badge-<?= $u['role'] ?>"><?= ucfirst($u['role']) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div style="text-align:center; margin:20px 0;">
        <button type="submit" class="btn btn-primary" style="padding:12px 40px; font-size:1.1rem;" onclick="return confirm('Pastikan anda telah pilih pengguna. Email akan dihantar dengan password baharu. Teruskan?')">
            📧 Hantar Notifikasi
        </button>
        
    </div>
</form>

<script>
function toggleAll(source) {
    var checkboxes = document.querySelectorAll('.user-checkbox');
    checkboxes.forEach(function(cb) {
        cb.checked = source.checked;
    });
}
</script>

<?php include 'includes/footer.php'; ?>