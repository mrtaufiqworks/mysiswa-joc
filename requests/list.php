<?php
require_once '../includes/config.php';
require_once '../includes/project_phase.php';
if (!isLoggedIn()) redirect('login.php');

$isAdmin = isAdmin();
$isHQ = isHQ();
$userId = $_SESSION['user_id'];

// ============================================
//  FILTER / CARIAN (GET)
// ============================================
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status = isset($_GET['status']) ? trim($_GET['status']) : '';
$date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';

// ============================================
//  BINA WHERE CLAUSE
// ============================================
$where = [];
$params = [];

// Akses pengguna (staff hanya lihat sendiri)
if (!$isAdmin && !$isHQ) {
    $where[] = "r.user_id = :user_id";
    $params[':user_id'] = $userId;
}

// Carian teks (Nama Projek, Nama Pemohon, Fakulti)
if (!empty($search)) {
    $where[] = "(r.project_name LIKE :search OR r.applicant_name LIKE :search OR r.faculty LIKE :search)";
    $params[':search'] = '%' . $search . '%';
}

// Status
if (!empty($status) && in_array($status, ['pending', 'approved', 'rejected'])) {
    $where[] = "r.status = :status";
    $params[':status'] = $status;
}

// Tarikh Mula (dari)
if (!empty($date_from)) {
    $where[] = "r.start_date >= :date_from";
    $params[':date_from'] = $date_from;
}

// Tarikh Mula (hingga)
if (!empty($date_to)) {
    $where[] = "r.start_date <= :date_to";
    $params[':date_to'] = $date_to;
}

$whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

// ============================================
//  PAGINATION
// ============================================
$perPage = 15;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;

// Kira jumlah permohonan (dengan filter)
$countQuery = "SELECT COUNT(*) FROM requests r $whereClause";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalRequests = $countStmt->fetchColumn();

$pagination = paginate($totalRequests, $perPage, $page);
$offset = $pagination['offset'];

// ============================================
//  QUERY SENARAI PERMOHONAN (dengan filter & pagination)
// ============================================
$query = "
    SELECT r.*, u.name as staff_name,
           (SELECT COUNT(*) FROM applications WHERE request_id = r.id AND status != 'rejected') as total_applicants,
           (SELECT COUNT(*) FROM applications WHERE request_id = r.id) as total_apps,
           (SELECT COUNT(*) FROM applications WHERE request_id = r.id AND status = 'pending') as pending_count,
           (SELECT COUNT(*) FROM applications WHERE request_id = r.id AND status = 'selected') as selected_count,
           (SELECT COUNT(*) FROM applications WHERE request_id = r.id AND status = 'offer_accepted') as offer_accepted_count,
           (SELECT COUNT(*) FROM applications WHERE request_id = r.id AND status = 'submitted') as submitted_count,
           (SELECT COUNT(*) FROM applications WHERE request_id = r.id AND status = 'appointed') as appointed_count,
           (SELECT COUNT(*) FROM applications WHERE request_id = r.id AND status = 'accepted') as accepted_count,
           (SELECT COUNT(*) FROM applications WHERE request_id = r.id AND status = 'saved') as saved_count
    FROM requests r 
    LEFT JOIN users u ON r.user_id = u.id
    $whereClause
    ORDER BY r.id DESC
    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$requests = $stmt->fetchAll();

// ============================================
//  BINA URL PAGINATION DENGAN FILTER
// ============================================
function buildQueryString($filterParams = []) {
    $current = $_GET;
    foreach ($filterParams as $key => $value) {
        if ($value === '' || $value === null) {
            unset($current[$key]);
        } else {
            $current[$key] = $value;
        }
    }
    // Buang page supaya kita set sendiri dalam link
    unset($current['page']);
    return http_build_query($current);
}

$filterQuery = buildQueryString();

include '../includes/header.php';
?>

<h2><?= isStaff() ? 'Projek Saya' : 'Permohonan Projek' ?></h2>

