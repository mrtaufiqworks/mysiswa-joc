<?php
require_once '../includes/config.php';
if (!isAdmin()) redirect('../login.php');

// ============================================
//  TENTUKAN JADUAL & MEDAN
// ============================================
$allowedTables = ['users', 'requests', 'applications', 'attendance_logs', 'activity_logs', 'announcements'];
$table = isset($_GET['table']) && in_array($_GET['table'], $allowedTables) ? $_GET['table'] : 'users';

// Peta kolom tarikh untuk setiap jadual
$dateColumnMap = [
    'users' => 'created_at',
    'requests' => 'created_at',
    'applications' => 'applied_at',
    'attendance_logs' => 'date',
    'activity_logs' => 'created_at',
    'announcements' => 'created_at'
];
$dateColumn = $dateColumnMap[$table] ?? 'created_at';

// Definisi medan untuk setiap jadual
$tableFields = [
    'users' => [
        'columns' => ['id', 'username', 'name', 'role', 'email', 'phone', 'faculty', 'matric', 'semester', 'year_of_study', 'pngk', 'category', 'bank_name', 'created_at'],
        'editable' => ['username', 'name', 'role', 'email', 'phone', 'faculty', 'matric', 'semester', 'year_of_study', 'pngk', 'category', 'bank_name'],
        'required' => ['username', 'name', 'role'],
        'searchable' => ['username', 'name', 'email', 'faculty', 'matric']
    ],
    'requests' => [
        'columns' => ['id', 'project_name', 'applicant_name', 'applicant_phone', 'faculty', 'number_needed', 'start_date', 'end_date', 'status', 'is_closed', 'poster_file', 'created_at'],
        'editable' => ['project_name', 'applicant_name', 'faculty', 'number_needed', 'start_date', 'end_date', 'status', 'is_closed'],
        'required' => ['project_name', 'applicant_name', 'faculty', 'number_needed', 'start_date', 'end_date'],
        'searchable' => ['project_name', 'applicant_name', 'faculty']
    ],
    'applications' => [
        'columns' => ['id', 'name', 'matric', 'status', 'pngk', 'faculty', 'category', 'applied_at', 'request_id'],
        'editable' => ['name', 'matric', 'status', 'pngk', 'faculty', 'category'],
        'required' => ['name', 'matric', 'status'],
        'searchable' => ['name', 'matric', 'faculty']
    ],
    'attendance_logs' => [
        'columns' => ['id', 'user_id', 'application_id', 'date', 'clock_in_time', 'clock_out_time', 'hours_worked', 'approved', 'created_at'],
        'editable' => ['clock_in_time', 'clock_out_time', 'hours_worked', 'approved'],
        'required' => ['clock_in_time'],
        'searchable' => ['user_id', 'application_id']
    ],
    'activity_logs' => [
        'columns' => ['id', 'user_id', 'action', 'description', 'ip_address', 'created_at'],
        'editable' => [],
        'required' => [],
        'searchable' => ['action', 'description', 'ip_address']
    ],
    'announcements' => [
        'columns' => ['id', 'title', 'message', 'image_file', 'is_active', 'created_at'],
        'editable' => ['title', 'message', 'image_file', 'is_active'],
        'required' => ['title'],
        'searchable' => ['title', 'message']
    ]
];

// ============================================
//  PROSES CARIAN & PAGINATION
// ============================================
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$search_field = isset($_GET['search_field']) && in_array($_GET['search_field'], $tableFields[$table]['searchable']) ? $_GET['search_field'] : '';
$date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';

$perPage = 30;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;

// Bina WHERE clause
$where = [];
$params = [];

if (!empty($search)) {
    if (!empty($search_field)) {
        $where[] = "$search_field LIKE :search";
        $params[':search'] = '%' . $search . '%';
    } else {
        $searchConditions = [];
        foreach ($tableFields[$table]['searchable'] as $field) {
            $searchConditions[] = "$field LIKE :search";
        }
        $where[] = "(" . implode(' OR ', $searchConditions) . ")";
        $params[':search'] = '%' . $search . '%';
    }
}

