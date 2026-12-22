<?php
// ============================================
//  SENARAI PELAJAR & STATISTIK PERMOHONAN
//  Untuk Admin & HQ sahaja
// ============================================
require_once '../includes/config.php';
if (!isLoggedIn()) redirect('../login.php');
if (!isAdmin() && !isHQ()) {
    die('Akses ditolak. Hanya Admin dan HQ dibenarkan.');
}

// ============================================
//  FILTER / CARIAN (GET)
// ============================================
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$profile_filter = isset($_GET['profile_filter']) ? trim($_GET['profile_filter']) : 'all';
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'name';
$sort_dir = isset($_GET['sort_dir']) && $_GET['sort_dir'] === 'desc' ? 'DESC' : 'ASC';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 80;

// ============================================
//  BINA WHERE CLAUSE (hanya untuk search)
// ============================================
$where = [];
$params = [];

if (!empty($search)) {
    $where[] = "(u.name LIKE :search OR u.matric LIKE :search OR u.faculty LIKE :search)";
    $params[':search'] = '%' . $search . '%';
}
// Disambung selepas "WHERE u.role = 'student'", jadi guna AND
$whereClause = !empty($where) ? "AND " . implode(" AND ", $where) : "";

// ============================================
//  DAPATKAN SEMUA PELAJAR (termasuk has_bank_statement)
// ============================================
$sql = "
    SELECT 
        u.id,
        u.name,
        u.matric,
        u.faculty,
        u.created_at,
        u.ic,
        u.phone,
        u.email,
        u.semester,
        u.year_of_study,
        u.pngk,
        u.category,
        u.bank_name,
        u.bank_account,
        (SELECT COUNT(*) FROM applications WHERE user_id = u.id AND bank_statement_file IS NOT NULL) AS has_bank_statement
    FROM users u
    WHERE u.role = 'student'
    " . $whereClause . "
    ORDER BY u.name ASC
";

$stmt = $pdo->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$allStudents = $stmt->fetchAll();

// ============================================
//  PROSES DATA DI PHP - KIRA PROFIL LENGKAP, BANK STATEMENT, STATISTIK
// ============================================
$processedStudents = [];
$totalApplied = 0;
$totalActive = 0;
$totalCompleted = 0;
$totalPending = 0;
$totalComplete = 0;           // Lengkap (semua medan + ada bank statement)
$totalIncomplete = 0;         // Tidak lengkap (ada medan kosong)
$totalNoBankStatement = 0;    // Lengkap medan tapi tiada bank statement

