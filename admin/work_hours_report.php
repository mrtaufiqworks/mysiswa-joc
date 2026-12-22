<?php
require_once '../includes/config.php';
if (!isAdmin() && !isHQ()) redirect('login.php');

// ============================================
//  PROSES MANUAL UPDATE JAM
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_hours'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }

    $hours = $_POST['hours'] ?? [];
    $updated = 0;
    foreach ($hours as $app_id => $value) {
        $hours_worked = floatval($value);
        if ($hours_worked >= 0) {
            $stmt = $pdo->prepare("UPDATE applications SET total_hours_worked = ? WHERE id = ?");
            $stmt->execute([$hours_worked, $app_id]);
            $updated++;
        }
    }

    $_SESSION['success_message'] = "✅ $updated rekod jam berjaya dikemaskini.";
    redirect('admin/work_hours_report.php');
}

// ============================================
//  DAPATKAN DATA UNTUK LAPORAN
// ============================================
// 🔥 TAMBAH 'saved' DALAM QUERY
$stmt = $pdo->prepare("
    SELECT r.id AS request_id, r.project_name, r.end_date,
           a.id AS app_id, a.name, a.matric, a.total_hours_worked, a.status,
           (SELECT COUNT(*) FROM attendance_logs WHERE application_id = a.id) as total_sessions
    FROM requests r
    JOIN applications a ON r.id = a.request_id
    WHERE r.status = 'approved' 
      AND a.status IN ('accepted', 'appointed', 'saved')
    ORDER BY r.id DESC
");
$stmt->execute();
$rows = $stmt->fetchAll();

// Kumpul mengikut projek
$projects = [];
$grand_total_hours = 0;
$grand_total_cost = 0;
$grand_total_students = 0;

foreach ($rows as $row) {
    $rid = $row['request_id'];
    if (!isset($projects[$rid])) {
        $projects[$rid] = [
            'project_name' => $row['project_name'],
            'end_date' => $row['end_date'],
            'students' => [],
            'total_hours' => 0,
            'total_cost' => 0,
            'total_sessions' => 0
        ];
    }
    $projects[$rid]['students'][] = $row;
    $projects[$rid]['total_hours'] += $row['total_hours_worked'];
    $projects[$rid]['total_sessions'] += $row['total_sessions'];
    $grand_total_hours += $row['total_hours_worked'];
    $grand_total_students++;
}

$grand_total_cost = $grand_total_hours * 6;

include '../includes/header.php';
?>

<style>
.project-active { border-left: 4px solid var(--success); }
.project-completed { border-left: 4px solid var(--gray-400); }
.badge-completed { background: var(--gray-200); color: var(--gray-700); }
.badge-active { background: #c8e6c9; color: #1b5e20; }
.badge-saved { background: #fff3e0; color: #e65100; }

/* Collapse styles */
.collapse-header {
    cursor: pointer;
    user-select: none;
    transition: background 0.2s ease;
}
.collapse-header:hover {
    background: #1a4a7a;
}
.collapse-header .arrow {
    display: inline-block;
    transition: transform 0.3s ease;
    margin-right: 8px;
}
.collapse-header .arrow.open {
    transform: rotate(90deg);
}
.collapse-body {
    overflow: hidden;
    transition: max-height 0.4s ease, opacity 0.3s ease;
    max-height: 0;
    opacity: 0;
    padding: 0 20px;
}
.collapse-body.open {
    max-height: 5000px;
    opacity: 1;
    padding: 20px 20px;
}
.collapse-body-inner {
    padding-top: 5px;
}
</style>

<h2>📊 Laporan Penggunaan Jam & Kos Pelatih</h2>

<?php if (isset($_SESSION['success_message'])): ?>
    <div class="success"><?= htmlspecialchars($_SESSION['success_message']) ?></div>
    <?php unset($_SESSION['success_message']); ?>
<?php endif; ?>

<div class="info" style="margin-bottom:20px; border-left-color:var(--info);">
    <strong>💡 Maklumat:</strong> Jam bekerja dikira secara automatik melalui sistem <strong>Clock In / Clock Out</strong>.
    Jumlah jam adalah berdasarkan rekod kehadiran pelatih.
</div>

<form method="post" action="<?= BASE_URL ?>admin/work_hours_report.php">
    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">

    <?php if (count($projects) > 0): ?>
        <?php foreach ($projects as $rid => $project): 
            $isActive = strtotime($project['end_date']) >= strtotime(date('Y-m-d'));
            $collapseId = 'collapse_' . $rid;
        ?>
            <div class="card <?= $isActive ? 'project-active' : 'project-completed' ?>" style="margin-bottom:30px; overflow:hidden; padding:0;">
                
                <!-- HEADER - Click to collapse/expand -->
                <div class="collapse-header" style="background:var(--primary); color:white; padding:12px 20px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;" onclick="toggleCollapse('<?= $collapseId ?>')">
                    <span style="display:flex; align-items:center; gap:8px;">
                        <span class="arrow" id="arrow_<?= $collapseId ?>">▶</span>
                        <strong>Projek:</strong> <?= htmlspecialchars($project['project_name']) ?>
                    </span>
                    <span style="display:flex; gap:15px; flex-wrap:wrap; align-items:center;">
                        <span><strong>ID:</strong> <?= $rid ?></span>
                        <span><span class="badge <?= $isActive ? 'badge-active' : 'badge-completed' ?>">
                            <?= $isActive ? '🟢 Aktif' : '🔴 Tamat' ?>
                        </span></span>
                    </span>
                </div>
                
                <!-- BODY - Collapsible (TERTUTUP secara default) -->
                <div class="collapse-body" id="<?= $collapseId ?>">
                    <div class="collapse-body-inner">
                        
                        <div style="display:grid; grid-template-columns: repeat(4, 1fr); gap:15px; margin-bottom:15px;">
                            <div><strong>Bilangan Pelatih:</strong> <?= count($project['students']) ?></div>
                            <div><strong>Jumlah Jam:</strong> <?= number_format($project['total_hours'], 2) ?></div>
                            <div><strong>Jumlah Kos (RM):</strong> <?= number_format($project['total_hours'] * 6, 2) ?></div>
                            <div><strong>Jumlah Session:</strong> <?= $project['total_sessions'] ?></div>
                        </div>

                        <div class="table-responsive">
                            <table class="table-report">
                                <thead>
                                    <tr>
                                        <th>Nama</th>
                                        <th>Matrik</th>
                                        <th>Status</th>
                                        <th>Total Jam</th>
                                        <th>Sessions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($project['students'] as $student): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($student['name']) ?></td>
                                            <td><?= htmlspecialchars($student['matric']) ?></td>
                                            <td><span class="badge badge-<?= $student['status'] ?>"><?= getAppStatusLabel($student['status']) ?></span></td>
                                            <td>
                                                <input type="number" 
                                                       name="hours[<?= $student['app_id'] ?>]" 
                                                       value="<?= number_format($student['total_hours_worked'], 2, '.', '') ?>" 
                                                       step="any" 
                                                       min="0" 
                                                       style="width:100px; padding:6px 10px; border-radius:4px; border:1px solid var(--gray-300); text-align:center;">
                                                <span style="font-size:0.7rem; color:var(--gray-500); display:block;">Auto dikira dari clock in/out</span>
                                            </td>
                                            <td><?= $student['total_sessions'] ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- ===== BUTANG UNTUK PROJEK INI ===== -->
                        <div style="display:flex; gap:10px; margin-top:15px; flex-wrap:wrap; justify-content:flex-end;">
                            <a href="<?= BASE_URL ?>clock.php?project_id=<?= $rid ?>" class="btn btn-sm btn-info">
                                📋 Lihat Semua Log Kehadiran
                            </a>
                            <!-- <a href="<?= BASE_URL ?>admin/download_attendance_pdf.php?type=project&id=<?= $rid ?>" class="btn btn-sm btn-primary" target="_blank">
                                📄 Download PDF Semua Pelajar (Projek Ini)
                            </a> -->
                        </div>
                        <!-- ================================= -->
                        
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- ===== STATISTIK KESELURUHAN ===== -->
        <div class="card" style="background:var(--gray-100); border:2px solid var(--primary);">
            <h3 style="margin-top:0; color:var(--primary);">📈 Ringkasan Keseluruhan</h3>
            <div style="display:grid; grid-template-columns: repeat(4, 1fr); gap:20px; text-align:center; font-size:1.2rem;">
                <div>
                    <strong>Jumlah Pelatih</strong><br>
                    <span style="font-size:2rem; font-weight:700; color:var(--primary);"><?= $grand_total_students ?></span>
                </div>
                <div>
                    <strong>Jumlah Projek</strong><br>
                    <span style="font-size:2rem; font-weight:700; color:var(--primary);"><?= count($projects) ?></span>
                </div>
                <div>
                    <strong>Jumlah Jam</strong><br>
                    <span style="font-size:2rem; font-weight:700; color:var(--primary);"><?= number_format($grand_total_hours, 2) ?></span>
                </div>
                <div>
                    <strong>Jumlah Kos (RM)</strong><br>
                    <span style="font-size:2rem; font-weight:700; color:var(--success);">RM <?= number_format($grand_total_cost, 2) ?></span>
                </div>
            </div>
            
            <?php 
            $activeProjects = 0;
            $completedProjects = 0;
            foreach ($projects as $p) {
                if (strtotime($p['end_date']) >= strtotime(date('Y-m-d'))) {
                    $activeProjects++;
                } else {
                    $completedProjects++;
                }
            }
            ?>
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:15px; margin-top:15px; text-align:center;">
                <div style="background:#c8e6c9; padding:10px; border-radius:6px;">
                    <strong>🟢 Projek Aktif:</strong> <?= $activeProjects ?>
                </div>
                <div style="background:var(--gray-200); padding:10px; border-radius:6px;">
                    <strong>🔴 Projek Tamat:</strong> <?= $completedProjects ?>
                </div>
            </div>
        </div>

        <div style="text-align:center; margin:20px 0; display:flex; gap:15px; justify-content:center; flex-wrap:wrap;">
            <button type="submit" name="update_hours" class="btn btn-primary" style="padding:12px 40px; font-size:1.1rem;">
                💾 Simpan Semua Jam (Manual Override)
            </button>
            <!-- <a href="<?= BASE_URL ?>admin/export_report_excel.php" class="btn btn-success" style="padding:12px 40px; font-size:1.1rem;">
                📥 Export Excel
            </a> -->
        </div>
        <!-- <p style="text-align:center; font-size:0.8rem; color:var(--gray-500);">
            * Jika perlu membetulkan jam, admin boleh ubah nilai di atas dan klik "Simpan Semua Jam". 
            Ini akan override nilai auto dari clock in/out.
        </p> -->

    <?php else: ?>
        <div class="info">
            <p>Tiada pelatih yang telah dilantik/diterima untuk dilaporkan.</p>
        </div>
    <?php endif; ?>
</form>

<script>
// ============================================
//  COLLAPSE / EXPAND FUNCTION
// ============================================
function toggleCollapse(id) {
    var body = document.getElementById(id);
    var arrow = document.getElementById('arrow_' + id);
    
    if (body) {
        body.classList.toggle('open');
        if (arrow) {
            arrow.classList.toggle('open');
        }
    }
}

// ============================================
//  SEMUA COLLAPSE TERTUTUP SECARA DEFAULT
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    // Semua collapse TERTUTUP secara default
    var bodies = document.querySelectorAll('.collapse-body');
    bodies.forEach(function(body) {
        body.classList.remove('open');
    });
    
    var arrows = document.querySelectorAll('.collapse-header .arrow');
    arrows.forEach(function(arrow) {
        arrow.classList.remove('open');
    });
});

// ============================================
//  HILANGKAN MESEJ SELEPAS 4 SAAT
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    var successMsg = document.querySelector('.success');
    if (successMsg) {
        setTimeout(function() {
            successMsg.style.transition = 'opacity 0.8s ease';
            successMsg.style.opacity = '0';
            setTimeout(function() {
                successMsg.style.display = 'none';
            }, 800);
        }, 4000);
    }
});
</script>

<?php include '../includes/footer.php'; ?>