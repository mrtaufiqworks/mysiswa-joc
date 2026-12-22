<?php
// ============================================
//  KELULUSAN AKAUN STAF (Admin sahaja)
// ============================================
require_once '../includes/config.php';
if (!isAdmin()) redirect('login.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    $userId = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    // Hanya akaun staf yang MASIH menunggu boleh diubah di sini
    if ($action === 'approve') {
        $stmt = $pdo->prepare("UPDATE users SET is_approved = 1 WHERE id = ? AND role = 'staff' AND is_approved = 0");
    } elseif ($action === 'reject') {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'staff' AND is_approved = 0");
    } else {
        die("Tindakan tidak sah.");
    }
    $stmt->execute([$userId]);

    if ($stmt->rowCount()) {
        logActivity('STAFF_' . strtoupper($action), "Admin " . $_SESSION['name'] . " memproses akaun staf ID $userId");
        $_SESSION['success_message'] = $action === 'approve' ? "✅ Akaun diluluskan." : "Akaun ditolak dan dipadam.";
    }
    redirect('admin/approve_staff.php');
}

$pending = $pdo->query("SELECT id, username, name, email, faculty, position, created_at FROM users
                        WHERE role = 'staff' AND is_approved = 0 ORDER BY created_at DESC")->fetchAll();

$message = $_SESSION['success_message'] ?? '';
unset($_SESSION['success_message']);

include '../includes/header.php';
?>

<h2>Kelulusan Akaun Staf</h2>

<?php if ($message): ?>
    <div class="success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<?php if (!$pending): ?>
    <div class="info">Tiada akaun staf yang menunggu kelulusan.</div>
<?php else: ?>
    <div class="table-responsive">
        <table>
            <thead>
                <tr><th>Nama</th><th>Username</th><th>Emel</th><th>Fakulti</th><th>Jawatan</th><th>Tarikh Daftar</th><th>Tindakan</th></tr>
            </thead>
            <tbody>
            <?php foreach ($pending as $u): ?>
                <tr>
                    <td><?= htmlspecialchars($u['name'] ?? '') ?></td>
                    <td><?= htmlspecialchars($u['username'] ?? '') ?></td>
                    <td><?= htmlspecialchars(decryptData($u['email']) ?? '') ?></td>
                    <td><?= htmlspecialchars($u['faculty'] ?? '') ?></td>
                    <td><?= htmlspecialchars($u['position'] ?? '') ?></td>
                    <td><?= htmlspecialchars($u['created_at'] ?? '') ?></td>
                    <td>
                        <form method="post" style="display:flex; gap:6px; margin:0;">
                            <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                            <button type="submit" name="action" value="approve" class="btn btn-sm btn-success">Lulus</button>
                            <button type="submit" name="action" value="reject" class="btn btn-sm btn-danger"
                                    onclick="return confirm('Tolak dan padam akaun ini?')">Tolak</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
