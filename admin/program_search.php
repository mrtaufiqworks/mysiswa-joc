<?php
// ============================================
//  CARIAN PROGRAM - SENARAI NAMA & NO. MATRIK PELAJAR
//  Untuk Admin & HQ sahaja
// ============================================
require_once '../includes/config.php';
if (!isLoggedIn()) redirect('login.php');
if (!isAdmin() && !isHQ()) {
    die('Akses ditolak. Hanya Admin dan HQ dibenarkan.');
}

$statusLabels = [
    'pending'       => 'Pending',
    'selected'      => 'Selected',
    'submitted'     => 'Submitted',
    'appointed'     => 'Appointed',
    'accepted'      => 'Accepted',
    'saved'         => 'Saved',
    'notinterested' => 'Not Interested',
    'rejected'      => 'Rejected',
    'cancelled'     => 'Cancelled',
];

$q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$status = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
if (!isset($statusLabels[$status])) $status = '';

// ============================================
//  CARIAN
// ============================================
$programs = [];
$totalStudents = 0;

if ($q !== '') {
    // Status ditapis dalam ON supaya program tanpa pelajar tetap dipaparkan
    $join = "a.request_id = r.id";
    $params = [];
    if ($status !== '') {
        $join .= " AND a.status = ?";
        $params[] = $status;
    }
    $params[] = '%' . addcslashes($q, '%_\\') . '%';

    $stmt = $pdo->prepare("
        SELECT r.id AS request_id, r.project_name, r.start_date, r.end_date,
               a.id AS app_id, a.name, a.matric, a.status
        FROM requests r
        LEFT JOIN applications a ON $join
        WHERE r.project_name LIKE ?
        ORDER BY r.id DESC, a.name ASC
    ");
    $stmt->execute($params);

    foreach ($stmt->fetchAll() as $row) {
        $rid = $row['request_id'];
        if (!isset($programs[$rid])) {
            $programs[$rid] = [
                'name'       => $row['project_name'],
                'start_date' => $row['start_date'],
                'end_date'   => $row['end_date'],
                'students'   => [],
            ];
        }
        if ($row['app_id'] !== null) {
            $programs[$rid]['students'][] = $row;
            $totalStudents++;
        }
    }
}

// Cadangan nama program untuk kotak carian
$suggestions = $pdo->query("SELECT DISTINCT project_name FROM requests ORDER BY project_name")->fetchAll(PDO::FETCH_COLUMN);

$formatDate = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '-';

include '../includes/header.php';
?>

<h2>🔍 Carian Program</h2>

<div class="card" style="margin-bottom:20px;">
    <form method="get" action="<?= BASE_URL ?>admin/program_search.php"
          style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
        <input type="text" name="q" list="program-list" value="<?= htmlspecialchars($q) ?>"
               placeholder="Masukkan nama program" required autofocus
               style="flex:1; min-width:220px; margin:0;">
        <datalist id="program-list">
            <?php foreach ($suggestions as $s): ?>
                <option value="<?= htmlspecialchars($s ?? '') ?>"></option>
            <?php endforeach; ?>
        </datalist>
        <select name="status" style="width:auto; margin:0;">
            <option value="">Semua status</option>
            <?php foreach ($statusLabels as $value => $label): ?>
                <option value="<?= $value ?>" <?= $status === $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn">Cari</button>
    </form>
</div>

<?php if ($q !== ''): ?>
    <?php if (empty($programs)): ?>
        <div class="info">Tiada program dijumpai untuk "<?= htmlspecialchars($q) ?>".</div>
    <?php else: ?>
        <p><strong><?= count($programs) ?></strong> program, <strong><?= $totalStudents ?></strong> rekod pelajar.</p>

        <?php foreach ($programs as $rid => $program): ?>
            <div class="card" style="margin-bottom:20px;">
                <h3 style="margin-top:0;"><?= htmlspecialchars($program['name'] ?? '') ?></h3>
                <p>
                    ID: <?= (int)$rid ?> &middot;
                    <?= $formatDate($program['start_date']) ?> - <?= $formatDate($program['end_date']) ?> &middot;
                    <?= count($program['students']) ?> pelajar
                </p>

                <?php if (empty($program['students'])): ?>
                    <p><em>Tiada pelajar<?= $status !== '' ? ' dengan status ini' : '' ?>.</em></p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:60px;">Bil</th>
                                    <th>Nama Pelajar</th>
                                    <th>No. Matrik</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($program['students'] as $i => $student): ?>
                                    <tr>
                                        <td><?= $i + 1 ?></td>
                                        <td><?= htmlspecialchars($student['name'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($student['matric'] ?? '') ?></td>
                                        <td>
                                            <span class="badge badge-<?= htmlspecialchars($student['status'] ?: 'default') ?>">
                                                <?= htmlspecialchars($statusLabels[$student['status']] ?? '-') ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