if (!empty($date_from) && !empty($date_to)) {
    $where[] = "$dateColumn BETWEEN :date_from AND :date_to";
    $params[':date_from'] = $date_from . ' 00:00:00';
    $params[':date_to'] = $date_to . ' 23:59:59';
} elseif (!empty($date_from)) {
    $where[] = "$dateColumn >= :date_from";
    $params[':date_from'] = $date_from . ' 00:00:00';
} elseif (!empty($date_to)) {
    $where[] = "$dateColumn <= :date_to";
    $params[':date_to'] = $date_to . ' 23:59:59';
}

$whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

// ============================================
//  PROSES EXPORT CSV (PILIHAN LAJUR)
// ============================================
if (isset($_POST['export_action']) && $_POST['export_action'] === 'export_csv') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        $_SESSION['error_message'] = "❌ Token CSRF tidak sah.";
        redirect("admin/data_manager.php?table=$table");
        exit;
    }

    $selectedColumns = isset($_POST['selected_columns']) && is_array($_POST['selected_columns'])
        ? $_POST['selected_columns'] : [];
    // Pastikan hanya lajur sah untuk jadual ini
    $selectedColumns = array_values(array_intersect($selectedColumns, $tableFields[$table]['columns']));

    if (empty($selectedColumns)) {
        $_SESSION['error_message'] = "❌ Sila pilih sekurang-kurangnya satu lajur untuk dieksport.";
        redirect("admin/data_manager.php?table=$table" . (!empty($search) ? "&search=" . urlencode($search) : ""));
        exit;
    }

    try {
        $sql = "SELECT " . implode(', ', $selectedColumns) . " FROM $table $whereClause ORDER BY id DESC";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $exportRecords = $stmt->fetchAll();

        logActivity(
            'DATA_MANAGER_EXPORT',
            "Admin " . $_SESSION['name'] . " mengeksport " . count($exportRecords) .
            " rekod dari jadual $table (" . count($selectedColumns) . " lajur)"
        );

        $filename = $table . '_export_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8 untuk Excel

        // Baris header (label cantik)
        $headerRow = array_map(function ($col) {
            return ucfirst(str_replace('_', ' ', $col));
        }, $selectedColumns);
        fputcsv($output, $headerRow);

        // Baris data
        foreach ($exportRecords as $row) {
            $rowData = [];
            foreach ($selectedColumns as $col) {
                $val = $row[$col] ?? '';
                if (in_array($col, ['email', 'phone', 'ic', 'bank_account', 'applicant_phone',]) && !empty($val)) {
                    $val = decryptData($val) ?: $val;
                }
                if (is_bool($val)) $val = $val ? '1' : '0';
                $rowData[] = $val;
            }
            fputcsv($output, $rowData);
        }
        fclose($output);
        exit;

    } catch (PDOException $e) {
        $_SESSION['error_message'] = "❌ Ralat eksport: " . $e->getMessage();
        redirect("admin/data_manager.php?table=$table");
        exit;
    }
}

// Kira jumlah rekod
$countSql = "SELECT COUNT(*) FROM $table $whereClause";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRecords = $countStmt->fetchColumn();

$pagination = paginate($totalRecords, $perPage, $page);
$offset = $pagination['offset'];

// Dapatkan data
try {
    $sql = "SELECT * FROM $table $whereClause ORDER BY id DESC LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $records = $stmt->fetchAll();
} catch (PDOException $e) {
    $records = [];
    $_SESSION['error_message'] = "❌ Ralat pangkalan data: " . $e->getMessage();
}

// ============================================
//  PROSES TAMBAH / EDIT / PADAM
// ============================================
$message = '';
$error = '';
$editData = null;
$editMode = false;

