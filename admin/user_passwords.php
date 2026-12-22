<?php
require_once '../includes/config.php';
if (!isAdmin()) redirect('login.php');

// ============================================
//  PAGINATION
// ============================================
$perPage = 100;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;

// Kira jumlah pengguna
$totalStmt = $pdo->query("SELECT COUNT(*) FROM users");
$totalUsers = $totalStmt->fetchColumn();

$pagination = paginate($totalUsers, $perPage, $page);
$offset = $pagination['offset'];

// ============================================
//  PROSES RESET PASSWORD (PRG)
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'reset') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    $user_id = (int)($_POST['user_id'] ?? 0);
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $error = '';
    if ($user_id <= 0) {
        $error = "Sila pilih pengguna.";
    } elseif (strlen($new_password) < 6) {
        $error = "Kata laluan baharu mestilah sekurang-kurangnya 6 aksara.";
    } elseif ($new_password !== $confirm_password) {
        $error = "Kata laluan dan pengesahan tidak sepadan.";
    } else {
        $stmt = $pdo->prepare("SELECT id, name, role FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        if (!$user) {
            $error = "Pengguna tidak dijumpai.";
        } else {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $update = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $update->execute([$hashed, $user_id]);

            logActivity('RESET_PASSWORD', "Admin " . $_SESSION['name'] . " mereset password untuk " . $user['name'] . " (ID: $user_id)");

            $_SESSION['success_message'] = "✅ Kata laluan untuk <strong>" . htmlspecialchars($user['name']) . "</strong> telah berjaya direset.";
            redirect('admin/user_passwords.php');
        }
    }
    if ($error) {
        $_SESSION['error_message'] = $error;
        redirect('admin/user_passwords.php');
    }
}

// ============================================
//  PAPAR MESEJ DARI SESSION
// ============================================
$message = $_SESSION['success_message'] ?? '';
$error = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

// ============================================
//  SENARAI PENGGUNA (dengan pagination & order DESC id)
// ============================================
$stmt = $pdo->prepare("SELECT id, username, name, email, role, position FROM users ORDER BY id DESC LIMIT ? OFFSET ?");
$stmt->bindValue(1, $perPage, PDO::PARAM_INT);
$stmt->bindValue(2, $offset, PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

include '../includes/header.php';
?>

<h2>🔑 Reset Kata Laluan Pengguna</h2>

<?php if ($message): ?>
    <div class="success"><?= $message ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div style="display:flex; flex-wrap:wrap; gap:30px; margin-top:0px;">
    <!-- Senarai Pengguna -->
    <div style="flex:1; min-width:300px;">
        <h3>Senarai Pengguna</h3>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nama</th>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($users) > 0): ?>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><?= $u['id'] ?></td>
                            <td><?= htmlspecialchars($u['name']) ?></td>
                            <td><?= htmlspecialchars($u['username']) ?></td>
                            <td><span class="badge badge-<?= $u['role'] ?>"><?= ucfirst($u['role']) ?></span></td>
                            <td>
                                <button class="btn btn-sm btn-warning" onclick="selectUser(<?= (int)$u['id'] ?>, <?= htmlspecialchars(json_encode((string)$u['name']), ENT_QUOTES) ?>)">Pilih</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="5" style="text-align:center;">Tiada pengguna.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- ====== PAGINATION ====== -->
        <?php if ($pagination['totalPages'] > 1): ?>
<div class="pagination">
    <?php if ($pagination['currentPage'] > 1): ?>
        <a href="?page=<?= $pagination['currentPage']-1 ?>">&laquo; Sebelum</a>
    <?php endif; ?>
    <div class="Halaman">Halaman <?= $pagination['currentPage'] ?> daripada <?= $pagination['totalPages'] ?></div>
    <?php if ($pagination['currentPage'] < $pagination['totalPages']): ?>
        <a href="?page=<?= $pagination['currentPage']+1 ?>">Seterusnya &raquo;</a>
    <?php endif; ?>
</div>
        <?php endif; ?>
        <!-- ======================== -->
    </div>

    <!-- Borang Reset Password -->
    <div style="flex:1; min-width:300px; background:var(--gray-100); padding:20px; border-radius:var(--border-radius);">
        <h3>Reset Password</h3>
        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
            <input type="hidden" name="action" value="reset">
            <input type="hidden" name="user_id" id="user_id" value="">

            <label>Pengguna Dipilih:</label>
            <div id="selected_user" style="padding:10px; background:white; border-radius:6px; border:1px solid var(--gray-300); margin-bottom:15px;">
                <span style="color:var(--gray-600);">Tiada pengguna dipilih.</span>
            </div>

            <label>Kata Laluan Baharu:</label>
            <input type="password" name="new_password" id="new_password" required minlength="6">

            <label>Sahkan Kata Laluan:</label>
            <input type="password" name="confirm_password" id="confirm_password" required minlength="6">

            <button type="submit" class="btn btn-danger" style="margin-top: 15px;" onclick="return confirm('Anda pasti mahu mereset password pengguna ini?')">Reset Password</button>
        </form>
    </div>
</div>

<script>
function selectUser(id, name) {
    document.getElementById('user_id').value = id;
    var target = document.getElementById('selected_user');
    var strong = document.createElement('strong');
    strong.textContent = name;
    target.replaceChildren(strong, ' (ID: ' + id + ')');
    document.getElementById('new_password').value = '';
    document.getElementById('confirm_password').value = '';
}
</script>

<?php include '../includes/footer.php'; ?>