foreach ($allStudents as $u) {
    // Decrypt data sensitif
    $ic = decryptData($u['ic']);
    $phone = decryptData($u['phone']);
    $email = decryptData($u['email']);
    $bank_account = decryptData($u['bank_account']);
    
    // Semak sama ada semua medan users lengkap
    $fieldsComplete = (
        !empty($u['name']) &&
        !empty($u['matric']) &&
        !empty($ic) &&
        !empty($phone) &&
        !empty($email) &&
        !empty($u['semester']) &&
        !empty($u['year_of_study']) &&
        !empty($u['pngk']) &&
        !empty($u['faculty']) &&
        !empty($u['category']) &&
        !empty($u['bank_name']) &&
        !empty($bank_account)
    );
    
    $hasBankStatement = ($u['has_bank_statement'] > 0);
    
    // Tentukan status profil
    if ($fieldsComplete && $hasBankStatement) {
        $profileStatus = 'complete';
        $profileLabel = '✅ Lengkap';
        $profileBadge = 'bg-complete';
        $totalComplete++;
    } elseif ($fieldsComplete && !$hasBankStatement) {
        $profileStatus = 'no_bank';
        $profileLabel = '📄 Bank Statement Tiada';
        $profileBadge = 'bg-warning';
        $totalNoBankStatement++;
    } else {
        $profileStatus = 'incomplete';
        $profileLabel = '⚠️ Tidak Lengkap';
        $profileBadge = 'bg-incomplete';
        $totalIncomplete++;
    }
    
    // Kira statistik permohonan
    $stmtApps = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE user_id = ?");
    $stmtApps->execute([$u['id']]);
    $total_applied = $stmtApps->fetchColumn();
    
    $stmtActive = $pdo->prepare("
        SELECT COUNT(*) 
        FROM applications a 
        JOIN requests r ON a.request_id = r.id 
        WHERE a.user_id = ? 
          AND a.status IN ('appointed', 'accepted') 
          AND r.end_date >= CURDATE()
    ");
    $stmtActive->execute([$u['id']]);
    $total_active = $stmtActive->fetchColumn();
    
    $stmtCompleted = $pdo->prepare("
        SELECT COUNT(*) 
        FROM applications a 
        JOIN requests r ON a.request_id = r.id 
        WHERE a.user_id = ? 
          AND a.status IN ('appointed', 'accepted') 
          AND r.end_date < CURDATE()
    ");
    $stmtCompleted->execute([$u['id']]);
    $total_completed = $stmtCompleted->fetchColumn();
    
    $stmtPending = $pdo->prepare("
        SELECT COUNT(*) 
        FROM applications a 
        WHERE a.user_id = ? 
          AND a.status IN ('pending', 'saved', 'selected', 'offer_accepted', 'submitted')
    ");
    $stmtPending->execute([$u['id']]);
    $total_pending = $stmtPending->fetchColumn();
    
    // Kumpul aggregate
    $totalApplied += $total_applied;
    $totalActive += $total_active;
    $totalCompleted += $total_completed;
    $totalPending += $total_pending;
    
    $processedStudents[] = [
        'id' => $u['id'],
        'name' => $u['name'],
        'matric' => $u['matric'],
        'faculty' => $u['faculty'],
        'created_at' => $u['created_at'],
        'profile_status' => $profileStatus,
        'profile_label' => $profileLabel,
        'profile_badge' => $profileBadge,
        'total_applied' => $total_applied,
        'total_active' => $total_active,
        'total_completed' => $total_completed,
        'total_pending' => $total_pending
    ];
}

// ============================================
//  FILTER PROFIL (PHP)
// ============================================
if ($profile_filter === 'complete') {
    $processedStudents = array_filter($processedStudents, function($s) {
        return $s['profile_status'] === 'complete';
    });
} elseif ($profile_filter === 'no_bank') {
    $processedStudents = array_filter($processedStudents, function($s) {
        return $s['profile_status'] === 'no_bank';
    });
} elseif ($profile_filter === 'incomplete') {
    $processedStudents = array_filter($processedStudents, function($s) {
        return $s['profile_status'] === 'incomplete';
    });
}

// Re-index array
$processedStudents = array_values($processedStudents);
$totalStudentsFiltered = count($processedStudents);

// ============================================
//  SORT (PHP)
// ============================================
usort($processedStudents, function($a, $b) use ($sort, $sort_dir) {
    $key = $sort;
    if ($key === 'total_applied') {
        $valA = $a['total_applied'];
        $valB = $b['total_applied'];
    } else {
        $valA = strtolower($a[$key] ?? '');
        $valB = strtolower($b[$key] ?? '');
    }
    if ($sort_dir === 'ASC') {
        return $valA <=> $valB;
    } else {
        return $valB <=> $valA;
    }
});

// ============================================
//  EKSPORT CSV (ikut tapisan & susunan semasa)
// ============================================
if (isset($_GET['export'])) {
    // Elak formula dilaksanakan bila dibuka dalam Excel
    $safe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="senarai_pelajar_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Nama', 'No. Matrik', 'Fakulti', 'Tarikh Daftar', 'Status Profil', 'Jumlah Mohon', 'Aktif', 'Tamat', 'Menunggu']);
    foreach ($processedStudents as $row) {
        fputcsv($out, array_map($safe, [
            $row['name'], $row['matric'], $row['faculty'], $row['created_at'], strip_tags($row['profile_label']),
            $row['total_applied'], $row['total_active'], $row['total_completed'], $row['total_pending'],
        ]));
    }
    fclose($out);
    logActivity('EXPORT_STUDENT_LIST', 'Eksport ' . count($processedStudents) . ' rekod pelajar');
    exit;
}

// ============================================
//  PAGINATION (PHP)
// ============================================
$totalPages = ceil($totalStudentsFiltered / $perPage);
$page = min($page, max(1, $totalPages));
$offset = ($page - 1) * $perPage;
$students = array_slice($processedStudents, $offset, $perPage);

// ============================================
//  BUILD QUERY STRING UNTUK PAGINATION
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
    unset($current['page']);
    return http_build_query($current);
}
$filterQuery = buildQueryString();

include '../includes/header.php';
?>

<style>
/* Gaya konsisten dengan project_monitoring.php */
.student-stat-container {
    background: #ffffff;
    border-radius: 0px;
    border: 1px solid #d0d7de;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}

.student-table {
    width: 100%;
    min-width: 1000px;
    border-collapse: collapse;
    font-size: 0.85rem;
    font-family: 'Segoe UI', Arial, sans-serif;
}
.student-table thead th {
    background: #1a3a5c;
    color: #ffffff;
    padding: 10px 12px;
    text-align: left;
    font-weight: 600;
    font-size: 0.78rem;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    white-space: nowrap;
    position: sticky;
    top: 0;
    z-index: 10;
}
.student-table thead th.center {
    text-align: center;
}
.student-table thead th a {
    color: #fff;
    text-decoration: none;
}
.student-table thead th a:hover {
    text-decoration: underline;
}
.student-table tbody td {
    padding: 9px 12px;
    border-bottom: 1px solid #e9ecf0;
    vertical-align: middle;
    line-height: 1.5;
}
.student-table tbody tr:hover {
    background-color: #f6f8fa;
}
.student-table tbody tr:last-child td {
    border-bottom: none;
}
.student-table .text-center {
    text-align: center;
}
.student-table .text-right {
    text-align: right;
}
.student-table .nowrap {
    white-space: nowrap;
}

/* Badge untuk statistik */
.badge-stat {
    display: inline-block;
    padding: 2px 12px;
    border-radius: 12px;
    font-size: 0.72rem;
    font-weight: 600;
    line-height: 1.6;
    letter-spacing: 0.2px;
}
.badge-stat.bg-active { background: #d4edda; color: #155724; }
.badge-stat.bg-completed { background: #cfe2ff; color: #004085; }
.badge-stat.bg-pending { background: #fff3cd; color: #856404; }
.badge-stat.bg-total { background: #e9ecef; color: #495057; }
.badge-stat.bg-complete { background: #d4edda; color: #155724; }
.badge-stat.bg-incomplete { background: #f8d7da; color: #721c24; }
.badge-stat.bg-warning { background: #fff3cd; color: #856404; }

/* Statistik ringkasan di atas */
.summary-stats {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 24px;
    margin-bottom: 20px;
    padding: 14px 20px;
    background: #f8fafc;
    border-radius: 0px;
    border: 1px solid #e2e8f0;
}
.summary-item {
    font-size: 0.9rem;
}
.summary-item .number {
    font-weight: 700;
    font-size: 1.15rem;
}
.summary-item .label {
    color: #6b7a8a;
    margin-left: 4px;
    font-weight: 400;
}

/* Toolbar filter */
.filter-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 16px;
    margin-bottom: 20px;
    padding: 12px 16px;
    background: #fff;
    border: 1px solid #d0d7de;
    align-items: center;
}
.filter-toolbar input,
.filter-toolbar select {
    padding: 6px 12px;
    border: 1px solid var(--gray-300);
    font-size: 0.85rem;
}
.filter-toolbar .btn {
    padding: 6px 16px;
    min-height: 34px;
}

@media (max-width: 768px) {
    .student-table {
        font-size: 0.78rem;
        min-width: 800px;
    }
    .student-table thead th,
    .student-table tbody td {
        padding: 6px 8px;
    }
    .filter-toolbar {
        flex-direction: column;
        align-items: stretch;
    }
}
@media (max-width: 576px) {
    .summary-stats {
        gap: 4px 14px;
        padding: 10px 14px;
        font-size: 0.8rem;
    }
    .summary-item .number {
        font-size: 1rem;
    }
}
</style>

<h2 style="font-weight:600; font-size:1.4rem; margin-bottom:4px;">📊 Senarai Pelajar & Statistik Permohonan</h2>

<!-- ========================================== -->
<!--  FILTER / CARIAN                          -->
<!-- ========================================== -->
<div class="filter-toolbar">
    <form method="get" action="" style="display:flex; flex-wrap:wrap; gap:8px 12px; align-items:center; width:100%;">
        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari Nama / Matrik / Fakulti" style="flex:1; min-width:200px;">
        
        <select name="profile_filter">
            <option value="all" <?= $profile_filter === 'all' ? 'selected' : '' ?>>Semua Profil</option>
            <option value="complete" <?= $profile_filter === 'complete' ? 'selected' : '' ?>>✅ Lengkap</option>
            <option value="no_bank" <?= $profile_filter === 'no_bank' ? 'selected' : '' ?>>📄 Bank Statement Tiada</option>
            <option value="incomplete" <?= $profile_filter === 'incomplete' ? 'selected' : '' ?>>⚠️ Tidak Lengkap</option>
        </select>
        
        <select name="sort">
            <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Susun Mengikut Nama</option>
            <option value="matric" <?= $sort === 'matric' ? 'selected' : '' ?>>Susun Mengikut Matrik</option>
            <option value="total_applied" <?= $sort === 'total_applied' ? 'selected' : '' ?>>Susun Mengikut Jumlah Mohon</option>
        </select>
        
        <select name="sort_dir">
            <option value="asc" <?= $sort_dir === 'ASC' ? 'selected' : '' ?>>Menaik (A-Z)</option>
            <option value="desc" <?= $sort_dir === 'DESC' ? 'selected' : '' ?>>Menurun (Z-A)</option>
        </select>
        
        <button type="submit" class="btn btn-primary">🔍 Cari</button>
        <a href="<?= BASE_URL ?>admin/student_list.php" class="btn btn-secondary">Reset</a>
        
        <!-- Export CSV -->
        <a href="<?= BASE_URL ?>admin/student_list.php?export=1&<?= htmlspecialchars($filterQuery) ?>" class="btn btn-info" style="margin-left:auto;">📥 Export CSV</a>
    </form>
</div>

<!-- ========================================== -->
<!--  STATISTIK RINGKAS                         -->
<!-- ========================================== -->
<div class="summary-stats">
    <div class="summary-item">
        <span class="number"><?= number_format($totalStudentsFiltered) ?></span>
        <span class="label">Pelajar (Tapis Semasa)</span>
    </div>
    <div class="summary-item">
        <span class="number" style="color:#155724;"><?= number_format($totalComplete) ?></span>
        <span class="label">✅ Lengkap</span>
    </div>
    <div class="summary-item">
        <span class="number" style="color:#856404;"><?= number_format($totalNoBankStatement) ?></span>
        <span class="label">📄 Bank Statement Tiada</span>
    </div>
    <div class="summary-item">
        <span class="number" style="color:#721c24;"><?= number_format($totalIncomplete) ?></span>
        <span class="label">⚠️ Tidak Lengkap</span>
    </div>
    <div class="summary-item">
        <span class="number" style="color:#495057;"><?= number_format($totalApplied) ?></span>
        <span class="label">Jumlah Mohon</span>
    </div>
    <div class="summary-item">
        <span class="number" style="color:#155724;"><?= number_format($totalActive) ?></span>
        <span class="label">🟢 Aktif</span>
    </div>
    <div class="summary-item">
        <span class="number" style="color:#004085;"><?= number_format($totalCompleted) ?></span>
        <span class="label">🔵 Tamat</span>
    </div>
    <div class="summary-item">
        <span class="number" style="color:#856404;"><?= number_format($totalPending) ?></span>
        <span class="label">⏳ Menunggu</span>
    </div>
</div>

<!-- ========================================== -->
<!--  JADUAL SENARAI PELAJAR                    -->
<!-- ========================================== -->
<div class="student-stat-container">
    <table class="student-table">
        <thead>
            <tr>
                <th style="width:50px; text-align:center;">Bil.</th>
                <th style="min-width:180px;">Nama Pelajar</th>
                <th style="min-width:120px;">No. Matrik</th>
                <th style="min-width:150px;">Fakulti</th>
                <th style="width:100px; text-align:center;">📅 Daftar</th>
                <th style="width:150px; text-align:center;">Status Profil</th>
                <th style="width:100px; text-align:center;">Jumlah Mohon</th>
                <th style="width:100px; text-align:center;">🟢 Aktif</th>
                <th style="width:100px; text-align:center;">🔵 Tamat</th>
                <th style="width:120px; text-align:center;">⏳ Menunggu</th>
            </tr>
        </thead>
        <tbody>
        <?php if (count($students) > 0): ?>
            <?php 
            $i = $offset + 1;
            foreach ($students as $s): 
            ?>
            <tr>
                <td class="text-center"><?= $i++ ?></td>
                <td>
                    <a href="<?= BASE_URL ?>admin/student_applications.php?user_id=<?= (int)$s['id'] ?>" style="color:var(--primary); text-decoration:none; font-weight:600;">
                        <?= htmlspecialchars(strtoupper($s['name'])) ?>
                    </a>
                    <?php if (isAdmin() || isHQ()): ?>
                        <br><small style="font-size:0.65rem; color:var(--gray-500);">
                            <a href="<?= BASE_URL ?>edit_student_profile.php?id=<?= $s['id'] ?>" style="color:var(--info);">✏️ Edit</a>
                        </small>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($s['matric']) ?></td>
                <td><?= htmlspecialchars(strtoupper($s['faculty'] ?? '-')) ?></td>
                <td class="text-center" style="font-size:0.8rem;"><?= !empty($s['created_at']) ? date('d/m/Y', strtotime($s['created_at'])) : '-' ?></td>
                <td class="text-center">
                    <span class="badge-stat <?= $s['profile_badge'] ?>"><?= $s['profile_label'] ?></span>
                </td>
                <td class="text-center">
                    <span class="badge-stat bg-total"><?= number_format($s['total_applied']) ?></span>
                </td>
                <td class="text-center">
                    <?php if ((int)$s['total_active'] > 0): ?>
                        <span class="badge-stat bg-active"><?= number_format($s['total_active']) ?></span>
                    <?php else: ?>
                        <span style="color:var(--gray-400);">-</span>
                    <?php endif; ?>
                </td>
                <td class="text-center">
                    <?php if ((int)$s['total_completed'] > 0): ?>
                        <span class="badge-stat bg-completed"><?= number_format($s['total_completed']) ?></span>
                    <?php else: ?>
                        <span style="color:var(--gray-400);">-</span>
                    <?php endif; ?>
                </td>
                <td class="text-center">
                    <?php if ((int)$s['total_pending'] > 0): ?>
                        <span class="badge-stat bg-pending"><?= number_format($s['total_pending']) ?></span>
                    <?php else: ?>
                        <span style="color:var(--gray-400);">-</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="10" style="text-align:center; padding:40px; color:#6b7a8a;">
                    Tiada pelajar yang sepadan dengan carian anda.
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- ========================================== -->
<!--  PAGINATION                               -->
<!-- ========================================== -->
<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:20px;">
    <?php if ($page > 1): ?>
        <a href="?page=<?= $page-1 ?>&<?= $filterQuery ?>">&laquo; Sebelum</a>
    <?php endif; ?>
    <div class="Halaman">Halaman <?= $page ?> daripada <?= $totalPages ?></div>
    <?php if ($page < $totalPages): ?>
        <a href="?page=<?= $page+1 ?>&<?= $filterQuery ?>">Seterusnya &raquo;</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- ========================================== -->
<!--  LEGENDA / PETUNJUK                        -->
<!-- ========================================== -->
<div style="margin-top:20px; padding:12px 18px; background:#f8fafc; border:1px solid #e2e8f0; display:flex; flex-wrap:wrap; gap:6px 20px; font-size:0.8rem;">
    <span style="font-weight:600; color:#1a3a5c;">Petunjuk Status:</span>
    <span><span class="badge-stat bg-active">🟢 Aktif</span> = Projek sedang berjalan (end_date >= hari ini, status appointed/accepted)</span>
    <span><span class="badge-stat bg-completed">🔵 Tamat</span> = Projek telah tamat (end_date < hari ini, status appointed/accepted)</span>
    <span><span class="badge-stat bg-pending">⏳ Menunggu</span> = Belum dilantik (pending/saved/selected/offer_accepted/submitted)</span>
    <span><span class="badge-stat bg-complete">✅ Lengkap</span> = Semua maklumat peribadi lengkap + ada bank statement</span>
    <span><span class="badge-stat bg-warning">📄 Bank Statement Tiada</span> = Maklumat peribadi lengkap tapi tiada bank statement</span>
    <span><span class="badge-stat bg-incomplete">⚠️ Tidak Lengkap</span> = Ada maklumat peribadi yang kosong</span>
</div>

<!-- ========================================== -->
<!--  BUTANG KEMBALI                           -->
<!-- ========================================== -->
<div style="margin-top:20px; text-align:center; padding-bottom:10px;">
    <a href="<?= BASE_URL ?>dashboard.php" class="btn btn-secondary" style="padding:8px 28px;">Kembali ke Dashboard</a>
</div>

<?php include '../includes/footer.php'; ?>