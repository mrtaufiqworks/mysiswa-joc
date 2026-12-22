<?php
require_once '../includes/config.php';
if (!isStaff()) redirect('login.php');

$app_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$app_id) die("ID permohonan tidak sah.");

// Dapatkan data pelajar dan semak staff pemilik projek
$stmt = $pdo->prepare("
    SELECT a.*, r.project_name, r.user_id as staff_user_id, r.id as request_id
    FROM applications a
    JOIN requests r ON a.request_id = r.id
    WHERE a.id = ? AND r.user_id = ?
");
$stmt->execute([$app_id, $_SESSION['user_id']]);
$student = $stmt->fetch();

if (!$student) {
    die("Anda tidak dibenarkan atau data tidak dijumpai.");
}

// ============================================
//  PROSES UPDATE CLOCK OUT (POST) - AUTO KIRA JAM
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_clockout'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    
    $log_id = (int)$_POST['log_id'];
    $clock_out_time = $_POST['clock_out_time'] ?? ''; // Format: HH:MM
    $clock_in_time = $_POST['clock_in_time'] ?? '';
    $log_date = $_POST['log_date'] ?? '';
    
    if (!empty($clock_out_time) && !empty($clock_in_time) && !empty($log_date)) {
        // ============================================
        //  GABUNGKAN TARIKH + MASA
        // ============================================
        $clockOutDateTime = $log_date . ' ' . $clock_out_time . ':00';
        $clockInDateTime = $clock_in_time;
        
        // Kira jam dari clock in ke clock out
        $clockIn = strtotime($clockInDateTime);
        $clockOut = strtotime($clockOutDateTime);
        
        // Jika clock out lebih awal dari clock in (melepasi tengah malam)
        if ($clockOut < $clockIn) {
            $clockOut += 86400; // Tambah 24 jam
        }
        
        $hours = round(($clockOut - $clockIn) / 3600, 2);
        
        // Hadkan ke 24 jam
        if ($hours > 24) {
            $hours = 24;
        }
        if ($hours < 0) {
            $hours = 0;
        }
        
        // Update attendance_logs dengan datetime penuh
        $update = $pdo->prepare("
            UPDATE attendance_logs 
            SET clock_out_time = ?, hours_worked = ?, status = 'clocked_out'
            WHERE id = ? AND application_id = ?
        ");
        $update->execute([$clockOutDateTime, $hours, $log_id, $app_id]);
        
        // Update total hours
        $totalHours = getTotalHoursByApplication($app_id);
        $updateTotal = $pdo->prepare("UPDATE applications SET total_hours_worked = ? WHERE id = ?");
        $updateTotal->execute([$totalHours, $app_id]);
        
        logActivity('EDIT_ATTENDANCE', "Staff mengedit clock out untuk pelajar {$student['name']} - $hours jam");
        $_SESSION['success'] = "✅ Clock Out berjaya dikemaskini. Jam: " . number_format($hours, 2);
    } else {
        $_SESSION['error'] = "❌ Sila masukkan clock out time yang sah.";
    }
    
    redirect('admin/edit_attendance.php?id=' . $app_id);
}

// ============================================
//  PROSES RESET CLOCK OUT (POST) - KOSONGKAN
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reset_clockout'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    
    $log_id = (int)$_POST['log_id'];
    
    $update = $pdo->prepare("
        UPDATE attendance_logs 
        SET clock_out_time = NULL, hours_worked = 0, status = 'clocked_in'
        WHERE id = ? AND application_id = ?
    ");
    $update->execute([$log_id, $app_id]);
    
    // Update total hours
    $totalHours = getTotalHoursByApplication($app_id);
    $updateTotal = $pdo->prepare("UPDATE applications SET total_hours_worked = ? WHERE id = ?");
    $updateTotal->execute([$totalHours, $app_id]);
    
    logActivity('EDIT_ATTENDANCE', "Staff mereset clock out untuk pelajar {$student['name']}");
    $_SESSION['success'] = "✅ Clock Out telah direset.";
    
    redirect('admin/edit_attendance.php?id=' . $app_id);
}

// ============================================
//  DAPATKAN LOG KEHADIRAN
// ============================================
$stmtLogs = $pdo->prepare("
    SELECT * FROM attendance_logs 
    WHERE application_id = ? 
    ORDER BY date DESC, clock_in_time DESC
");
$stmtLogs->execute([$app_id]);
$logs = $stmtLogs->fetchAll();

$totalHours = getTotalHoursByApplication($app_id);

include '../includes/header.php';
?>

<h2>✏️ Ubah Log Kehadiran</h2>
<p style="margin-bottom:20px;">
    <strong>Pelajar:</strong> <?= htmlspecialchars($student['name']) ?> 
    (<?= htmlspecialchars($student['matric']) ?>)<br>
    <strong>Projek:</strong> <?= htmlspecialchars($student['project_name']) ?>
</p>

<?php if (isset($_SESSION['success'])): ?>
    <div class="success" id="successMsg"><?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
    <script>setTimeout(function(){ var m=document.getElementById('successMsg'); if(m){m.style.display='none';} }, 4000);</script>
<?php endif; ?>

<?php if (isset($_SESSION['error'])): ?>
    <div class="error" id="errorMsg"><?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
    <script>setTimeout(function(){ var m=document.getElementById('errorMsg'); if(m){m.style.display='none';} }, 4000);</script>
<?php endif; ?>

<div class="card">
    <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:15px;">
        <h3 style="margin:0;">Log Kehadiran</h3>
        <span><strong>Jumlah Jam:</strong> <?= number_format($totalHours, 2) ?></span>
    </div>
    
    <?php if (count($logs) > 0): ?>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Tarikh</th>
                    <th>Clock In</th>
                    <th>Clock Out</th>
                    <th>Jam</th>
                    <th>Tindakan</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td><?= date('d/m/Y', strtotime($log['date'])) ?></td>
                    <td><?= date('h:i A', strtotime($log['clock_in_time'])) ?></td>
                    
                    <form method="post" action="<?= BASE_URL ?>admin/edit_attendance.php?id=<?= $app_id ?>">
                        <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                        <input type="hidden" name="log_id" value="<?= $log['id'] ?>">
                        <input type="hidden" name="clock_in_time" value="<?= $log['clock_in_time'] ?>">
                        <input type="hidden" name="log_date" value="<?= $log['date'] ?>">
                        
                        <td>
                            <input type="time" name="clock_out_time" 
                                   value="<?= $log['clock_out_time'] ? date('H:i', strtotime($log['clock_out_time'])) : '' ?>"
                                   style="width:120px; padding:4px 8px; border-radius:4px; border:1px solid var(--gray-300);">
                        </td>
                        <td>
                            <strong><?= number_format($log['hours_worked'], 2) ?></strong>
                        </td>
                        <td style="white-space:nowrap;">
                            <button type="submit" name="update_clockout" class="btn btn-sm btn-primary" style="padding:2px 12px; font-size:0.75rem;">
                                Simpan
                            </button>
                            <?php if ($log['clock_out_time']): ?>
                            <button type="submit" name="reset_clockout" class="btn btn-sm btn-danger" style="padding:2px 12px; font-size:0.75rem;" onclick="return confirm('Reset clock out untuk rekod ini?')">
                                Reset
                            </button>
                            <?php endif; ?>
                        </td>
                    </form>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <small style="display:block; color:var(--gray-600); margin-top:8px;">
        Jam dikira secara automatik dari Clock In ke Clock Out. Clock Out tidak boleh lebih awal dari Clock In.
    </small>
    <?php else: ?>
        <p>Tiada log kehadiran.</p>
    <?php endif; ?>
    
    <div style="text-align:center; margin-top:20px;">
        <a href="<?= BASE_URL ?>clock.php?id=<?= $student['id'] ?>" class="btn btn-secondary">Kembali</a>
        <!--<a href="<?= BASE_URL ?>admin/download_attendance_pdf.php?type=student&id=<?= $app_id ?>" target="_blank" class="btn btn-primary">📄 Cetak Kehadiran (PDF)</a>-->
    </div>
</div>

<?php include '../includes/footer.php'; ?>