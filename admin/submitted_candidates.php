<?php
require_once '../includes/config.php';
if (!isAdmin() && !isHQ()) redirect('login.php');

// ============================================
//  PROSES HANTAR REMINDER (POST)
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_reminder'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    $rid = (int)$_POST['request_id'];
    // Dapatkan statistik terkini
    $stmtStat = $pdo->prepare("
        SELECT 
            r.number_needed,
            COUNT(CASE WHEN a.status IN ('appointed', 'accepted', 'submitted') THEN 1 END) as total_processed
        FROM requests r
        LEFT JOIN applications a ON r.id = a.request_id
        WHERE r.id = ?
    ");
    $stmtStat->execute([$rid]);
    $stat = $stmtStat->fetch();
    if ($stat) {
        $needed = (int)$stat['number_needed'];
        $current = (int)$stat['total_processed'];
        $missing = max(0, $needed - $current);
        if ($missing > 0) {
            sendReminderEmail($pdo, $rid, $needed, $current, $missing);
            $_SESSION['success_message'] = "✅ Reminder emel telah dihantar kepada Staf dan Admin.";
        } else {
            $_SESSION['error_message'] = "Kuota telah penuh. Tiada reminder diperlukan.";
        }
    }
    redirect('admin/submitted_candidates.php');
    exit;
}

// ============================================
//  TAMBAH STATUS SAVED DALAM QUERY
// ============================================
$perPage = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;

$totalStmt = $pdo->query("SELECT COUNT(DISTINCT request_id) FROM applications WHERE status IN ('submitted', 'appointed', 'accepted', 'saved')");
$totalRequests = $totalStmt->fetchColumn();

$pagination = paginate($totalRequests, $perPage, $page);
$offset = $pagination['offset'];

$reqStmt = $pdo->prepare("SELECT DISTINCT request_id FROM applications WHERE status IN ('submitted', 'appointed', 'accepted', 'saved') ORDER BY request_id DESC LIMIT ? OFFSET ?");
$reqStmt->bindValue(1, $perPage, PDO::PARAM_INT);
$reqStmt->bindValue(2, $offset, PDO::PARAM_INT);
$reqStmt->execute();
$requestIds = $reqStmt->fetchAll(PDO::FETCH_COLUMN);

