<?php
// ============================================
//  PERMOHONAN SEORANG PELAJAR (dibuka dari Senarai Pelajar)
//  Untuk Admin & HQ sahaja
// ============================================
require_once '../includes/config.php';
if (!isAdmin() && !isHQ()) redirect('login.php');

$userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;

$stmt = $pdo->prepare("SELECT name, matric, faculty FROM users WHERE id = ? AND role = 'student'");
$stmt->execute([$userId]);
$student = $stmt->fetch();
if (!$student) redirect('admin/student_list.php');

$stmt = $pdo->prepare("
    SELECT a.id, a.status, r.project_name, r.start_date, r.end_date
    FROM applications a
    JOIN requests r ON a.request_id = r.id
    WHERE a.user_id = ?
    ORDER BY a.applied_at DESC
");
$stmt->execute([$userId]);
$applications = $stmt->fetchAll();

$today = strtotime(date('Y-m-d'));
$activeNames = [];
foreach ($applications as $app) {
    if (in_array($app['status'], ['appointed', 'accepted']) && strtotime($app['end_date']) >= $today) {
        $activeNames[] = $app['project_name'];
    }
}

include '../includes/header.php';
?>

<h2><?= htmlspecialchars(strtoupper($student['name'] ?? '')) ?></h2>
<p><?= htmlspecialchars($student['matric'] ?? '-') ?> &middot; <?= htmlspecialchars($student['faculty'] ?? '-') ?></p>

<p style="display:flex; gap:10px; flex-wrap:wrap;">
    <a href="<?= BASE_URL ?>admin/student_list.php" class="btn btn-secondary btn-sm">Kembali ke Senarai</a>
    <a href="<?= BASE_URL ?>edit_student_profile.php?id=<?= $userId ?>" class="btn btn-sm">Edit Profil</a>
</p>

<?php if (count($activeNames) > 1): ?>
    <div class="error">
        <strong>Amaran:</strong> <?= count($activeNames) ?> projek aktif serentak
        (<?= htmlspecialchars(implode(', ', $activeNames)) ?>). Ini melanggar peraturan "1 pelajar 1 projek".
    </div>
<?php elseif ($activeNames): ?>
    <div class="success">1 projek aktif: <?= htmlspecialchars($activeNames[0]) ?></div>
<?php else: ?>
    <div class="info">Tiada projek aktif.</div>
<?php endif; ?>

<?php if ($applications): ?>
    <div class="table-responsive">
        <table>
            <thead>
                <tr><th>Projek</th><th>Status Permohonan</th><th>Tarikh Mula</th><th>Tarikh Tamat</th><th>Projek</th><th>Tindakan</th></tr>
            </thead>
            <tbody>
            <?php foreach ($applications as $app): $running = strtotime($app['end_date']) >= $today; ?>
                <tr>
                    <td><strong><?= htmlspecialchars($app['project_name'] ?? '') ?></strong></td>
                    <td><span class="badge badge-<?= htmlspecialchars($app['status'] ?? '') ?>"><?= htmlspecialchars(getAppStatusLabel($app['status'])) ?></span></td>
                    <td><?= date('d/m/Y', strtotime($app['start_date'])) ?></td>
                    <td><?= date('d/m/Y', strtotime($app['end_date'])) ?></td>
                    <td><span class="badge badge-<?= $running ? 'approved' : 'cancelled' ?>"><?= $running ? 'Aktif' : 'Tamat' ?></span></td>
                    <td><a href="<?= BASE_URL ?>applications/view.php?id=<?= (int)$app['id'] ?>" class="btn btn-sm btn-info">Lihat</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