// Padam rekod
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    if (isset($_GET['csrf_token']) && verifyCSRF($_GET['csrf_token'])) {
        try {
            $check = $pdo->prepare("SELECT id FROM $table WHERE id = ?");
            $check->execute([$id]);
            if ($check->fetch()) {
                $stmt = $pdo->prepare("DELETE FROM $table WHERE id = ?");
                $stmt->execute([$id]);
                logActivity('DATA_MANAGER_DELETE', "Admin " . $_SESSION['name'] . " memadam rekod ID $id dari jadual $table");
                $_SESSION['success_message'] = "✅ Rekod #$id berjaya dipadam.";
            } else {
                $_SESSION['error_message'] = "❌ Rekod tidak dijumpai.";
            }
        } catch (PDOException $e) {
            $_SESSION['error_message'] = "❌ Gagal memadam: " . $e->getMessage();
        }
    } else {
        $_SESSION['error_message'] = "❌ Token CSRF tidak sah.";
    }
    redirect("admin/data_manager.php?table=$table" . (!empty($search) ? "&search=" . urlencode($search) : "") . (!empty($search_field) ? "&search_field=" . urlencode($search_field) : "") . (!empty($date_from) ? "&date_from=$date_from" : "") . (!empty($date_to) ? "&date_to=$date_to" : ""));
    exit;
}

// Dapatkan data untuk edit
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    try {
        $stmt = $pdo->prepare("SELECT * FROM $table WHERE id = ?");
        $stmt->execute([$id]);
        $editData = $stmt->fetch();
        if ($editData) {
            $editMode = true;
        } else {
            $_SESSION['error_message'] = "❌ Rekod tidak dijumpai.";
            redirect("admin/data_manager.php?table=$table");
            exit;
        }
    } catch (PDOException $e) {
        $_SESSION['error_message'] = "❌ Ralat: " . $e->getMessage();
        redirect("admin/data_manager.php?table=$table");
        exit;
    }
}

// Proses tambah/edit (POST)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['export_action'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }

    if (isset($_SESSION['dm_submitted']) && $_SESSION['dm_submitted'] === true) {
        $error = "⏳ Permintaan sedang diproses. Sila tunggu.";
    } else {
        $_SESSION['dm_submitted'] = true;
        $action = $_POST['action'] ?? '';
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

        if ($action == 'add' || $action == 'edit') {
            $editableFields = $tableFields[$table]['editable'];
            $requiredFields = $tableFields[$table]['required'];
            $data = [];
            $errors = [];

            foreach ($editableFields as $field) {
                $value = isset($_POST[$field]) ? trim($_POST[$field]) : '';
                $data[$field] = $value;
            }

            // Validation
            foreach ($requiredFields as $field) {
                if (empty($data[$field])) {
                    $errors[] = "Medan '$field' wajib diisi.";
                }
            }

            // Validation khas
            if ($table == 'users') {
                if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                    $errors[] = "Format emel tidak sah.";
                }
                if (!empty($data['pngk']) && ($data['pngk'] < 0 || $data['pngk'] > 4)) {
                    $errors[] = "PNGK mestilah antara 0 dan 4.00.";
                }
                if (!empty($data['semester']) && !in_array($data['semester'], [1,2,3])) {
                    $errors[] = "Semester mestilah 1, 2, atau 3.";
                }
                if (!empty($data['year_of_study']) && !in_array($data['year_of_study'], [1,2,3,4,5])) {
                    $errors[] = "Tahun pengajian mestilah 1-5.";
                }
                foreach (['email', 'phone', 'ic', 'bank_account'] as $encField) {
                    if (isset($data[$encField]) && !empty($data[$encField])) {
                        $data[$encField] = encryptData($data[$encField]);
                    }
                }
            }

            if ($table == 'requests') {
                if (!empty($data['number_needed']) && $data['number_needed'] < 1) {
                    $errors[] = "Bilangan pelatih mestilah sekurang-kurangnya 1.";
                }
                if (!empty($data['start_date']) && !empty($data['end_date']) && strtotime($data['start_date']) >= strtotime($data['end_date'])) {
                    $errors[] = "Tarikh akhir mestilah selepas tarikh mula.";
                }
            }

            if (empty($errors)) {
                try {
                    if ($action == 'add') {
                        $columns = array_keys($data);
                        $placeholders = ':' . implode(', :', $columns);
                        $sql = "INSERT INTO $table (" . implode(', ', $columns) . ") VALUES (" . $placeholders . ")";
                        $stmt = $pdo->prepare($sql);
                        foreach ($data as $col => $val) {
                            $stmt->bindValue(':' . $col, $val);
                        }
                        $stmt->execute();
                        $newId = $pdo->lastInsertId();
                        logActivity('DATA_MANAGER_ADD', "Admin " . $_SESSION['name'] . " menambah rekod baharu ke jadual $table (ID: $newId)");
                        $_SESSION['success_message'] = "✅ Rekod baharu berjaya ditambah (ID: $newId).";
                    } elseif ($action == 'edit' && $id > 0) {
                        $setClause = [];
                        foreach ($data as $col => $val) {
                            $setClause[] = "$col = :$col";
                        }
                        $sql = "UPDATE $table SET " . implode(', ', $setClause) . " WHERE id = :id";
                        $stmt = $pdo->prepare($sql);
                        foreach ($data as $col => $val) {
                            $stmt->bindValue(':' . $col, $val);
                        }
                        $stmt->bindValue(':id', $id);
                        $stmt->execute();
                        logActivity('DATA_MANAGER_EDIT', "Admin " . $_SESSION['name'] . " mengemaskini rekod ID $id dalam jadual $table");
                        $_SESSION['success_message'] = "✅ Rekod #$id berjaya dikemaskini.";
                    }
                    unset($_SESSION['dm_submitted']);
                    redirect("admin/data_manager.php?table=$table" . (!empty($search) ? "&search=" . urlencode($search) : "") . (!empty($search_field) ? "&search_field=" . urlencode($search_field) : "") . (!empty($date_from) ? "&date_from=$date_from" : "") . (!empty($date_to) ? "&date_to=$date_to" : ""));
                    exit;
                } catch (PDOException $e) {
                    $error = "❌ Ralat pangkalan data: " . $e->getMessage();
                    unset($_SESSION['dm_submitted']);
                }
            } else {
                $error = implode('<br>', $errors);
                unset($_SESSION['dm_submitted']);
            }
        } else {
            $error = "Tindakan tidak sah.";
            unset($_SESSION['dm_submitted']);
        }
    }
}

