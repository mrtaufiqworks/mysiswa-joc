<?php
require_once 'includes/config.php';
if (!isLoggedIn()) redirect('login.php');

// ============================================
//  FUNGSI HELPER
// ============================================
function getWeeklyHoursByDate($pdo, $applicationId, $userId, $date) {
    $weekStart = date('Y-m-d', strtotime('monday this week', strtotime($date)));
    $weekEnd = date('Y-m-d', strtotime('sunday this week', strtotime($date)));
    
    $stmt = $pdo->prepare("SELECT SUM(hours_worked) as total FROM attendance_logs 
                           WHERE application_id = ? AND user_id = ? 
                           AND date >= ? AND date <= ? AND status = 'clocked_out'");
    $stmt->execute([$applicationId, $userId, $weekStart, $weekEnd]);
    $result = $stmt->fetch();
    return isset($result['total']) ? $result['total'] : 0;
}

// 🔥 FUNGSI BARU: Dapatkan max jam mingguan berdasarkan cuti semester
function getMaxWeeklyHours($pdo, $applicationId, $userId, $date) {
    $weekStart = date('Y-m-d', strtotime('monday this week', strtotime($date)));
    $weekEnd = date('Y-m-d', strtotime('sunday this week', strtotime($date)));
    
    // Semak sama ada ada mana-mana log dalam minggu ini yang is_holiday = 1
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance_logs 
                           WHERE application_id = ? AND user_id = ? 
                           AND date >= ? AND date <= ? AND is_holiday = 1");
    $stmt->execute([$applicationId, $userId, $weekStart, $weekEnd]);
    $count = $stmt->fetchColumn();
    
    // Jika ada log cuti semester dalam minggu ini, max 40 jam, else 20 jam
    return ($count > 0) ? 40 : 20;
}

// 🔥 FUNGSI BARU: Semak sama ada tarikh dalam minggu cuti semester
function isHolidayWeek($pdo, $applicationId, $userId, $date) {
    $weekStart = date('Y-m-d', strtotime('monday this week', strtotime($date)));
    $weekEnd = date('Y-m-d', strtotime('sunday this week', strtotime($date)));
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance_logs 
                           WHERE application_id = ? AND user_id = ? 
                           AND date >= ? AND date <= ? AND is_holiday = 1");
    $stmt->execute([$applicationId, $userId, $weekStart, $weekEnd]);
    return ($stmt->fetchColumn() > 0);
}

function getAllLogs($pdo, $applicationId, $userId) {
    $stmt = $pdo->prepare("SELECT * FROM attendance_logs 
                           WHERE application_id = ? AND user_id = ? 
                           ORDER BY date ASC, clock_in_time ASC");
    $stmt->execute([$applicationId, $userId]);
    return $stmt->fetchAll();
}

// ============================================
//  ADMIN/HQ VIEW – SEMUA PELAJAR DALAM PROJEK
// ============================================
$projectId = isset($_GET['project_id']) ? (int)$_GET['project_id'] : 0;
if ($projectId && (isAdmin() || isHQ())) {
    $stmtProj = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND status = 'approved'");
    $stmtProj->execute([$projectId]);
    $project = $stmtProj->fetch();
    if (!$project) {
        die("Projek tidak dijumpai atau tidak diluluskan.");
    }

    $stmtStudents = $pdo->prepare("
        SELECT a.*, u.name as student_name 
        FROM applications a 
        JOIN users u ON a.user_id = u.id 
        WHERE a.request_id = ? AND a.status IN ('accepted', 'appointed')
        ORDER BY u.name ASC
    ");
    $stmtStudents->execute([$projectId]);
    $students = $stmtStudents->fetchAll();

    include 'includes/header.php';
    ?>
    <h2 style="margin-bottom: 20px">Log Kehadiran Semua Pelajar – <?php echo htmlspecialchars($project['project_name']); ?></h2>
    
    <?php if (count($students) > 0): ?>
        <?php foreach ($students as $student): 
            $logs = getAllLogs($pdo, $student['id'], $student['user_id']);
            $totalHours = array_sum(array_column($logs, 'hours_worked'));
        ?>
            <div class="card" style="margin-bottom:20px;">
                <h4><?php echo htmlspecialchars($student['student_name']); ?> (<?php echo htmlspecialchars($student['matric']); ?>)</h4>
                <p><strong>Jumlah Jam:</strong> <?php echo number_format($totalHours, 2); ?></p>
                <?php if (count($logs) > 0): ?>
                    <div class="table-responsive">
                        <table class="table-clock">
                            <thead>
                                <tr>
                                    <th>Bil.</th>
                                    <th>Tarikh</th>
                                    <th>Jam Masuk</th>
                                    <th>Jam Keluar</th>
                                    <th>Jam</th>
                                    <th>Ringkasan Tugas</th>
                                    <th>Cuti Sem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $i = 0; foreach ($logs as $log): $i++; ?>
                                    <tr>
                                        <td><?php echo $i; ?></td>
                                        <td><?php echo date('d/m/Y', strtotime($log['date'])); ?></td>
                                        <td><?php echo date('h:i A', strtotime($log['clock_in_time'])); ?></td>
                                        <td><?php echo $log['clock_out_time'] ? date('h:i A', strtotime($log['clock_out_time'])) : '-'; ?></td>
                                        <td><?php echo number_format($log['hours_worked'], 2); ?></td>
                                        <td style="text-align:left; max-width:250px;">
                                            <?php 
                                            if (empty($log['task_summary'])) {
                                                echo '<span style="color:var(--danger); font-weight:bold;">⚠️ Wajib diisi</span>';
                                            } else {
                                                echo nl2br(htmlspecialchars($log['task_summary']));
                                            }
                                            ?>
                                        </td>
                                        <td><?php echo ($log['is_holiday'] ?? 0) ? '✅' : '-'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p>Tiada log kehadiran.</p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="info">Tiada pelajar yang diterima untuk projek ini.</div>
    <?php endif; ?>
    
    <div style="text-align:center; margin:20px 0;">
        <a href="<?php echo BASE_URL; ?>admin/work_hours_report.php" class="btn btn-secondary">Kembali ke Laporan</a>
    </div>
    <?php include 'includes/footer.php'; exit;
}

// ============================================
//  STAFF VIEW – INDIVIDU PELAJAR (dengan semakan pemilikan)
// ============================================
$applicationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($applicationId && isStaff()) {
    $stmtCheck = $pdo->prepare("
        SELECT a.*, r.project_name, r.end_date, r.start_date, r.attendance_closed, r.user_id as staff_user_id
        FROM applications a
        JOIN requests r ON a.request_id = r.id
        WHERE a.id = ? AND r.user_id = ?
    ");
    $stmtCheck->execute([$applicationId, $_SESSION['user_id']]);
    $app = $stmtCheck->fetch();
    if (!$app) {
        die("Anda tidak dibenarkan atau data tidak dijumpai.");
    }
    
    $logs = getAllLogs($pdo, $applicationId, $app['user_id']);
    $totalHours = array_sum(array_column($logs, 'hours_worked'));
    
    include 'includes/header.php';
    ?>
    <h2 style="margin-bottom: 20px">Log Kehadiran Pelajar</h2>
    <div class="card">
        <h3><?php echo htmlspecialchars($app['name']); ?> (<?php echo htmlspecialchars($app['matric']); ?>)</h3>
        <p><strong>Projek:</strong> <?php echo htmlspecialchars($app['project_name']); ?></p>
        <p><strong>Jumlah Jam:</strong> <?php echo number_format($totalHours, 2); ?></p>
        <?php if (count($logs) > 0): ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Bil.</th>
                            <th>Tarikh</th>
                            <th>Jam Masuk</th>
                            <th>Jam Keluar</th>
                            <th>Jam</th>
                            <th>Ringkasan Tugas</th>
                            <th>Cuti Sem</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $i = 0; foreach ($logs as $log): $i++; ?>
                            <tr>
                                <td><?php echo $i; ?></td>
                                <td><?php echo date('d/m/Y', strtotime($log['date'])); ?></td>
                                <td><?php echo date('h:i A', strtotime($log['clock_in_time'])); ?></td>
                                <td><?php echo $log['clock_out_time'] ? date('h:i A', strtotime($log['clock_out_time'])) : '-'; ?></td>
                                <td><?php echo number_format($log['hours_worked'], 2); ?></td>
                                <td style="text-align:left; max-width:250px;">
                                    <?php 
                                    if (empty($log['task_summary'])) {
                                        echo '<span style="color:var(--danger); font-weight:bold;">⚠️ Wajib diisi</span>';
                                    } else {
                                        echo nl2br(htmlspecialchars($log['task_summary']));
                                    }
                                    ?>
                                </td>
                                <td><?php echo ($log['is_holiday'] ?? 0) ? '✅' : '-'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p>Tiada log kehadiran untuk pelajar ini.</p>
        <?php endif; ?>
    </div>
    <div style="text-align:center; margin:20px 0;">
        <a href="<?php echo BASE_URL; ?>requests/view.php?id=<?php echo $app['request_id']; ?>" class="btn btn-secondary">Kembali ke Projek</a>
    </div>
    <?php include 'includes/footer.php'; exit;
}

// ============================================
//  STUDENT: PROSES & PAPAR (dengan tambahan column)
// ============================================
if (!isStudent()) {
    $_SESSION['error_message'] = "Akses tidak dibenarkan.";
    redirect('dashboard.php');
}

$applicationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$applicationId) {
    // Dibuka dari menu: pilih projek terkini pelajar
    $stmtLatest = $pdo->prepare("SELECT a.id FROM applications a JOIN requests r ON a.request_id = r.id
                                 WHERE a.user_id = ? AND a.status IN ('accepted', 'appointed')
                                 ORDER BY r.end_date DESC, a.id DESC LIMIT 1");
    $stmtLatest->execute([$_SESSION['user_id']]);
    $applicationId = (int)$stmtLatest->fetchColumn();
}
if (!$applicationId) {
    $_SESSION['error_message'] = "Anda belum mempunyai lantikan untuk merekod kehadiran.";
    redirect('dashboard.php');
}

// 🔥 PERUBAHAN: Tambah r.start_date dalam SELECT
$stmt = $pdo->prepare("SELECT a.*, r.project_name, r.end_date, r.start_date, r.attendance_closed 
                       FROM applications a 
                       JOIN requests r ON a.request_id = r.id 
                       WHERE a.id = ? AND a.user_id = ?");
$stmt->execute([$applicationId, $_SESSION['user_id']]);
$app = $stmt->fetch();

if (!$app) {
    $_SESSION['error_message'] = "Permohonan tidak dijumpai atau anda tidak dibenarkan.";
    redirect('dashboard.php');
}

// ============================================
//  🔥 PERUBAHAN: SEMAKAN TARIKH PROJEK
// ============================================
$today = date('Y-m-d');
if (strtotime($today) < strtotime($app['start_date'])) {
    $_SESSION['error_message'] = "⛔ Projek ini belum bermula. Tarikh mula: " . date('d/m/Y', strtotime($app['start_date']));
    redirect('dashboard.php');
}
if (strtotime($today) > strtotime($app['end_date'])) {
    $_SESSION['error_message'] = "⛔ Projek ini telah tamat pada " . date('d/m/Y', strtotime($app['end_date']));
    redirect('dashboard.php');
}

if (!in_array($app['status'], ['submitted', 'accepted', 'appointed'])) {
    $_SESSION['error_message'] = "Anda hanya boleh clock in/out untuk permohonan yang telah dilantik/diterima.";
    redirect('dashboard.php');
}
if (strtotime($app['end_date']) < strtotime(date('Y-m-d'))) {
    $_SESSION['error_message'] = "Projek ini telah tamat.";
    redirect('dashboard.php');
}
if ($app['attendance_closed'] == 1) {
    $_SESSION['error_message'] = "Clock In/Out untuk projek ini telah ditutup.";
    redirect('dashboard.php');
}

// ============================================
//  PROSES TAMBAH REKOD
// ============================================
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_record'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    
    $date = $_POST['date'] ?? '';
    $in_hour = (int)($_POST['in_hour'] ?? 0);
    $in_min = (int)($_POST['in_min'] ?? 0);
    $in_ampm = $_POST['in_ampm'] ?? 'AM';
    $out_hour = (int)($_POST['out_hour'] ?? 0);
    $out_min = (int)($_POST['out_min'] ?? 0);
    $out_ampm = $_POST['out_ampm'] ?? 'AM';
    $task_summary = trim($_POST['task_summary'] ?? '');
    $is_holiday = isset($_POST['is_holiday']) ? 1 : 0;
    
    // 🔥 PERUBAHAN: VALIDASI TARIKH REKOD MESTI DALAM TEMPOH PROJEK
    if (!empty($date)) {
        if (strtotime($date) < strtotime($app['start_date']) || strtotime($date) > strtotime($app['end_date'])) {
            $error = "⚠️ Tarikh rekod (" . date('d/m/Y', strtotime($date)) . ") mestilah dalam tempoh lantikan (" . date('d/m/Y', strtotime($app['start_date'])) . " hingga " . date('d/m/Y', strtotime($app['end_date'])) . ").";
        }
    }
    
    // 🔥 VALIDASI: Ringkasan Tugas WAJIB diisi
    if (empty($task_summary)) {
        $error = "⚠️ Ringkasan Tugas wajib diisi.";
    }
    
    // VALIDASI MINIT MESTI SAMA
    if ($in_min != $out_min) {
        $error = "⚠️ Minit Clock In dan Clock Out mestilah sama (00, 15, 30, atau 45) untuk mengelakkan perpuluhan.";
    }
    
    if (empty($error)) {
        $in_24 = $in_hour;
        if ($in_ampm == 'PM' && $in_hour != 12) { $in_24 += 12; }
        if ($in_ampm == 'AM' && $in_hour == 12) { $in_24 = 0; }
        $in_time = sprintf("%02d:%02d:00", $in_24, $in_min);
        
        $out_24 = $out_hour;
        if ($out_ampm == 'PM' && $out_hour != 12) { $out_24 += 12; }
        if ($out_ampm == 'AM' && $out_hour == 12) { $out_24 = 0; }
        $out_time = sprintf("%02d:%02d:00", $out_24, $out_min);
        
        $clockIn = strtotime($date . ' ' . $in_time);
        $clockOut = strtotime($date . ' ' . $out_time);
        
        if ($clockOut <= $clockIn) {
            $error = "Masa Clock Out mestilah selepas masa Clock In.";
        } else {
            $hours = round(($clockOut - $clockIn) / 3600, 2);
            
            // 🔥 TENTUKAN MAX JAM MINGGUAN (20 atau 40)
            $maxWeeklyHours = getMaxWeeklyHours($pdo, $applicationId, $_SESSION['user_id'], $date);
            
            // 🔥 KIRA JUMLAH JAM SEDIA ADA UNTUK MINGGU INI
            $weeklyHours = getWeeklyHoursByDate($pdo, $applicationId, $_SESSION['user_id'], $date);
            
            // 🔥 SEMAK SAMA ADA MINGGU INI CUTI SEMESTER (untuk mesej error)
            $isHolidayWeek = isHolidayWeek($pdo, $applicationId, $_SESSION['user_id'], $date);
            $holidayText = $isHolidayWeek ? ' (Cuti Semester: 40 jam)' : ' (20 jam)';
            
            if ($weeklyHours + $hours > $maxWeeklyHours) {
                $error = "⚠️ Had jam mingguan telah dicapai untuk minggu ini. Max: $maxWeeklyHours jam$holidayText. Baki: " . number_format($maxWeeklyHours - $weeklyHours, 2) . " jam.";
            }
        }
    }
    
    if (empty($error)) {
        try {
            $insert = $pdo->prepare("INSERT INTO attendance_logs 
                (application_id, user_id, clock_in_time, clock_out_time, hours_worked, task_summary, is_holiday, date, status, approved) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'clocked_out', 0)");
            $insert->execute([$applicationId, $_SESSION['user_id'], 
                $date . ' ' . $in_time, 
                $date . ' ' . $out_time, 
                $hours, 
                $task_summary, 
                $is_holiday, 
                $date]);
            
            logActivity('CLOCK_IN_OUT', "Pelajar " . $_SESSION['name'] . " menambah log kehadiran - $hours jam");
            
            $totalHours = getTotalHoursByApplication($applicationId);
            $updateTotal = $pdo->prepare("UPDATE applications SET total_hours_worked = ? WHERE id = ?");
            $updateTotal->execute([$totalHours, $applicationId]);
            
            $_SESSION['success'] = "✅ Log kehadiran berjaya ditambah.";
            redirect('clock.php?id=' . $applicationId);
            exit;
        } catch (Exception $e) {
            $error = "Ralat: " . $e->getMessage();
        }
    }
}

// ============================================
//  PROSES EDIT REKOD
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_record'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    
    $log_id = (int)($_POST['log_id'] ?? 0);
    $date = $_POST['date'] ?? '';
    $in_hour = (int)($_POST['in_hour'] ?? 0);
    $in_min = (int)($_POST['in_min'] ?? 0);
    $in_ampm = $_POST['in_ampm'] ?? 'AM';
    $out_hour = (int)($_POST['out_hour'] ?? 0);
    $out_min = (int)($_POST['out_min'] ?? 0);
    $out_ampm = $_POST['out_ampm'] ?? 'AM';
    $task_summary = trim($_POST['task_summary'] ?? '');
    $is_holiday = isset($_POST['is_holiday']) ? 1 : 0;
    
    // 🔥 PERUBAHAN: VALIDASI TARIKH REKOD MESTI DALAM TEMPOH PROJEK
    if (!empty($date)) {
        if (strtotime($date) < strtotime($app['start_date']) || strtotime($date) > strtotime($app['end_date'])) {
            $error = "⚠️ Tarikh rekod (" . date('d/m/Y', strtotime($date)) . ") mestilah dalam tempoh lantikan (" . date('d/m/Y', strtotime($app['start_date'])) . " hingga " . date('d/m/Y', strtotime($app['end_date'])) . ").";
        }
    }
    
    // 🔥 VALIDASI 1: Ringkasan Tugas WAJIB diisi
    if (empty($task_summary)) {
        $error = "⚠️ Ringkasan Tugas wajib diisi.";
    }
    
    // 🔥 VALIDASI 2: Minit Clock In dan Clock Out MESTI SAMA
    if ($in_min != $out_min) {
        $error = "⚠️ Minit Clock In dan Clock Out mestilah sama (00, 15, 30, atau 45) untuk mengelakkan perpuluhan.";
    }
    
    // 🔥 VALIDASI 3: Tukar ke 24 jam dan semak Clock Out > Clock In
    if (empty($error)) {
        $in_24 = $in_hour;
        if ($in_ampm == 'PM' && $in_hour != 12) { $in_24 += 12; }
        if ($in_ampm == 'AM' && $in_hour == 12) { $in_24 = 0; }
        $in_time = sprintf("%02d:%02d:00", $in_24, $in_min);
        
        $out_24 = $out_hour;
        if ($out_ampm == 'PM' && $out_hour != 12) { $out_24 += 12; }
        if ($out_ampm == 'AM' && $out_hour == 12) { $out_24 = 0; }
        $out_time = sprintf("%02d:%02d:00", $out_24, $out_min);
        
        $clockIn = strtotime($date . ' ' . $in_time);
        $clockOut = strtotime($date . ' ' . $out_time);
        
        if ($clockOut <= $clockIn) {
            $error = "⚠️ Masa Clock Out mestilah selepas masa Clock In.";
        } else {
            // 🔥 Kira jam baru
            $hours = round(($clockOut - $clockIn) / 3600, 2);
            
            // 🔥 UNTUK EDIT: TIDAK ADA SEMAKAN HAD MINGGUAN
            // (Validation ini hanya untuk tambah rekod baharu)
        }
    }
    
    // 🔥 Jika tiada error, update database
    if (empty($error)) {
        $stmtCheck = $pdo->prepare("SELECT id FROM attendance_logs WHERE id = ? AND user_id = ? AND application_id = ? AND approved = 0");
        $stmtCheck->execute([$log_id, $_SESSION['user_id'], $applicationId]);
        if ($stmtCheck->fetch()) {
            $update = $pdo->prepare("UPDATE attendance_logs SET 
                date = ?, clock_in_time = ?, clock_out_time = ?, hours_worked = ?, task_summary = ?, is_holiday = ? 
                WHERE id = ?");
            $update->execute([$date, $date . ' ' . $in_time, $date . ' ' . $out_time, $hours, $task_summary, $is_holiday, $log_id]);
            
            // Update total jam dalam applications
            $totalHours = getTotalHoursByApplication($applicationId);
            $updateTotal = $pdo->prepare("UPDATE applications SET total_hours_worked = ? WHERE id = ?");
            $updateTotal->execute([$totalHours, $applicationId]);
            
            logActivity('CLOCK_UPDATE', "Pelajar " . $_SESSION['name'] . " mengemaskini log kehadiran ID: $log_id");
            $_SESSION['success'] = "✅ Rekod berjaya dikemaskini.";
            redirect('clock.php?id=' . $applicationId);
            exit;
        } else {
            $error = "⚠️ Rekod tidak dijumpai atau telah diluluskan.";
        }
    }
}

// ============================================
//  PROSES PADAM REKOD
// ============================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $logId = (int)$_GET['delete'];
    $stmtCheck = $pdo->prepare("SELECT id FROM attendance_logs WHERE id = ? AND user_id = ? AND application_id = ? AND approved = 0");
    $stmtCheck->execute([$logId, $_SESSION['user_id'], $applicationId]);
    if ($stmtCheck->fetch()) {
        $delete = $pdo->prepare("DELETE FROM attendance_logs WHERE id = ?");
        $delete->execute([$logId]);
        $totalHours = getTotalHoursByApplication($applicationId);
        $updateTotal = $pdo->prepare("UPDATE applications SET total_hours_worked = ? WHERE id = ?");
        $updateTotal->execute([$totalHours, $applicationId]);
        $_SESSION['success'] = "✅ Log kehadiran telah dipadam.";
        redirect('clock.php?id=' . $applicationId);
        exit;
    }
}

// ============================================
//  DAPATKAN DATA UNTUK PAPARAN (STUDENT)
// ============================================
$logs = getAllLogs($pdo, $applicationId, $_SESSION['user_id']);
$totalHours = getTotalHoursByApplication($applicationId);
$weeklyHours = getWeeklyHoursByDate($pdo, $applicationId, $_SESSION['user_id'], date('Y-m-d'));
$currentWeekHours = $weeklyHours;

// 🔥 TENTUKAN SAMA ADA MINGGU INI CUTI SEMESTER UNTUK PAPARAN MAX JAM
$isHolidayWeek = isHolidayWeek($pdo, $applicationId, $_SESSION['user_id'], date('Y-m-d'));
$maxDisplay = $isHolidayWeek ? 40 : 20;

if (isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    unset($_SESSION['success']);
}

$editLog = null;
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
if ($editId > 0) {
    $stmtEdit = $pdo->prepare("SELECT * FROM attendance_logs WHERE id = ? AND user_id = ? AND application_id = ? AND approved = 0");
    $stmtEdit->execute([$editId, $_SESSION['user_id'], $applicationId]);
    $editLog = $stmtEdit->fetch();
}

// ============================================
//  PAPARAN (STUDENT)
// ============================================
include 'includes/header.php';
?>

<style>
select.time-select { 
    padding: 4px 6px; 
    border: 1px solid var(--gray-300); 
    font-size: 0.85rem; 
    background: #fff;
}
.table-clock td { 
    vertical-align: middle !important; 
    padding: 6px 8px !important; 
}
.table-clock .action-links { 
    gap: 4px; 
}
.table-clock .action-links .btn-sm {
    padding: 4px 14px !important;
    font-size: 0.75rem !important;
    min-height: 30px !important;
    height: 30px !important;
    border-radius: 0 !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
}
.form-textarea {
    width: 100%;
    padding: 6px 8px;
    border: 1px solid var(--gray-300);
    font-size: 0.85rem;
    font-family: inherit;
    resize: vertical;
    min-height: 60px;
}
/* 🔥 STYLE UNTUK AMARAN RINGKASAN TUGAS KOSONG */
.task-missing {
    color: var(--danger);
    font-weight: bold;
}
.task-missing::before {
    content: "⚠️ ";
}
</style>

<h2 style="margin-bottom: 20px">Rekod Kehadiran - <?php echo htmlspecialchars($app['project_name']); ?></h2>

<?php if ($success): ?>
    <div class="success"><?php echo htmlspecialchars($success); ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="error"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<!-- STATISTIK -->
<div style="display:grid; grid-template-columns: repeat(4, 1fr); gap:15px; margin-bottom:20px;">
    <div class="stat-card"><div class="number"><?php echo number_format($weeklyHours, 0); ?></div><div class="label">Jumlah Jam Minggu Ini</div></div>
    <div class="stat-card"><div class="number"><?php echo number_format($totalHours, 0); ?></div><div class="label">Jumlah Jam Keseluruhan</div></div>
    <div class="stat-card"><div class="number"><?php echo $maxDisplay; ?></div><div class="label">Had Mingguan (Jam)</div></div>
    <div class="stat-card"><div class="number"><?php echo count($logs); ?></div><div class="label">Bilangan Rekod</div></div>
</div>

<!-- BORANG EDIT -->
<?php if ($editLog): ?>
<div class="card" style="border:2px solid var(--warning); margin-bottom:20px;">
    <h3 style="margin-top:0;">✏️ Ubah Rekod #<?php echo $editId; ?></h3>
    <form method="post" action="<?php echo BASE_URL; ?>clock.php?id=<?php echo $applicationId; ?>" id="editForm">
        <input type="hidden" name="csrf_token" value="<?php echo generateCSRF(); ?>">
        <input type="hidden" name="edit_record" value="1">
        <input type="hidden" name="log_id" value="<?php echo $editId; ?>">
        
        <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:12px; align-items:start;">
            <div>
                <div style="margin-bottom:10px;">
                    <label style="display:block; font-weight:600; margin-bottom:2px;">Tarikh</label>
                    <input type="date" name="date" value="<?php echo $editLog['date']; ?>" style="width:100%; padding:6px; border:1px solid var(--gray-300);">
                </div>
                <div style="margin-bottom:10px;">
                    <label style="display:block; font-weight:600; margin-bottom:2px;">Jam Masuk</label>
                    <div>
                        <select name="in_hour" class="time-select" style="width:55px;">
                            <?php for ($h = 1; $h <= 12; $h++) { ?>
                                <option value="<?php echo $h; ?>" <?php echo (date('g', strtotime($editLog['clock_in_time'])) == $h) ? 'selected' : ''; ?>><?php echo $h; ?></option>
                            <?php } ?>
                        </select>
                        <select name="in_min" class="time-select" style="width:55px;">
                            <?php foreach ([0,15,30,45] as $m) { ?>
                                <option value="<?php echo $m; ?>" <?php echo (date('i', strtotime($editLog['clock_in_time'])) == $m) ? 'selected' : ''; ?>><?php echo sprintf("%02d", $m); ?></option>
                            <?php } ?>
                        </select>
                        <select name="in_ampm" class="time-select" style="width:55px;">
                            <option value="AM" <?php echo (date('A', strtotime($editLog['clock_in_time'])) == 'AM') ? 'selected' : ''; ?>>AM</option>
                            <option value="PM" <?php echo (date('A', strtotime($editLog['clock_in_time'])) == 'PM') ? 'selected' : ''; ?>>PM</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label style="display:block; font-weight:600; margin-bottom:2px;">Jam Keluar</label>
                    <div>
                        <select name="out_hour" class="time-select" style="width:55px;">
                            <?php for ($h = 1; $h <= 12; $h++) { ?>
                                <option value="<?php echo $h; ?>" <?php echo (date('g', strtotime($editLog['clock_out_time'])) == $h) ? 'selected' : ''; ?>><?php echo $h; ?></option>
                            <?php } ?>
                        </select>
                        <select name="out_min" class="time-select" style="width:55px;">
                            <?php foreach ([0,15,30,45] as $m) { ?>
                                <option value="<?php echo $m; ?>" <?php echo (date('i', strtotime($editLog['clock_out_time'])) == $m) ? 'selected' : ''; ?>><?php echo sprintf("%02d", $m); ?></option>
                            <?php } ?>
                        </select>
                        <select name="out_ampm" class="time-select" style="width:55px;">
                            <option value="AM" <?php echo (date('A', strtotime($editLog['clock_out_time'])) == 'AM') ? 'selected' : ''; ?>>AM</option>
                            <option value="PM" <?php echo (date('A', strtotime($editLog['clock_out_time'])) == 'PM') ? 'selected' : ''; ?>>PM</option>
                        </select>
                    </div>
                </div>
            </div>
            
            <div>
                <label style="display:block; font-weight:600; margin-bottom:2px;">Ringkasan Tugas <span style="color:var(--danger);">*</span></label>
                <textarea name="task_summary" class="form-textarea" rows="4" required><?php echo htmlspecialchars($editLog['task_summary'] ?? ''); ?></textarea>
                <small style="color:var(--gray-600);">Wajib diisi. Jika kosong, rekod tidak akan dikira.</small>
            </div>
            
            <div>
                <div style="margin-bottom:10px;">
                    <label style="display:block; font-weight:600; margin-bottom:2px;">Cuti Semester</label>
                    <div style="padding-top:6px;">
                        <input type="checkbox" name="is_holiday" value="1" <?php echo ($editLog['is_holiday'] ?? 0) ? 'checked' : ''; ?>> Ya
                    </div>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <button type="submit" class="btn btn-success" id="editSubmitBtn">💾 Simpan</button>
                    <a href="<?php echo BASE_URL; ?>clock.php?id=<?php echo $applicationId; ?>" class="btn btn-secondary">Batal</a>
                </div>
            </div>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- TABLE LOG -->
<div class="card">
    <h3>Log Kehadiran</h3>
    
    <div class="table-responsive">
        <table class="table-clock">
            <thead>
                <tr>
                    <th style="width:40px;">BIL.</th>
                    <th style="width:110px;">TARIKH</th>
                    <th style="width:150px;">JAM MASUK</th>
                    <th style="width:150px;">JAM KELUAR</th>
                    <th style="width:70px;">JAM</th>
                    <th style="min-width:200px;">RINGKASAN TUGAS</th>
                    <th style="width:90px;">CUTI SEM</th>
                    <th style="width:160px;">TINDAKAN</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $i = 0;
                foreach ($logs as $log) { 
                    $i++;
                ?>
                    <tr>
                        <td><?php echo $i; ?></td>
                        <td><?php echo date('d/m/Y', strtotime($log['date'])); ?></td>
                        <td><?php echo date('h:i A', strtotime($log['clock_in_time'])); ?></td>
                        <td><?php echo $log['clock_out_time'] ? date('h:i A', strtotime($log['clock_out_time'])) : '-'; ?></td>
                        <td><?php echo number_format($log['hours_worked'], 2); ?></td>
                        <td style="text-align:left; padding:4px 6px; max-width:300px; word-wrap:break-word;">
                            <?php 
                            if (empty($log['task_summary'])) {
                                echo '<span class="task-missing">Wajib diisi</span>';
                            } else {
                                echo nl2br(htmlspecialchars($log['task_summary']));
                            }
                            ?>
                        </td>
                        <td><?php echo ($log['is_holiday'] ?? 0) ? '✅' : '-'; ?></td>
                        <td>
                            <div class="action-links">
                                <?php if (!$log['approved']) { ?>
                                    <a href="<?php echo BASE_URL; ?>clock.php?id=<?php echo $applicationId; ?>&edit=<?php echo $log['id']; ?>" class="btn-action btn-sm btn-warning">Ubah</a>
                                    <a href="<?php echo BASE_URL; ?>clock.php?id=<?php echo $applicationId; ?>&delete=<?php echo $log['id']; ?>" class="btn-action btn-sm btn-danger" onclick="return confirm('Padam rekod ini?')">Padam</a>
                                <?php } else { ?>
                                    <span style="color:var(--gray-500); font-size:0.8rem;">✅ Diluluskan</span>
                                <?php } ?>
                            </div>
                        </td>
                    </tr>
                <?php } ?>
                
                <!-- ROW TAMBAH REKOD -->
                <?php if ($currentWeekHours < $maxDisplay) { ?>
                <tr style="background:var(--gray-50);">
                    <td><?php echo count($logs) + 1; ?></td>
                    <td colspan="7">
                        <form method="post" action="<?php echo BASE_URL; ?>clock.php?id=<?php echo $applicationId; ?>" id="addForm" style="display:flex; flex-wrap:wrap; gap:6px; align-items:center; padding:4px 0;">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRF(); ?>">
                            <input type="hidden" name="add_record" value="1">
                            
                            <label style="font-weight:600; margin:0; font-size:0.85rem;">Tambah:</label>
                            <input type="date" name="date" value="<?php echo date('Y-m-d'); ?>" style="padding:4px 6px; border:1px solid var(--gray-300); width:120px;">
                            
                            <select name="in_hour" class="time-select" style="width:50px;">
                                <?php for ($h = 1; $h <= 12; $h++) { ?>
                                    <option value="<?php echo $h; ?>" <?php echo (date('g') == $h) ? 'selected' : ''; ?>><?php echo $h; ?></option>
                                <?php } ?>
                            </select>
                            <select name="in_min" class="time-select" style="width:50px;">
                                <?php foreach ([0,15,30,45] as $m) { ?>
                                    <option value="<?php echo $m; ?>"><?php echo sprintf("%02d", $m); ?></option>
                                <?php } ?>
                            </select>
                            <select name="in_ampm" class="time-select" style="width:50px;">
                                <option value="AM">AM</option>
                                <option value="PM" <?php echo (date('A') == 'PM') ? 'selected' : ''; ?>>PM</option>
                            </select>
                            
                            <span style="font-weight:bold;">→</span>
                            
                            <select name="out_hour" class="time-select" style="width:50px;">
                                <?php for ($h = 1; $h <= 12; $h++) { ?>
                                    <option value="<?php echo $h; ?>"><?php echo $h; ?></option>
                                <?php } ?>
                            </select>
                            <select name="out_min" class="time-select" style="width:50px;">
                                <?php foreach ([0,15,30,45] as $m) { ?>
                                    <option value="<?php echo $m; ?>"><?php echo sprintf("%02d", $m); ?></option>
                                <?php } ?>
                            </select>
                            <select name="out_ampm" class="time-select" style="width:50px;">
                                <option value="AM">AM</option>
                                <option value="PM" <?php echo (date('A') == 'PM') ? 'selected' : ''; ?>>PM</option>
                            </select>
                            
                            <!-- Ringkasan Tugas (textarea) - WAJIB DIISI -->
                            <textarea name="task_summary" placeholder="Ringkasan Tugas (WAJIB diisi. Jika kosong, sistem akan menolak rekod bertugas ini.)" style="padding:4px 6px; border:1px solid var(--gray-300); min-width:180px; resize:vertical; font-family:inherit; font-size:0.85rem;" rows="1" required></textarea>
                            <!--<small style="font-size:0.7rem; color:var(--danger);">Wajib diisi</small>-->
                            
                            <!-- Cuti Sem -->
                            <label style="display:flex; align-items:center; gap:3px; font-weight:400; margin:0; font-size:0.85rem;">
                                <input type="checkbox" name="is_holiday" value="1"> Cuti Sem
                            </label>
                            
                            <button type="submit" class="btn btn-primary btn-sm" id="addSubmitBtn">Tambah</button>
                        </form>
                        <?php if ($maxDisplay == 40): ?>
                            <small style="display:block; color:var(--warning); margin-top:4px;">🔆 Minggu ini adalah cuti semester. Had maksimum 40 jam.</small>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php } else { ?>
                <tr>
                    <td colspan="8" style="text-align:center; padding:10px; color:var(--danger);">
                        ⛔ Had mingguan (<?php echo $maxDisplay; ?> jam) telah dicapai. Anda tidak boleh menambah rekod untuk minggu ini.
                    </td>
                </tr>
                <?php } ?>
            </tbody>
            <tfoot>
                <tr style="font-weight:bold; background:var(--gray-100);">
                    <td colspan="4" style="text-align:right;">JUMLAH KESELURUHAN</td>
                    <td id="totalHoursDisplay"><?php echo number_format($totalHours, 2); ?></td>
                    <td colspan="3"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<div style="text-align:center; margin:20px 0;">
    <a href="<?php echo BASE_URL; ?>dashboard.php" class="btn btn-secondary">Kembali ke Dashboard</a>
</div>

<!-- ========================================== -->
<!--  JAVASCRIPT VALIDATION MINIT MESTI SAMA    -->
<!-- ========================================== -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    // ===== VALIDASI UNTUK FORM TAMBAH =====
    var addForm = document.getElementById('addForm');
    if (addForm) {
        addForm.addEventListener('submit', function(e) {
            var inMin = this.querySelector('select[name="in_min"]');
            var outMin = this.querySelector('select[name="out_min"]');
            if (inMin && outMin) {
                if (inMin.value !== outMin.value) {
                    alert('⚠️ Minit Clock In dan Clock Out mestilah sama (00, 15, 30, atau 45).');
                    e.preventDefault();
                    return false;
                }
            }
            
            // 🔥 VALIDASI RINGKASAN TUGAS TIDAK KOSONG
            var taskSummary = this.querySelector('textarea[name="task_summary"]');
            if (taskSummary && taskSummary.value.trim() === '') {
                alert('⚠️ Ringkasan Tugas wajib diisi.');
                e.preventDefault();
                return false;
            }
        });
    }
    
    // ===== VALIDASI UNTUK FORM EDIT =====
    var editForm = document.getElementById('editForm');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            var inMin = this.querySelector('select[name="in_min"]');
            var outMin = this.querySelector('select[name="out_min"]');
            if (inMin && outMin) {
                if (inMin.value !== outMin.value) {
                    alert('⚠️ Minit Clock In dan Clock Out mestilah sama (00, 15, 30, atau 45).');
                    e.preventDefault();
                    return false;
                }
            }
            
            // 🔥 VALIDASI RINGKASAN TUGAS TIDAK KOSONG
            var taskSummary = this.querySelector('textarea[name="task_summary"]');
            if (taskSummary && taskSummary.value.trim() === '') {
                alert('⚠️ Ringkasan Tugas wajib diisi.');
                e.preventDefault();
                return false;
            }
        });
    }
});
</script>

<?php include 'includes/footer.php'; ?>