<!-- ========================================== -->
<!--  BORANG FILTER / CARIAN                    -->
<!-- ========================================== -->
<div style="background:#f8f9fa; border:1px solid #dee2e6; padding:15px 18px; margin-bottom:20px;">
    <form method="get" action="<?= BASE_URL ?>requests/list.php" id="filterForm">
        <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap:12px;">
            <!-- Carian Teks -->
            <div>
                <label style="font-size:0.8rem; font-weight:600; color:#495057;">Carian</label>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" 
                       placeholder="Projek / Pemohon / Fakulti" 
                       style="width:100%; padding:6px 10px; border:1px solid #ced4da; border-radius:4px; font-size:0.85rem;">
            </div>
            <!-- Status -->
            <div>
                <label style="font-size:0.8rem; font-weight:600; color:#495057;">Status</label>
                <select name="status" style="width:100%; padding:6px 10px; border:1px solid #ced4da; border-radius:4px; font-size:0.85rem;">
                    <option value="">Semua</option>
                    <option value="pending" <?= $status == 'pending' ? 'selected' : '' ?>>Menunggu</option>
                    <option value="approved" <?= $status == 'approved' ? 'selected' : '' ?>>Diluluskan</option>
                    <option value="rejected" <?= $status == 'rejected' ? 'selected' : '' ?>>Ditolak</option>
                </select>
            </div>
            <!-- Tarikh Mula (dari) -->
            <div>
                <label style="font-size:0.8rem; font-weight:600; color:#495057;">Tarikh Mula</label>
                <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" 
                       style="width:100%; padding:6px 10px; border:1px solid #ced4da; border-radius:4px; font-size:0.85rem;">
            </div>
            <!-- Tarikh Mula (hingga) -->
            <div>
                <label style="font-size:0.8rem; font-weight:600; color:#495057;">Tarikh Akhir</label>
                <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>" 
                       style="width:100%; padding:6px 10px; border:1px solid #ced4da; border-radius:4px; font-size:0.85rem;">
            </div>
        </div>
        <div style="display:flex; gap:10px; margin-top:12px;">
            <button type="submit" class="btn btn-primary" style="padding:6px 20px; font-size:0.85rem;">🔍 Cari</button>
            <a href="<?= BASE_URL ?>requests/list.php" class="btn btn-secondary" style="padding:6px 20px; font-size:0.85rem;">Reset</a>
            <span style="font-size:0.8rem; color:#6c757d; align-self:center; margin-left:auto;">
                <?= $totalRequests ?> rekod dijumpai
            </span>
        </div>
    </form>
</div>

<?php if (isset($_SESSION['error'])): ?>
    <div class="error"><?= htmlspecialchars($_SESSION['error']) ?></div>
    <?php unset($_SESSION['error']); ?>
<?php endif; ?>

<div class="table-responsive">
    <table class="table-requests">
        <thead>
            <tr>
                <th>ID</th>
                <th>Projek</th>
                <th>Pemohon</th>
                <th>Tarikh Lantik</th>
                <th>Dilantik / Kuota</th>
                <th>Permohonan</th>
                <th>Status</th>
                <th>Fasa Semasa</th>
                <th>Tindakan</th>
            </tr>
        </thead>
        <tbody>
        <?php if (count($requests) > 0): ?>
            <?php foreach ($requests as $r): [$phaseLabel, $nextAction, $phaseClass] = getProjectPhase($r); ?>
            <tr>
                <td><?= (int)$r['id'] ?></td>
                <td><strong><?= htmlspecialchars($r['project_name'] ?? '') ?></strong></td>
                <td><?= htmlspecialchars($r['applicant_name'] ?? '') ?><br><small><?= htmlspecialchars($r['faculty'] ?? '') ?></small></td>
                <td><?= date('d/m/Y', strtotime($r['start_date'])) ?></td>
                <td><?= (int)$r['appointed_count'] + (int)$r['accepted_count'] ?> / <?= (int)$r['number_needed'] ?></td>
                <td><span class="badge badge-default"><?= (int)$r['total_applicants'] ?></span></td>
                <td><span class="badge badge-<?= htmlspecialchars($r['status']) ?>"><?= getRequestStatusLabel($r['status']) ?></span></td>
                <td>
                    <span class="badge badge-<?= $phaseClass ?>"><?= htmlspecialchars($phaseLabel) ?></span>
                    <br><small><?= htmlspecialchars($nextAction) ?></small>
                </td>
                <td class="action-links">
                    <a href="<?= BASE_URL ?>requests/view.php?id=<?= (int)$r['id'] ?>" class="btn-action btn-view">Lihat</a>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="9" style="text-align:center; padding:30px;">Tiada permohonan yang sepadan.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Pagination -->
<?php if ($pagination['totalPages'] > 1): ?>
<div class="pagination">
    <?php if ($pagination['currentPage'] > 1): ?>
        <a href="?page=<?= $pagination['currentPage']-1 ?>&<?= $filterQuery ?>">&laquo; Sebelum</a>
    <?php endif; ?>
    <div class="Halaman">Halaman <?= $pagination['currentPage'] ?> daripada <?= $pagination['totalPages'] ?></div>
    <?php if ($pagination['currentPage'] < $pagination['totalPages']): ?>
        <a href="?page=<?= $pagination['currentPage']+1 ?>&<?= $filterQuery ?>">Seterusnya &raquo;</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>