// Ambil mesej session
if (isset($_SESSION['success_message'])) {
    $message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $error = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

include '../includes/header.php';
?>

<style>
.dm-container { max-width: 100%; overflow-x: hidden; }
.dm-toolbar { display: flex; flex-wrap: wrap; gap: 10px 16px; margin-bottom: 20px; align-items: center; background: #fff; padding: 12px 16px; border: 1px solid var(--gray-200); }
.dm-toolbar select, .dm-toolbar input, .dm-toolbar button { padding: 6px 12px; border: 1px solid var(--gray-300); font-size: 0.85rem; }
.dm-toolbar select { min-width: 140px; }
.dm-toolbar .btn { padding: 6px 16px; min-height: 34px; }
.dm-table { width: 100%; border-collapse: collapse; font-size: 0.85rem; background: #fff; border: 1px solid var(--gray-200); }
.dm-table th { background: var(--primary); color: #fff; padding: 8px 10px; text-align: left; font-size: 0.7rem; text-transform: uppercase; white-space: nowrap; }
.dm-table td { padding: 6px 10px; border-bottom: 1px solid var(--gray-100); vertical-align: middle; word-wrap: break-word; max-width: 200px; }
.dm-table tr:hover td { background: var(--gray-50); }
.dm-table .actions { display: flex; gap: 4px; flex-wrap: wrap; }
.dm-table .actions .btn-sm { padding: 2px 8px; font-size: 0.65rem; min-height: 24px; }
.dm-modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; }
.dm-modal-content { background: #fff; max-width: 700px; width: 95%; max-height: 90vh; overflow-y: auto; padding: 24px 28px; box-shadow: 0 4px 20px rgba(0,0,0,0.15); }
.dm-modal-content h3 { margin-top: 0; border-bottom: 2px solid var(--primary); padding-bottom: 10px; }
.dm-modal-content label { display: block; font-weight: 500; margin: 10px 0 4px; font-size: 0.85rem; }
.dm-modal-content input, .dm-modal-content select, .dm-modal-content textarea { width: 100%; padding: 6px 10px; border: 1px solid var(--gray-300); font-size: 0.85rem; }
.dm-modal-content .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
@media (max-width: 600px) { .dm-modal-content .form-row { grid-template-columns: 1fr; } }
.dm-modal-content .btn { padding: 6px 20px; min-height: 34px; margin-top: 12px; }
.dm-modal-content .btn-group { display: flex; gap: 10px; justify-content: flex-end; margin-top: 16px; }
.dm-search-advanced { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: center; }
.dm-search-advanced label { font-size: 0.8rem; font-weight: 500; color: var(--gray-700); }
.dm-export-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 16px; max-height: 320px; overflow-y: auto; padding: 12px; background: var(--gray-50); border: 1px solid var(--gray-200); }
.dm-export-grid label { display: flex; align-items: center; gap: 8px; font-size: 0.85rem; cursor: pointer; padding: 2px 0; margin: 0; font-weight: normal; }
.dm-export-grid input[type="checkbox"] { width: auto; }
@media (max-width: 768px) {
    .dm-toolbar { flex-direction: column; align-items: stretch; }
    .dm-toolbar .dm-search-advanced { flex-direction: column; align-items: stretch; }
    .dm-table { font-size: 0.75rem; }
    .dm-table th, .dm-table td { padding: 4px 6px; }
    .dm-export-grid { grid-template-columns: 1fr; }
}
</style>

<div class="dm-container">

<h2>📂 Pengurusan Data Pangkalan Data</h2>

<?php if ($message): ?><div class="success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="error"><?= $error ?></div><?php endif; ?>

<!-- Toolbar -->
<div class="dm-toolbar">
    <form method="get" action="" style="display:flex; flex-wrap:wrap; gap:8px 12px; align-items:center; width:100%;">
        <input type="hidden" name="table" value="<?= $table ?>">
        
        <select name="table" onchange="this.form.submit()">
            <?php foreach ($allowedTables as $t): ?>
                <option value="<?= $t ?>" <?= $t == $table ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $t)) ?></option>
            <?php endforeach; ?>
        </select>

        <div class="dm-search-advanced">
            <select name="search_field">
                <option value="">Semua Medan</option>
                <?php foreach ($tableFields[$table]['searchable'] as $field): ?>
                    <option value="<?= $field ?>" <?= $search_field == $field ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $field)) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Carian..." style="min-width:160px;">
            <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" placeholder="Tarikh Dari">
            <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>" placeholder="Tarikh Hingga">
            <button type="submit" class="btn btn-primary btn-sm">🔍 Cari</button>
            <a href="?table=<?= $table ?>" class="btn btn-secondary btn-sm">Reset</a>
        </div>
    </form>
    <div style="margin-left:auto; display:flex; gap:8px;">
        <button type="button" class="btn btn-success btn-sm" onclick="openAddModal()">➕ Tambah Rekod</button>
        <button type="button" class="btn btn-primary btn-sm" onclick="openExportModal()">📥 Export</button>
    </div>