$groups = [];
if (!empty($requestIds)) {
    $placeholders = implode(',', array_fill(0, count($requestIds), '?'));
    $stmt = $pdo->prepare("
        SELECT a.*, r.project_name, r.faculty, r.number_needed,
               r.user_id as staff_user_id, u.name as staff_name
        FROM applications a 
        JOIN requests r ON a.request_id = r.id 
        JOIN users u ON r.user_id = u.id
        WHERE a.status IN ('submitted', 'appointed', 'accepted', 'saved') AND r.id IN ($placeholders)
        ORDER BY r.id DESC, a.name ASC
    ");
    $stmt->execute($requestIds);
    $apps = $stmt->fetchAll();

    foreach ($apps as $a) {
        $groups[$a['request_id']][] = $a;
    }
}

include '../includes/header.php';
?>

<style>
.badge-saved {
    background: #fff3e0;
    color: #e65100;
}
.quota-meter {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.quota-bar {
    width: 160px;
    height: 10px;
    background: #e9ecef;
    border-radius: 10px;
    overflow: hidden;
}
.quota-bar .fill {
    height: 100%;
    background: var(--success);
    border-radius: 10px;
    transition: width 0.5s ease;
}
.quota-bar .fill.warning {
    background: var(--warning);
}
.quota-bar .fill.danger {
    background: var(--danger);
}
.quota-label {
    font-size: 0.9rem;
    font-weight: 600;
}
.quota-label .missing {
    color: var(--danger);
}
</style>

<h2 style="margin-bottom: 20px">Lantikan &amp; Bayaran</h2>

<?php if (isset($_SESSION['success_message'])): ?>
    <div class="success"><?= $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
<?php endif; ?>
<?php if (isset($_SESSION['error_message'])): ?>
    <div class="error"><?= $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
<?php endif; ?>

<?php if (count($groups) > 0): ?>
    <?php foreach ($groups as $rid => $students): 
        // ============================================
        //  KIRA STATISTIK UNTUK PROJEK INI
        // ============================================
        $totalStudents = count($students);
        $needed = (int)$students[0]['number_needed'];
        $staffName = $students[0]['staff_name'] ?? 'Tidak diketahui';

        // Kira pelajar mengikut status
        $counts = [
            'submitted' => 0,
            'appointed' => 0,
            'accepted' => 0,
            'saved' => 0
        ];
        foreach ($students as $s) {
            if (isset($counts[$s['status']])) {
                $counts[$s['status']]++;
            }
        }

        $processed = $counts['appointed'] + $counts['accepted'] + $counts['submitted'];
        $missing = max(0, $needed - $processed);
        $percent = $needed > 0 ? round(($processed / $needed) * 100, 0) : 0;
        $isComplete = ($processed >= $needed);

        // ============================================
        //  SEMAK SAMA ADA PELAJAR 'submitted'
        // ============================================
        $submittedCount = $counts['submitted'];
        $isProcessed = ($submittedCount == 0); // Tiada pelajar submitted = semua sudah diproses
    ?>
        
        <div class="card" style="margin-bottom: 30px; padding: 0; overflow: hidden;">
            <!-- HEADER – KLIK UNTUK TOGGLE -->
            <div class="collapse-header" style="background: var(--primary); color: #fff; padding: 12px 20px; cursor: pointer; display: flex; flex-direction: column; gap: 8px;" onclick="toggleCollapse('collapse_<?= $rid ?>')">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; width: 100%;">
                    <span style="display: flex; align-items: center; gap: 8px;">
                        <span id="icon_<?= $rid ?>" style="transition: transform 0.3s;">▶</span>
                        <strong>Projek:</strong> <?= htmlspecialchars($students[0]['project_name']) ?>
                    </span>
                    <span style="display: flex; gap: 15px; flex-wrap: wrap; align-items: center;">
                        <span><strong>ID:</strong> <?= $rid ?></span>
                        <span><strong>Staf:</strong> <?= htmlspecialchars($staffName) ?></span>
                        <span><strong>Surat Lantikan:</strong> <?php echo $isProcessed ? '✅' : '❌'; ?></span>
                    </span>
                </div>
                
                <!-- ===== PETUNJUK KUOTA ===== -->
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 15px; margin-top: 4px; background: rgba(255,255,255,0.1); padding: 6px 12px; border-radius: 6px; width: 100%;">
                    <div class="quota-meter">
                        <span style="font-size:0.85rem; font-weight:500;">Kuota:</span>
                        <span class="quota-label">
                            <?= $processed ?> / <?= $needed ?>
                            <?php if ($isComplete): ?>
                                <span style="color: var(--success);">✅ Cukup</span>
                            <?php else: ?>
                                <span class="missing">⚠️ Kurang <?= $missing ?> orang</span>
                            <?php endif; ?>
                        </span>
                        <div class="quota-bar">
                            <div class="fill <?= $percent >= 100 ? '' : ($percent >= 50 ? 'warning' : 'danger') ?>" 
                                 style="width: <?= min(100, $percent) ?>%;"></div>
                        </div>
                    </div>
                    <div style="display: flex; gap: 12px; font-size:0.8rem; flex-wrap:wrap;">
                        <span>📤 JOC: <?= $counts['submitted'] ?></span>
                        <span>✅ Lantik: <?= $counts['appointed'] ?></span>
                        <!--<span>📄 Terima: <?= $counts['accepted'] ?></span>-->
                        <!--<span>💾 Simpan: <?= $counts['saved'] ?></span>-->
                    </div>
                </div>
            </div>

            <!-- KANDUNGAN – DEFAULT TERTUTUP -->
            <div id="collapse_<?= $rid ?>" class="collapse-content" style="display: none; padding: 20px 20px 15px 20px;">
                <p style="margin-bottom:15px; font-size:0.9rem; color:var(--gray-600);">
                    Fakulti/Jabatan: <?= htmlspecialchars($students[0]['faculty']) ?> | 
                    Keperluan: <?= $students[0]['number_needed'] ?> pelatih
                    <?php if (!$isComplete): ?>
                        <span style="color:var(--danger); font-weight:bold;"> | ❗ Kekurangan <?= $missing ?> pelatih lagi</span>
                    <?php endif; ?>
                </p>
                
                <div class="table-responsive">
                    <table class="table-selected">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th>No. Matrik</th>
                                <th>Status Terkini</th>
                                <th>Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($students as $s): ?>
                            <tr>
                                <td><?= htmlspecialchars(strtoupper($s['name'])) ?></td>
                                <td><?= htmlspecialchars($s['matric']) ?></td>
                                <td>
                                    <?php if ($s['status'] == 'submitted'): ?>
                                        <span class="badge badge-submitted">Dihantar ke JOC</span>
                                    <?php elseif ($s['status'] == 'appointed'): ?>
                                        <span class="badge badge-warning">Ditawarkan kepada Pelajar</span>
                                    <?php elseif ($s['status'] == 'accepted'): ?>
                                        <span class="badge badge-success">Terima Tawaran</span>
                                    <?php elseif ($s['status'] == 'notinterested'): ?>
                                        <span class="badge badge-danger">Tolak Tawaran</span>
                                    <?php elseif ($s['status'] == 'saved'): ?>
                                        <span class="badge badge-saved">Simpanan</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="<?= BASE_URL ?>applications/view.php?id=<?= $s['id'] ?>" class="btn btn-sm btn-info">🔍 Lihat Profil</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- BUTANG TINDAKAN -->
                <div style="text-align: center; margin-top:15px; display:flex; gap:10px; justify-content:center; flex-wrap:wrap;">

                    <?php if ($isProcessed): ?>
                        <span class="btn btn-secondary btn-sm" style="opacity:0.8; cursor:default; background:#28a745; color:#fff; border-color:#28a745;">
                            ✅ Telah Diproses
                        </span>
                        <!-- BUTANG MUAT TURUN DATA PELATIH -->
                        <a href="<?= BASE_URL ?>requests/export_excel.php?type=data_pelatih&id=<?= $rid ?>" class="btn btn-info btn-sm">
                            Muat Turun Data Pelatih
                        </a>
                        <a href="<?= BASE_URL ?>admin/bulk_download_letters_only.php?id=<?= $rid ?>" class="btn btn-secondary btn-sm">
                            Surat Lantikan
                        </a>
                        <a href="<?= BASE_URL ?>admin/bulk_payment_export.php?id=<?= $rid ?>" class="btn btn-success btn-sm">
                            Muat Turun Bulk Payment
                        </a>
                    <?php else: ?>
                        <a href="<?= BASE_URL ?>requests/export_excel.php?id=<?= $rid ?>" class="btn btn-success btn-sm" onclick="return confirm('Export Excel ini akan melantik semua pelajar yang telah dihantar. Teruskan?')">
                            Muat Turun Excel & Lantik
                        </a>
                    <?php endif; ?>

                    <!-- ===== BUTANG REMINDER (jika masih kurang) ===== -->
                    <?php if (!$isComplete): ?>
                        <form method="post" action="" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                            <input type="hidden" name="request_id" value="<?= $rid ?>">
                            <input type="hidden" name="send_reminder" value="1">
                            <button type="submit" class="btn btn-warning btn-sm" onclick="return confirm('Hantar emel reminder kepada Staf dan Admin tentang kekurangan <?= $missing ?> pelatih?')">
                                📧 Reminder (Kurang <?= $missing ?>)
                            </button>
                        </form>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    <?php endforeach; ?>

<div class="pagination">
    <?php if ($pagination['currentPage'] > 1): ?>
        <a href="?page=<?= $pagination['currentPage']-1 ?>">&laquo; Sebelum</a>
    <?php endif; ?>
    <div class="Halaman">Halaman <?= $pagination['currentPage'] ?> daripada <?= $pagination['totalPages'] ?></div>
    <?php if ($pagination['currentPage'] < $pagination['totalPages']): ?>
        <a href="?page=<?= $pagination['currentPage']+1 ?>">Seterusnya &raquo;</a>
    <?php endif; ?>
</div>

<?php else: ?>
    <div class="info">Tiada calon terpilih yang dihantar pada masa ini.</div>
<?php endif; ?>

<script>
function toggleCollapse(id) {
    var content = document.getElementById(id);
    var icon = document.getElementById('icon_' + id.replace('collapse_', ''));
    if (content.style.display === 'none') {
        content.style.display = 'block';
        if (icon) icon.textContent = '▼';
    } else {
        content.style.display = 'none';
        if (icon) icon.textContent = '▶';
    }
}
</script>

<?php include '../includes/footer.php'; ?>