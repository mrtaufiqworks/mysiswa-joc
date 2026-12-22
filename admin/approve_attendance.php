<?php
require_once '../includes/config.php';
if (!isStaff()) redirect('login.php');

$project_id = isset($_GET['project_id']) ? (int)$_GET['project_id'] : 0;
if (!$project_id) die("ID projek tidak sah.");

// Semak projek milik staff
$stmtProj = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND user_id = ? AND status = 'approved'");
$stmtProj->execute([$project_id, $_SESSION['user_id']]);
$project = $stmtProj->fetch();
if (!$project) die("Anda tidak dibenarkan atau projek tidak dijumpai.");

// Proses approve semua
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['approve_all'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    $update = $pdo->prepare("UPDATE attendance_logs l 
                             JOIN applications a ON l.application_id = a.id 
                             SET l.approved = 1, l.approved_by = ?, l.approved_at = NOW()
                             WHERE a.request_id = ? AND l.approved = 0");
    $update->execute([$_SESSION['user_id'], $project_id]);
    logActivity('APPROVE_ALL_ATTENDANCE', "Staff " . $_SESSION['name'] . " meluluskan semua log untuk projek #$project_id");
    $_SESSION['success'] = "✅ Semua log kehadiran telah diluluskan.";
    redirect('admin/approve_attendance.php?project_id=' . $project_id);
    exit;
}

// Proses approve individu
if (isset($_GET['approve']) && is_numeric($_GET['approve'])) {
    $log_id = (int)$_GET['approve'];
    if (!verifyCSRF($_GET['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    $update = $pdo->prepare("UPDATE attendance_logs l 
                             JOIN applications a ON l.application_id = a.id 
                             SET l.approved = 1, l.approved_by = ?, l.approved_at = NOW()
                             WHERE l.id = ? AND a.request_id = ?");
    $update->execute([$_SESSION['user_id'], $log_id, $project_id]);
    logActivity('APPROVE_ATTENDANCE', "Staff " . $_SESSION['name'] . " meluluskan log #$log_id untuk projek #$project_id");
    $_SESSION['success'] = "✅ Log kehadiran diluluskan.";
    redirect('admin/approve_attendance.php?project_id=' . $project_id);
    exit;
}

// Dapatkan semua pelajar dan log
$stmtStudents = $pdo->prepare("
    SELECT a.id as app_id, a.name, a.matric, u.id as user_id, u.name as student_name
    FROM applications a
    JOIN users u ON a.user_id = u.id
    WHERE a.request_id = ? AND a.status = 'accepted'
    ORDER BY u.name ASC
");
$stmtStudents->execute([$project_id]);
$students = $stmtStudents->fetchAll();

$logs = [];
foreach ($students as $s) {
    $stmtLogs = $pdo->prepare("SELECT * FROM attendance_logs WHERE application_id = ? ORDER BY date DESC, clock_in_time DESC");
    $stmtLogs->execute([$s['app_id']]);
    $logs[$s['app_id']] = $stmtLogs->fetchAll();
}

$allApproved = true;
foreach ($logs as $logList) {
    foreach ($logList as $log) {
        if (!$log['approved']) {
            $allApproved = false;
            break 2;
        }
    }
}

include '../includes/header.php';
?>

<h2>✅ Kelulusan Log Kehadiran – <?= htmlspecialchars($project['project_name']) ?></h2>

<?php if (isset($_SESSION['success'])): ?>
    <div class="success"><?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
<?php endif; ?>

<div style="margin-bottom:20px;">
    <a href="<?= BASE_URL ?>requests/view.php?id=<?= $project_id ?>" class="btn btn-secondary">Kembali ke Projek</a>
    <?php if ($allApproved): ?>
        <a href="<?= BASE_URL ?>admin/download_attendance_pdf.php?type=project&id=<?= $project_id ?>" target="_blank" class="btn btn-success">📄 Cetak Rekod Bertugas (PDF)</a>
    <?php else: ?>
        <span class="btn btn-secondary" style="opacity:0.6; cursor:not-allowed;">📄 Cetak Rekod (Sahaja jika semua diluluskan)</span>
    <?php endif; ?>
</div>

<?php if (count($students) > 0): ?>
    <?php foreach ($students as $s): ?>
        <div class="card" style="margin-bottom:20px;">
            <h4><?= htmlspecialchars($s['student_name']) ?> (<?= htmlspecialchars($s['matric']) ?>)</h4>
            <?php if (count($logs[$s['app_id']]) > 0): ?>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Tarikh</th>
                                <th>Clock In</th>
                                <th>Clock Out</th>
                                <th>Jam</th>
                                <th>Cuti?</th>
                                <th>Status</th>
                                <th>Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($logs[$s['app_id']] as $log): ?>
                            <tr>
                                <td><?= date('d/m/Y', strtotime($log['date'])) ?></td>
                                <td><?= date('h:i A', strtotime($log['clock_in_time'])) ?></td>
                                <td><?= $log['clock_out_time'] ? date('h:i A', strtotime($log['clock_out_time'])) : '-' ?></td>
                                <td><?= number_format($log['hours_worked'], 2) ?></td>
                                <td><?= $log['is_holiday'] ? '✅' : '-' ?></td>
                                <td>
                                    <?php if ($log['approved']): ?>
                                        <span class="badge badge-approved">✅ Diluluskan</span>
                                    <?php else: ?>
                                        <span class="badge badge-pending">⏳ Menunggu</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!$log['approved']): ?>
                                        <a href="<?= BASE_URL ?>admin/approve_attendance.php?project_id=<?= $project_id ?>&approve=<?= $log['id'] ?>&csrf_token=<?= generateCSRF() ?>" 
                                           class="btn btn-sm btn-success" 
                                           onclick="return confirm('Luluskan log ini?')">✅ Lulus</a>
                                    <?php else: ?>
                                        <span style="color:var(--gray-500);">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (!$allApproved): ?>
                <form method="post" style="margin-top:10px;">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                    <input type="hidden" name="approve_all" value="1">
                    <button type="submit" class="btn btn-warning" onclick="return confirm('Luluskan SEMUA log yang belum diluluskan?')">✅ Luluskan Semua</button>
                </form>
                <?php endif; ?>
            <?php else: ?>
                <p>Tiada log kehadiran.</p>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php else: ?>
    <div class="info">Tiada pelajar yang diterima untuk projek ini.</div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>