</div>

<!-- Paparan Data -->
<div class="table-responsive">
    <table class="dm-table">
        <thead>
            <tr>
                <?php foreach ($tableFields[$table]['columns'] as $col): ?>
                    <th><?= ucfirst(str_replace('_', ' ', $col)) ?></th>
                <?php endforeach; ?>
                <th>Tindakan</th>
            </tr>
        </thead>
        <tbody>
        <?php if (count($records) > 0): ?>
            <?php foreach ($records as $row): ?>
            <tr>
                <?php foreach ($tableFields[$table]['columns'] as $col): ?>
                    <td>
                        <?php 
                        $val = $row[$col] ?? '';
                        if ($col == 'password') { echo '••••••••'; }
                        elseif ($col == 'email' || $col == 'phone' || $col == 'ic' || $col == 'bank_account' || $col == 'applicant_phone') { 
                            echo htmlspecialchars(decryptData($val) ?: '-'); 
                        }
                        elseif (is_null($val) || $val === '') { echo '-'; }
                        elseif ($col == 'is_closed' || $col == 'is_active' || $col == 'approved') { echo $val ? '✅' : '❌'; }
                        elseif ($col == 'status') { echo '<span class="badge badge-'.htmlspecialchars($val).'">'.htmlspecialchars($val).'</span>'; }
                        else { echo htmlspecialchars(substr($val, 0, 100)) . (strlen($val) > 100 ? '...' : ''); }
                        ?>
                    </td>
                <?php endforeach; ?>
                <td class="actions">
                    <?php if (!empty($tableFields[$table]['editable'])): ?>
                        <a href="?table=<?= $table ?>&edit=<?= $row['id'] ?><?= !empty($search) ? '&search='.urlencode($search) : '' ?><?= !empty($search_field) ? '&search_field='.urlencode($search_field) : '' ?><?= !empty($date_from) ? '&date_from='.$date_from : '' ?><?= !empty($date_to) ? '&date_to='.$date_to : '' ?>" class="btn btn-sm btn-primary">✏️</a>
                    <?php endif; ?>
                    <?php if ($table != 'activity_logs'): ?>
                        <a href="?table=<?= $table ?>&delete=<?= $row['id'] ?>&csrf_token=<?= generateCSRF() ?>" class="btn btn-sm btn-danger" onclick="return confirm('Padam rekod #<?= $row['id'] ?>? Tindakan ini tidak boleh dibatalkan.')">🗑️</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="<?= count($tableFields[$table]['columns']) + 1 ?>" style="text-align:center;padding:30px;color:var(--gray-500);">Tiada rekod dijumpai.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Pagination -->
<?php if ($pagination['totalPages'] > 1): ?>
<div style="margin-top:16px; display:flex; justify-content:center; gap:6px; flex-wrap:wrap;">
    <?php if ($pagination['currentPage'] > 1): ?>
        <a href="?table=<?= $table ?>&page=<?= $pagination['currentPage']-1 ?><?= !empty($search) ? '&search='.urlencode($search) : '' ?><?= !empty($search_field) ? '&search_field='.urlencode($search_field) : '' ?><?= !empty($date_from) ? '&date_from='.$date_from : '' ?><?= !empty($date_to) ? '&date_to='.$date_to : '' ?>" class="btn btn-secondary btn-sm">Sebelum</a>
    <?php endif; ?>
    <span style="padding:6px 14px;background:var(--primary);color:#fff;"><?= $pagination['currentPage'] ?> / <?= $pagination['totalPages'] ?></span>
    <?php if ($pagination['currentPage'] < $pagination['totalPages']): ?>
        <a href="?table=<?= $table ?>&page=<?= $pagination['currentPage']+1 ?><?= !empty($search) ? '&search='.urlencode($search) : '' ?><?= !empty($search_field) ? '&search_field='.urlencode($search_field) : '' ?><?= !empty($date_from) ? '&date_from='.$date_from : '' ?><?= !empty($date_to) ? '&date_to='.$date_to : '' ?>" class="btn btn-secondary btn-sm">Seterusnya</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<div style="margin-top:8px; font-size:0.85rem; color:var(--gray-600); text-align:center;">
    Menunjukkan <?= count($records) ?> daripada <?= number_format($totalRecords) ?> rekod
</div>

</div>

<!-- ========================================== -->
<!--  MODAL TAMBAH / EDIT                       -->
<!-- ========================================== -->
<div id="dmModal" class="dm-modal" style="display:<?= $editMode ? 'flex' : 'none' ?>;">
    <div class="dm-modal-content">
        <h3><?= $editMode ? '✏️ Ubah Rekod' : '➕ Tambah Rekod' ?></h3>
        <form method="post" action="?table=<?= $table ?><?= !empty($search) ? '&search='.urlencode($search) : '' ?><?= !empty($search_field) ? '&search_field='.urlencode($search_field) : '' ?><?= !empty($date_from) ? '&date_from='.$date_from : '' ?><?= !empty($date_to) ? '&date_to='.$date_to : '' ?>">
            <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
            <input type="hidden" name="action" value="<?= $editMode ? 'edit' : 'add' ?>">
            <?php if ($editMode && $editData): ?>
                <input type="hidden" name="id" value="<?= $editData['id'] ?>">
            <?php endif; ?>

            <?php if (!empty($tableFields[$table]['editable'])): ?>
                <?php foreach ($tableFields[$table]['editable'] as $field): 
                    $value = $editMode && $editData ? ($editData[$field] ?? '') : '';
                    $isRequired = in_array($field, $tableFields[$table]['required']);
                    $label = ucfirst(str_replace('_', ' ', $field));
                    $type = 'text';
                    if (strpos($field, 'date') !== false) $type = 'date';
                    elseif (strpos($field, 'time') !== false) $type = 'time';
                    elseif ($field == 'number_needed' || $field == 'pngk' || $field == 'semester' || $field == 'year_of_study') $type = 'number';
                    elseif ($field == 'email') $type = 'email';
                    
                    if (in_array($field, ['email', 'phone', 'ic', 'bank_account', 'applicant_phone']) && !empty($value)) {
                        $value = decryptData($value) ?: $value;
                    }
                ?>
                <div class="form-row">
                    <div style="<?= (in_array($field, ['message', 'notes'])) ? 'grid-column:1/-1;' : '' ?>">
                        <label><?= $label ?> <?= $isRequired ? '<span style="color:var(--danger);">*</span>' : '' ?></label>
                        <?php if (in_array($field, ['message', 'notes'])): ?>
                            <textarea name="<?= $field ?>" rows="3"><?= htmlspecialchars($value) ?></textarea>
                        <?php elseif ($field == 'role'): ?>
                            <select name="role">
                                <option value="staff" <?= $value == 'staff' ? 'selected' : '' ?>>Staff</option>
                                <option value="admin" <?= $value == 'admin' ? 'selected' : '' ?>>Admin</option>
                                <option value="hq" <?= $value == 'hq' ? 'selected' : '' ?>>HQ</option>
                                <option value="student" <?= $value == 'student' ? 'selected' : '' ?>>Student</option>
                            </select>
                        <?php elseif ($field == 'status'): ?>
                            <?php if ($table == 'requests'): ?>
                            <select name="status">
                                <option value="pending" <?= $value == 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="approved" <?= $value == 'approved' ? 'selected' : '' ?>>Approved</option>
                                <option value="rejected" <?= $value == 'rejected' ? 'selected' : '' ?>>Rejected</option>
                            </select>
                            <?php elseif ($table == 'applications'): ?>
                            <select name="status">
                                <option value="pending" <?= $value == 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="selected" <?= $value == 'selected' ? 'selected' : '' ?>>Selected</option>
                                <option value="offer_accepted" <?= $value == 'offer_accepted' ? 'selected' : '' ?>>Offer Accepted</option>
                                <option value="submitted" <?= $value == 'submitted' ? 'selected' : '' ?>>Submitted</option>
                                <option value="appointed" <?= $value == 'appointed' ? 'selected' : '' ?>>Appointed</option>
                                <option value="accepted" <?= $value == 'accepted' ? 'selected' : '' ?>>Accepted</option>
                                <option value="rejected" <?= $value == 'rejected' ? 'selected' : '' ?>>Rejected</option>
                                <option value="saved" <?= $value == 'saved' ? 'selected' : '' ?>>Saved</option>
                                <option value="notinterested" <?= $value == 'notinterested' ? 'selected' : '' ?>>Not Interested</option>
                            </select>
                            <?php elseif (in_array($field, ['is_closed', 'is_active', 'approved'])): ?>
                            <select name="<?= $field ?>">
                                <option value="0" <?= $value == 0 ? 'selected' : '' ?>>Tidak</option>
                                <option value="1" <?= $value == 1 ? 'selected' : '' ?>>Ya</option>
                            </select>
                            <?php else: ?>
                            <input type="<?= $type ?>" name="<?= $field ?>" value="<?= htmlspecialchars($value) ?>" <?= $isRequired ? 'required' : '' ?>>
                            <?php endif; ?>
                        <?php else: ?>
                            <input type="<?= $type ?>" name="<?= $field ?>" value="<?= htmlspecialchars($value) ?>" <?= $isRequired ? 'required' : '' ?>>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="color:var(--gray-500);">Jadual ini hanya boleh dibaca (read-only).</p>
            <?php endif; ?>

            <div class="btn-group">
                <button type="button" class="btn btn-secondary" onclick="closeModal()">Batal</button>
                <button type="submit" class="btn btn-primary" id="dmSubmitBtn"><?= $editMode ? '💾 Kemaskini' : '➕ Tambah' ?></button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================== -->
<!--  MODAL EXPORT CSV                          -->
<!-- ========================================== -->
<div id="exportModal" class="dm-modal">
    <div class="dm-modal-content">
        <h3>📥 Export Data ke CSV</h3>
        <p style="color:var(--gray-600); font-size:0.85rem; margin-bottom:12px;">
            Pilih lajur yang ingin dieksport. Data akan mengikut <strong>tapisan carian &amp; tarikh semasa</strong>
            (<?= number_format($totalRecords) ?> rekod sepadan).
        </p>

        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
            <input type="hidden" name="export_action" value="export_csv">
            <input type="hidden" name="table" value="<?= htmlspecialchars($table) ?>">
            <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
            <input type="hidden" name="search_field" value="<?= htmlspecialchars($search_field) ?>">
            <input type="hidden" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
            <input type="hidden" name="date_to" value="<?= htmlspecialchars($date_to) ?>">

            <div style="display:flex; gap:8px; margin-bottom:10px;">
                <button type="button" class="btn btn-secondary btn-sm" onclick="selectAllColumns(true)">✔ Pilih Semua</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="selectAllColumns(false)">✘ Nyahpilih</button>
            </div>

            <div class="dm-export-grid">
                <?php foreach ($tableFields[$table]['columns'] as $col): ?>
                    <label>
                        <input type="checkbox" name="selected_columns[]" value="<?= $col ?>"
                               class="export-col-checkbox" checked>
                        <?= ucfirst(str_replace('_', ' ', $col)) ?>
                    </label>
                <?php endforeach; ?>
            </div>

            <div class="btn-group">
                <button type="button" class="btn btn-secondary" onclick="closeExportModal()">Batal</button>
                <button type="submit" class="btn btn-primary">📥 Muat Turun CSV</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddModal() {
    document.querySelector('#dmModal form').reset();
    document.querySelector('#dmModal input[name="action"]').value = 'add';
    const idInput = document.querySelector('#dmModal input[name="id"]');
    if (idInput) idInput.remove();
    document.getElementById('dmSubmitBtn').textContent = '➕ Tambah';
    document.getElementById('dmModal').style.display = 'flex';
}

function closeModal() {
    document.getElementById('dmModal').style.display = 'none';
}

document.getElementById('dmModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});

document.querySelector('#dmModal form')?.addEventListener('submit', function(e) {
    const btn = document.getElementById('dmSubmitBtn');
    if (btn) {
        btn.disabled = true;
        btn.textContent = '⏳ Sedang diproses...';
        setTimeout(() => {
            btn.disabled = false;
            btn.textContent = '<?= $editMode ? '💾 Kemaskini' : '➕ Tambah' ?>';
        }, 10000);
    }
});

// Export modal
function openExportModal() {
    document.getElementById('exportModal').style.display = 'flex';
}
function closeExportModal() {
    document.getElementById('exportModal').style.display = 'none';
}
function selectAllColumns(checked) {
    document.querySelectorAll('.export-col-checkbox').forEach(cb => cb.checked = checked);
}
document.getElementById('exportModal')?.addEventListener('click', function(e) {
    if (e.target === this) closeExportModal();
});
</script>

<?php include '../includes/footer.php'; ?>