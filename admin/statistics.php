<?php
require_once '../includes/config.php';
if (!isAdmin() && !isHQ()) redirect('../login.php');

// ============================================
//  FUNGSI BANTUAN UNTUK SAFE QUERY
// ============================================
function safeQuery($pdo, $sql, $default = []) {
    try {
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("SQL Error: " . $e->getMessage() . " in query: " . $sql);
        return $default;
    }
}

function safeFetch($pdo, $sql, $default = []) {
    try {
        $stmt = $pdo->query($sql);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("SQL Error: " . $e->getMessage() . " in query: " . $sql);
        return $default;
    }
}

// ============================================
//  ===== STATISTIK PENGGUNA =====
// ============================================

// 1. Jumlah Pengguna Mengikut Peranan
$userRoles = safeQuery($pdo, "SELECT role, COUNT(*) as count FROM users GROUP BY role");
$totalUsers = array_sum(array_column($userRoles, 'count'));

// 2. Pelajar Mengikut Fakulti
$studentFaculties = safeQuery($pdo, "SELECT faculty, COUNT(*) as count FROM users WHERE role = 'student' AND faculty IS NOT NULL AND faculty != '' GROUP BY faculty ORDER BY count DESC");

// 3. Pelajar Mengikut Tahun Pengajian
$studentYears = safeQuery($pdo, "SELECT year_of_study, COUNT(*) as count FROM users WHERE role = 'student' AND year_of_study IS NOT NULL GROUP BY year_of_study ORDER BY year_of_study ASC");

// 4. Pelajar Mengikut Kategori
$studentCategories = safeQuery($pdo, "SELECT category, COUNT(*) as count FROM users WHERE role = 'student' AND category IS NOT NULL AND category != '' GROUP BY category ORDER BY count DESC");

// 5. Pelajar Mengikut PNGK (Band) - QUERY DIPERMUDAHKAN
$studentPngkBands = safeQuery($pdo, "
    SELECT 
        CASE 
            WHEN pngk >= 3.50 THEN '3.50 - 4.00 (Cemerlang)'
            WHEN pngk >= 3.00 THEN '3.00 - 3.49 (Baik)'
            WHEN pngk >= 2.50 THEN '2.50 - 2.99 (Memuaskan)'
            ELSE '2.50 ke bawah (Perlu Perhatian)'
        END as band,
        COUNT(*) as count
    FROM users 
    WHERE role = 'student' AND pngk IS NOT NULL
    GROUP BY band
");

// 6. Staff Mengikut Fakulti
$staffFaculties = safeQuery($pdo, "SELECT faculty, COUNT(*) as count FROM users WHERE role = 'staff' AND faculty IS NOT NULL AND faculty != '' GROUP BY faculty ORDER BY count DESC LIMIT 10");

// ============================================
//  ===== STATISTIK PERMOHONAN PROJEK =====
// ============================================

// 7. Status Permohonan Projek
$requestStatuses = safeQuery($pdo, "SELECT status, COUNT(*) as count FROM requests GROUP BY status");
$totalRequests = array_sum(array_column($requestStatuses, 'count'));

// 8. Projek Mengikut Fakulti
$requestFaculties = safeQuery($pdo, "SELECT faculty, COUNT(*) as count FROM requests WHERE faculty IS NOT NULL AND faculty != '' GROUP BY faculty ORDER BY count DESC LIMIT 10");

// 9. Projek Mengikut Skop Kerja
$requestScopes = safeQuery($pdo, "SELECT scope, COUNT(*) as count FROM requests WHERE scope IS NOT NULL AND scope != '' GROUP BY scope ORDER BY count DESC");

// 10. Projek Aktif vs Tamat
$projectActiveStatus = safeQuery($pdo, "SELECT CASE WHEN end_date >= CURDATE() THEN 'Aktif' ELSE 'Tamat' END as status, COUNT(*) as count FROM requests WHERE status = 'approved' GROUP BY status");

// 11. Kuota Projek
$quotaStats = safeFetch($pdo, "SELECT AVG(number_needed) as avg_quota, MAX(number_needed) as max_quota, MIN(number_needed) as min_quota, SUM(number_needed) as total_quota FROM requests WHERE status = 'approved'");

// 12. Poster Stats
$posterStats = safeQuery($pdo, "SELECT CASE WHEN poster_file IS NOT NULL AND poster_file != '' THEN 'Ada Poster' ELSE 'Tiada Poster' END as status, COUNT(*) as count FROM requests WHERE status = 'approved' GROUP BY status");

// ============================================
//  ===== STATISTIK PERMOHONAN PELAJAR =====
// ============================================

// 13. Status Permohonan Pelajar
$appStatuses = safeQuery($pdo, "SELECT status, COUNT(*) as count FROM applications GROUP BY status");
$totalApps = array_sum(array_column($appStatuses, 'count'));

// 14. Top Projek (10)
$topProjects = safeQuery($pdo, "
    SELECT r.project_name, COUNT(a.id) as count 
    FROM requests r 
    LEFT JOIN applications a ON r.id = a.request_id 
    GROUP BY r.id 
    ORDER BY count DESC 
    LIMIT 10
");

// 15. Permohonan Mengikut Fakulti Pelajar
$appFaculties = safeQuery($pdo, "SELECT faculty, COUNT(*) as count FROM applications WHERE faculty IS NOT NULL AND faculty != '' GROUP BY faculty ORDER BY count DESC LIMIT 10");

// 16. Permohonan Mengikut Kategori
$appCategories = safeQuery($pdo, "SELECT category, COUNT(*) as count FROM applications WHERE category IS NOT NULL AND category != '' GROUP BY category ORDER BY count DESC");

// ============================================
//  ===== STATISTIK TAWARAN & LANTIKAN =====
// ============================================

// 17. Statistik Tawaran
$offerStats = safeFetch($pdo, "
    SELECT 
        COUNT(CASE WHEN status = 'selected' THEN 1 END) as total_selected,
        COUNT(CASE WHEN status = 'offer_accepted' THEN 1 END) as total_offer_accepted,
        COUNT(CASE WHEN status = 'submitted' THEN 1 END) as total_submitted,
        COUNT(CASE WHEN status = 'appointed' THEN 1 END) as total_appointed,
        COUNT(CASE WHEN status = 'accepted' THEN 1 END) as total_accepted,
        COUNT(CASE WHEN status = 'notinterested' THEN 1 END) as total_notinterested,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) as total_rejected,
        COUNT(CASE WHEN status = 'saved' THEN 1 END) as total_saved,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as total_pending
    FROM applications
");

// 18. Surat Lantikan
$letterStats = safeFetch($pdo, "
    SELECT 
        COUNT(CASE WHEN appointment_letter_generated = 1 THEN 1 END) as letters_generated,
        COUNT(CASE WHEN appointment_letter_generated = 0 AND status IN ('appointed', 'accepted') THEN 1 END) as letters_pending
    FROM applications
");

// ============================================
//  ===== STATISTIK KEHADIRAN =====
// ============================================

// 19. Statistik Kehadiran
$attendanceStats = safeFetch($pdo, "
    SELECT 
        COUNT(*) as total_logs,
        SUM(hours_worked) as total_hours,
        AVG(hours_worked) as avg_hours,
        COUNT(CASE WHEN approved = 1 THEN 1 END) as approved_logs,
        COUNT(CASE WHEN approved = 0 THEN 1 END) as pending_logs,
        SUM(CASE WHEN approved = 1 THEN hours_worked ELSE 0 END) as approved_hours
    FROM attendance_logs
");

// 20. Kehadiran Mengikut Bulan
$attendanceMonthly = safeQuery($pdo, "
    SELECT 
        DATE_FORMAT(date, '%Y-%m') as month,
        COUNT(*) as total_logs,
        SUM(hours_worked) as total_hours,
        COUNT(CASE WHEN approved = 1 THEN 1 END) as approved_logs
    FROM attendance_logs
    WHERE date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(date, '%Y-%m')
    ORDER BY month ASC
");

// 21. Kehadiran Mengikut Projek
$attendanceByProject = safeQuery($pdo, "
    SELECT 
        r.project_name,
        COUNT(al.id) as total_logs,
        SUM(al.hours_worked) as total_hours,
        COUNT(CASE WHEN al.approved = 1 THEN 1 END) as approved_logs
    FROM attendance_logs al
    JOIN applications a ON al.application_id = a.id
    JOIN requests r ON a.request_id = r.id
    GROUP BY r.id
    ORDER BY total_hours DESC
    LIMIT 5
");

// ============================================
//  ===== TREND BULANAN =====
// ============================================

// 22. Permohonan Projek Bulanan
$requestsMonthly = safeQuery($pdo, "
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as month,
        COUNT(*) as total_requests,
        COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected
    FROM requests
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month ASC
");

// 23. Permohonan Pelajar Bulanan
$appsMonthly = safeQuery($pdo, "
    SELECT 
        DATE_FORMAT(applied_at, '%Y-%m') as month,
        COUNT(*) as total_apps
    FROM applications
    WHERE applied_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(applied_at, '%Y-%m')
    ORDER BY month ASC
");

// ============================================
//  ===== STATISTIK PELAJAR AKTIF =====
// ============================================

// 24. Pelajar dengan Projek Aktif
$activeStudents = safeFetch($pdo, "
    SELECT COUNT(DISTINCT a.user_id) as active_students
    FROM applications a
    JOIN requests r ON a.request_id = r.id
    WHERE a.status IN ('appointed', 'accepted', 'offer_accepted', 'submitted')
    AND r.end_date >= CURDATE()
");

// 25. Pelajar yang Pernah Memohon
$totalApplicants = safeFetch($pdo, "SELECT COUNT(DISTINCT user_id) as total_applicants FROM applications");

// ============================================
//  ===== KADAR RESPON =====
// ============================================

// 26. Kadar Respon Tawaran
$responseStats = safeFetch($pdo, "
    SELECT 
        COUNT(CASE WHEN status = 'offer_accepted' THEN 1 END) as accepted,
        COUNT(CASE WHEN status = 'notinterested' THEN 1 END) as declined,
        COUNT(CASE WHEN status = 'selected' THEN 1 END) as pending_response
    FROM applications
    WHERE status IN ('selected', 'offer_accepted', 'notinterested')
");

// ============================================
//  ===== KUOTA ACHIEVEMENT =====
// ============================================

// 27. Projek Mengikut Pencapaian Kuota - DIPERMUDAHKAN
$quotaAchievement = [];
try {
    $stmt = $pdo->query("
        SELECT 
            CASE 
                WHEN appointed_count >= number_needed THEN 'Kuota Penuh'
                WHEN appointed_count > 0 THEN 'Sebahagian Terisi'
                ELSE 'Tiada Pelantikan'
            END as status,
            COUNT(*) as count
        FROM (
            SELECT 
                r.number_needed,
                COUNT(CASE WHEN a.status = 'appointed' THEN 1 END) as appointed_count
            FROM requests r
            LEFT JOIN applications a ON r.id = a.request_id
            WHERE r.status = 'approved'
            GROUP BY r.id
        ) as subquery
        GROUP BY status
    ");
    $quotaAchievement = $stmt->fetchAll();
} catch (Exception $e) {
    $quotaAchievement = [];
}

// ============================================
//  ===== STATISTIK STAF =====
// ============================================

// 28. Staff dengan Projek Terbanyak
$staffTop = safeQuery($pdo, "
    SELECT 
        u.name as staff_name,
        COUNT(r.id) as total_requests,
        COUNT(CASE WHEN r.status = 'approved' THEN 1 END) as approved_requests
    FROM users u
    LEFT JOIN requests r ON u.id = r.user_id
    WHERE u.role = 'staff'
    GROUP BY u.id
    ORDER BY total_requests DESC
    LIMIT 10
");

// 29. Staff Aktif
$activeStaff = safeFetch($pdo, "SELECT COUNT(DISTINCT user_id) as active_staff FROM requests");

// ============================================
//  ===== MULA PAPARAN =====
// ============================================
include '../includes/header.php';
?>

<!-- [CSS dan HTML sama seperti sebelumnya, tidak diubah] -->

<style>
/* ===== STATISTIK RESPONSIVE ===== */
.stats-container {
    max-width: 100%;
    overflow-x: hidden;
}
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 16px;
    margin-bottom: 28px;
}
.stats-grid .stat-item {
    background: #fff;
    border: 1px solid var(--gray-200);
    padding: 16px 14px;
    text-align: center;
    transition: box-shadow 0.15s;
}
.stats-grid .stat-item:hover {
    box-shadow: 0 2px 10px rgba(0,0,0,0.06);
}
.stats-grid .stat-item .number {
    font-size: 2rem;
    font-weight: 700;
    color: var(--primary);
    line-height: 1.2;
}
.stats-grid .stat-item .label {
    font-size: 0.75rem;
    color: var(--gray-600);
    margin-top: 4px;
}
.stats-grid .stat-item .sub-label {
    font-size: 0.65rem;
    color: var(--gray-500);
    margin-top: 2px;
}
.section-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 30px 0 16px 0;
    padding-bottom: 8px;
    border-bottom: 2px solid var(--primary);
}
.section-header h3 {
    margin: 0;
    font-size: 1.1rem;
    font-weight: 600;
    color: var(--primary);
}
.section-header .badge-count {
    background: var(--gray-200);
    padding: 2px 12px;
    font-size: 0.7rem;
    border-radius: 12px;
    color: var(--gray-700);
    font-weight: 600;
}
.two-col {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 20px;
}
@media (max-width: 768px) {
    .two-col {
        grid-template-columns: 1fr;
        gap: 14px;
    }
}
.stats-card {
    background: #fff;
    border: 1px solid var(--gray-200);
    padding: 16px 18px;
}
.stats-card h4 {
    margin: 0 0 12px 0;
    font-size: 0.9rem;
    font-weight: 600;
    color: var(--gray-800);
    border-bottom: 1px solid var(--gray-200);
    padding-bottom: 8px;
}
.mini-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.85rem;
}
.mini-table td {
    padding: 5px 4px;
    border-bottom: 1px solid var(--gray-100);
}
.mini-table td:first-child {
    font-weight: 500;
    color: var(--gray-700);
}
.mini-table td:last-child {
    text-align: right;
    font-weight: 600;
}
@media (max-width: 992px) {
    .stats-grid {
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 12px;
    }
    .stats-grid .stat-item .number {
        font-size: 1.6rem;
    }
}
@media (max-width: 576px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
        gap: 8px;
    }
    .stats-grid .stat-item {
        padding: 12px 8px;
    }
    .stats-grid .stat-item .number {
        font-size: 1.3rem;
    }
    .stats-grid .stat-item .label {
        font-size: 0.65rem;
    }
    .stats-card {
        padding: 12px 14px;
    }
    .stats-card h4 {
        font-size: 0.8rem;
    }
    .mini-table {
        font-size: 0.75rem;
    }
    .mini-table td {
        padding: 4px 2px;
    }
    .section-header h3 {
        font-size: 0.95rem;
    }
}
@media print {
    .no-print { display: none !important; }
}
</style>

<div class="stats-container">

<h2 style="margin-bottom:4px;">📊 Statistik Sistem</h2>
<p style="color:var(--gray-600); margin-top:0; margin-bottom:24px; font-size:0.9rem;">
    Data terkini sistem MySISWA@JoC – <?= date('d/m/Y H:i:s') ?>
</p>

<!-- ========================================== -->
<!--  KAD STATISTIK UTAMA                       -->
<!-- ========================================== -->
<div class="stats-grid">
    <div class="stat-item">
        <div class="number"><?= number_format($totalUsers) ?></div>
        <div class="label">Jumlah Pengguna</div>
    </div>
    <div class="stat-item">
        <div class="number"><?= number_format($totalRequests) ?></div>
        <div class="label">Jumlah Projek</div>
    </div>
    <div class="stat-item">
        <div class="number"><?= number_format($totalApps) ?></div>
        <div class="label">Jumlah Permohonan Pelajar</div>
    </div>
    <div class="stat-item">
        <div class="number"><?= number_format($offerStats['total_accepted'] ?? 0) ?></div>
        <div class="label">Pelajar Diterima</div>
        <div class="sub-label">Telah melengkapkan dokumen</div>
    </div>
    <div class="stat-item">
        <div class="number"><?= number_format($activeStudents['active_students'] ?? 0) ?></div>
        <div class="label">Pelajar Aktif</div>
        <div class="sub-label">Mempunyai projek aktif</div>
    </div>
    <div class="stat-item">
        <div class="number"><?= number_format($totalApplicants['total_applicants'] ?? 0) ?></div>
        <div class="label">Pelajar Pernah Mohon</div>
        <div class="sub-label">Unik (tidak kira status)</div>
    </div>
</div>

<!-- ========================================== -->
<!--  1. STATISTIK PENGGUNA                    -->
<!-- ========================================== -->
<div class="section-header">
    <h3>👤 Statistik Pengguna</h3>
    <span class="badge-count"><?= number_format($totalUsers) ?> pengguna</span>
</div>

<div class="two-col">

    <!-- Peranan -->
    <div class="stats-card">
        <h4>Pengguna Mengikut Peranan</h4>
        <table class="mini-table">
            <?php 
            $roleLabels = ['admin' => 'Admin', 'hq' => 'HQ', 'staff' => 'Staff', 'student' => 'Pelajar'];
            foreach ($userRoles as $r): 
                $pct = $totalUsers > 0 ? round(($r['count'] / $totalUsers) * 100, 1) : 0;
            ?>
            <tr>
                <td><?= $roleLabels[$r['role']] ?? ucfirst($r['role']) ?></td>
                <td><?= number_format($r['count']) ?> <span style="font-weight:400; color:var(--gray-500); font-size:0.75rem;">(<?= $pct ?>%)</span></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>

    <!-- Pelajar Mengikut Fakulti (Top 5) -->
    <div class="stats-card">
        <h4>Pelajar Mengikut Fakulti</h4>
        <?php if (count($studentFaculties) > 0): ?>
        <table class="mini-table">
            <?php 
            $totalStudents = array_sum(array_column($studentFaculties, 'count'));
            $displayFaculties = array_slice($studentFaculties, 0, 5);
            foreach ($displayFaculties as $f): 
                $pct = $totalStudents > 0 ? round(($f['count'] / $totalStudents) * 100, 1) : 0;
            ?>
            <tr>
                <td><?= htmlspecialchars($f['faculty'] ?: 'Tiada') ?></td>
                <td><?= number_format($f['count']) ?> <span style="font-weight:400; color:var(--gray-500); font-size:0.75rem;">(<?= $pct ?>%)</span></td>
            </tr>
            <?php endforeach; ?>
            <?php if (count($studentFaculties) > 5): ?>
            <tr><td colspan="2" style="font-style:italic;color:var(--gray-500);font-size:0.75rem;">+ <?= count($studentFaculties) - 5 ?> lagi</td></tr>
            <?php endif; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>
</div>

<div class="two-col">

    <!-- Pelajar Mengikut Tahun -->
    <div class="stats-card">
        <h4>Pelajar Mengikut Tahun Pengajian</h4>
        <?php if (count($studentYears) > 0): ?>
        <table class="mini-table">
            <?php foreach ($studentYears as $y): ?>
            <tr><td>Tahun <?= $y['year_of_study'] ?></td><td><?= number_format($y['count']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>

    <!-- Pelajar Mengikut Kategori -->
    <div class="stats-card">
        <h4>Pelajar Mengikut Kategori</h4>
        <?php if (count($studentCategories) > 0): ?>
        <table class="mini-table">
            <?php 
            $totalCat = array_sum(array_column($studentCategories, 'count'));
            foreach ($studentCategories as $c): 
                $pct = $totalCat > 0 ? round(($c['count'] / $totalCat) * 100, 1) : 0;
            ?>
            <tr>
                <td><?= htmlspecialchars($c['category'] ?: 'Tiada') ?></td>
                <td><?= number_format($c['count']) ?> <span style="font-weight:400; color:var(--gray-500); font-size:0.75rem;">(<?= $pct ?>%)</span></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>
</div>

<div class="two-col">

    <!-- Pelajar Mengikut PNGK Band -->
    <div class="stats-card">
        <h4>Pelajar Mengikut PNGK</h4>
        <?php if (count($studentPngkBands) > 0): ?>
        <table class="mini-table">
            <?php foreach ($studentPngkBands as $b): ?>
            <tr><td><?= htmlspecialchars($b['band']) ?></td><td><?= number_format($b['count']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>

    <!-- Staff Mengikut Fakulti -->
    <div class="stats-card">
        <h4>Staff Aktif Mengikut Fakulti</h4>
        <?php if (count($staffFaculties) > 0): ?>
        <table class="mini-table">
            <?php foreach ($staffFaculties as $f): ?>
            <tr><td><?= htmlspecialchars($f['faculty'] ?: 'Tiada') ?></td><td><?= number_format($f['count']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================== -->
<!--  2. STATISTIK PERMOHONAN PROJEK           -->
<!-- ========================================== -->
<div class="section-header">
    <h3>📋 Statistik Permohonan Projek</h3>
    <span class="badge-count"><?= number_format($totalRequests) ?> projek</span>
</div>

<div class="two-col">

    <!-- Status Projek -->
    <div class="stats-card">
        <h4>Status Kelulusan Projek</h4>
        <?php if (count($requestStatuses) > 0): ?>
        <table class="mini-table">
            <?php 
            $statusLabels = ['pending' => 'Menunggu', 'approved' => 'Diluluskan', 'rejected' => 'Ditolak'];
            foreach ($requestStatuses as $s): 
                $pct = $totalRequests > 0 ? round(($s['count'] / $totalRequests) * 100, 1) : 0;
            ?>
            <tr>
                <td><?= $statusLabels[$s['status']] ?? ucfirst($s['status']) ?></td>
                <td><?= number_format($s['count']) ?> <span style="font-weight:400; color:var(--gray-500); font-size:0.75rem;">(<?= $pct ?>%)</span></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>

    <!-- Projek Aktif vs Tamat -->
    <div class="stats-card">
        <h4>Status Projek (Aktif/Tamat)</h4>
        <?php if (count($projectActiveStatus) > 0): ?>
        <table class="mini-table">
            <?php foreach ($projectActiveStatus as $s): ?>
            <tr><td><?= $s['status'] ?></td><td><?= number_format($s['count']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
        <?php if ($quotaStats && $quotaStats['total_quota'] > 0): ?>
        <div style="margin-top:12px; padding-top:10px; border-top:1px solid var(--gray-200); font-size:0.85rem;">
            <div><strong>Kuota Projek:</strong></div>
            <div style="display:flex; gap:16px; flex-wrap:wrap; margin-top:4px;">
                <span>Purata: <strong><?= number_format($quotaStats['avg_quota'], 1) ?></strong> pelatih</span>
                <span>Maksimum: <strong><?= $quotaStats['max_quota'] ?></strong></span>
                <span>Minimum: <strong><?= $quotaStats['min_quota'] ?></strong></span>
                <span>Jumlah Kuota: <strong><?= number_format($quotaStats['total_quota']) ?></strong></span>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="two-col">

    <!-- Projek Mengikut Fakulti -->
    <div class="stats-card">
        <h4>Projek Mengikut Fakulti (Top 5)</h4>
        <?php if (count($requestFaculties) > 0): ?>
        <table class="mini-table">
            <?php foreach (array_slice($requestFaculties, 0, 5) as $f): ?>
            <tr><td><?= htmlspecialchars($f['faculty'] ?: 'Tiada') ?></td><td><?= number_format($f['count']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>

    <!-- Projek Mengikut Skop Kerja -->
    <div class="stats-card">
        <h4>Projek Mengikut Skop Kerja</h4>
        <?php if (count($requestScopes) > 0): ?>
        <table class="mini-table">
            <?php foreach (array_slice($requestScopes, 0, 5) as $s): ?>
            <tr><td><?= htmlspecialchars($s['scope'] ?: 'Tiada') ?></td><td><?= number_format($s['count']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>
</div>

<!-- Poster Statistik -->
<div class="two-col">
    <div class="stats-card">
        <h4>Poster Projek</h4>
        <?php if (count($posterStats) > 0): ?>
        <table class="mini-table">
            <?php foreach ($posterStats as $p): ?>
            <tr><td><?= $p['status'] ?></td><td><?= number_format($p['count']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>

    <!-- Kuota Projek Pencapaian -->
    <div class="stats-card">
        <h4>Pencapaian Kuota Projek</h4>
        <?php if (count($quotaAchievement) > 0): ?>
        <table class="mini-table">
            <?php foreach ($quotaAchievement as $q): ?>
            <tr><td><?= $q['status'] ?></td><td><?= number_format($q['count']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================== -->
<!--  3. STATISTIK PERMOHONAN PELAJAR          -->
<!-- ========================================== -->
<div class="section-header">
    <h3>👨‍🎓 Statistik Permohonan Pelajar</h3>
    <span class="badge-count"><?= number_format($totalApps) ?> permohonan</span>
</div>

<div class="two-col">

    <!-- Status Permohonan Pelajar -->
    <div class="stats-card">
        <h4>Status Permohonan Pelajar</h4>
        <?php if (count($appStatuses) > 0): ?>
        <table class="mini-table">
            <?php 
            $appStatusLabels = [
                'pending' => 'Baru Mohon', 'selected' => 'Terpilih', 'offer_accepted' => 'Terima Tawaran',
                'submitted' => 'Di JOC', 'appointed' => 'Dilantik', 'accepted' => 'Selesai',
                'rejected' => 'Ditolak', 'saved' => 'Simpanan', 'notinterested' => 'Tolak Tawaran'
            ];
            foreach ($appStatuses as $s): 
                $pct = $totalApps > 0 ? round(($s['count'] / $totalApps) * 100, 1) : 0;
            ?>
            <tr>
                <td><?= $appStatusLabels[$s['status']] ?? ucfirst($s['status']) ?></td>
                <td><?= number_format($s['count']) ?> <span style="font-weight:400; color:var(--gray-500); font-size:0.75rem;">(<?= $pct ?>%)</span></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>

    <!-- Permohonan Mengikut Fakulti -->
    <div class="stats-card">
        <h4>Permohonan Mengikut Fakulti (Top 5)</h4>
        <?php if (count($appFaculties) > 0): ?>
        <table class="mini-table">
            <?php foreach (array_slice($appFaculties, 0, 5) as $f): ?>
            <tr><td><?= htmlspecialchars($f['faculty'] ?: 'Tiada') ?></td><td><?= number_format($f['count']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>
</div>

<div class="two-col">

    <!-- Permohonan Mengikut Kategori -->
    <div class="stats-card">
        <h4>Permohonan Mengikut Kategori</h4>
        <?php if (count($appCategories) > 0): ?>
        <table class="mini-table">
            <?php foreach ($appCategories as $c): ?>
            <tr><td><?= htmlspecialchars($c['category'] ?: 'Tiada') ?></td><td><?= number_format($c['count']) ?></td></tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>

    <!-- Top Projek -->
    <div class="stats-card">
        <h4>Projek Paling Popular (Top 5)</h4>
        <?php if (count($topProjects) > 0): ?>
        <table class="mini-table">
            <?php foreach (array_slice($topProjects, 0, 5) as $p): ?>
            <tr><td><?= htmlspecialchars($p['project_name'] ?: 'Tiada') ?></td><td><?= number_format($p['count']) ?> pemohon</td></tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================== -->
<!--  4. STATISTIK TAWARAN & LANTIKAN         -->
<!-- ========================================== -->
<div class="section-header">
    <h3>📨 Statistik Tawaran & Lantikan</h3>
    <span class="badge-count"><?= number_format(($offerStats['total_accepted'] ?? 0) + ($offerStats['total_appointed'] ?? 0) + ($offerStats['total_submitted'] ?? 0)) ?> dilantik/dihantar</span>
</div>

<div class="two-col">

    <!-- Ringkasan Tawaran -->
    <div class="stats-card">
        <h4>Ringkasan Tawaran</h4>
        <table class="mini-table">
            <tr><td>Dipilih (Menunggu Respon)</td><td><?= number_format($offerStats['total_selected'] ?? 0) ?></td></tr>
            <tr><td>Terima Tawaran (Menunggu JOC)</td><td><?= number_format($offerStats['total_offer_accepted'] ?? 0) ?></td></tr>
            <tr><td>Dihantar ke JOC</td><td><?= number_format($offerStats['total_submitted'] ?? 0) ?></td></tr>
            <tr><td>Dilantik oleh JOC</td><td><?= number_format($offerStats['total_appointed'] ?? 0) ?></td></tr>
            <tr><td><strong>Selesai (Lengkap Dokumen)</strong></td><td><strong><?= number_format($offerStats['total_accepted'] ?? 0) ?></strong></td></tr>
            <tr><td>Simpanan</td><td><?= number_format($offerStats['total_saved'] ?? 0) ?></td></tr>
            <tr><td>Tolak Tawaran</td><td><?= number_format($offerStats['total_notinterested'] ?? 0) ?></td></tr>
            <tr><td>Baru Mohon</td><td><?= number_format($offerStats['total_pending'] ?? 0) ?></td></tr>
            <tr><td>Ditolak</td><td><?= number_format($offerStats['total_rejected'] ?? 0) ?></td></tr>
        </table>
    </div>

    <!-- Surat Lantikan & Kadar Respon -->
    <div class="stats-card">
        <h4>Surat Lantikan & Kadar Respon</h4>
        <table class="mini-table">
            <tr><td>Surat Lantikan Dijana</td><td><?= number_format($letterStats['letters_generated'] ?? 0) ?></td></tr>
            <tr><td>Menunggu Surat Lantikan</td><td><?= number_format($letterStats['letters_pending'] ?? 0) ?></td></tr>
        </table>
        <?php 
        $totalResponse = ($responseStats['accepted'] ?? 0) + ($responseStats['declined'] ?? 0) + ($responseStats['pending_response'] ?? 0);
        if ($totalResponse > 0):
            $acceptRate = round(($responseStats['accepted'] / $totalResponse) * 100, 1);
            $declineRate = round(($responseStats['declined'] / $totalResponse) * 100, 1);
        ?>
        <div style="margin-top:12px; padding-top:10px; border-top:1px solid var(--gray-200);">
            <div style="font-weight:600;font-size:0.85rem;">Kadar Respon Tawaran</div>
            <div style="display:flex; gap:12px; flex-wrap:wrap; margin-top:4px; font-size:0.85rem;">
                <span>✅ Terima: <strong><?= $acceptRate ?>%</strong> (<?= number_format($responseStats['accepted']) ?>)</span>
                <span>❌ Tolak: <strong><?= $declineRate ?>%</strong> (<?= number_format($responseStats['declined']) ?>)</span>
                <span>⏳ Menunggu: <strong><?= number_format($responseStats['pending_response']) ?></strong></span>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================== -->
<!--  5. STATISTIK KEHADIRAN                   -->
<!-- ========================================== -->
<div class="section-header">
    <h3>⏰ Statistik Kehadiran</h3>
    <span class="badge-count"><?= number_format($attendanceStats['total_logs'] ?? 0) ?> log</span>
</div>

<div class="two-col">

    <!-- Ringkasan Kehadiran -->
    <div class="stats-card">
        <h4>Ringkasan Kehadiran</h4>
        <?php if ($attendanceStats && $attendanceStats['total_logs'] > 0): ?>
        <table class="mini-table">
            <tr><td>Jumlah Log Kehadiran</td><td><?= number_format($attendanceStats['total_logs']) ?></td></tr>
            <tr><td>Jumlah Jam Bekerja</td><td><strong><?= number_format($attendanceStats['total_hours'], 2) ?></strong></td></tr>
            <tr><td>Purata Jam / Log</td><td><?= number_format($attendanceStats['avg_hours'], 2) ?></td></tr>
            <tr><td>Log Diluluskan</td><td><?= number_format($attendanceStats['approved_logs']) ?></td></tr>
            <tr><td>Log Menunggu Kelulusan</td><td><?= number_format($attendanceStats['pending_logs']) ?></td></tr>
            <tr><td>Jam Diluluskan</td><td><?= number_format($attendanceStats['approved_hours'], 2) ?></td></tr>
            <tr><td>Kadar Kelulusan</td><td><?= round(($attendanceStats['approved_logs'] / $attendanceStats['total_logs']) * 100, 1) ?>%</td></tr>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data kehadiran.</p>
        <?php endif; ?>
    </div>

    <!-- Kehadiran Mengikut Bulan -->
    <div class="stats-card">
        <h4>Kehadiran 6 Bulan Terkini</h4>
        <?php if (count($attendanceMonthly) > 0): ?>
        <table class="mini-table">
            <?php foreach ($attendanceMonthly as $m): ?>
            <tr>
                <td><?= date('M Y', strtotime($m['month'] . '-01')) ?></td>
                <td><?= number_format($m['total_logs']) ?> log <span style="font-weight:400; color:var(--gray-500); font-size:0.75rem;">(<?= number_format($m['total_hours'], 1) ?> jam)</span></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>
</div>

<div class="two-col">

    <!-- Kehadiran Mengikut Projek -->
    <div class="stats-card">
        <h4>Kehadiran Mengikut Projek (Top 5)</h4>
        <?php if (count($attendanceByProject) > 0): ?>
        <table class="mini-table">
            <?php foreach ($attendanceByProject as $p): ?>
            <tr>
                <td><?= htmlspecialchars($p['project_name'] ?: 'Tiada') ?></td>
                <td><?= number_format($p['total_logs']) ?> log <span style="font-weight:400; color:var(--gray-500); font-size:0.75rem;">(<?= number_format($p['total_hours'], 1) ?> jam)</span></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>

    <!-- Statistik Staff -->
    <div class="stats-card">
        <h4>Statistik Staff</h4>
        <?php if ($activeStaff && $activeStaff['active_staff'] > 0): ?>
        <table class="mini-table">
            <tr><td>Staff Aktif (Pernah Mohon)</td><td><?= number_format($activeStaff['active_staff']) ?></td></tr>
            <tr><td>Staff dengan Projek Terbanyak</td><td></td></tr>
            <?php foreach (array_slice($staffTop, 0, 3) as $s): ?>
            <tr><td style="padding-left:12px;font-weight:400;"><?= htmlspecialchars($s['staff_name'] ?: 'Tiada') ?></td><td><?= number_format($s['total_requests']) ?> projek</td></tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================== -->
<!--  6. STATISTIK MASA (TREND)                -->
<!-- ========================================== -->
<div class="section-header">
    <h3>📈 Trend Bulanan (6 Bulan Terkini)</h3>
    <span class="badge-count">Perkembangan sistem</span>
</div>

<div class="two-col">

    <!-- Permohonan Projek Bulanan -->
    <div class="stats-card">
        <h4>Permohonan Projek Mengikut Bulan</h4>
        <?php if (count($requestsMonthly) > 0): ?>
        <table class="mini-table">
            <tr style="font-weight:600;border-bottom:2px solid var(--gray-300);">
                <td>Bulan</td><td>Jumlah</td><td>✅ Lulus</td><td>⏳ Tunggu</td><td>❌ Tolak</td>
            </tr>
            <?php foreach ($requestsMonthly as $m): ?>
            <tr>
                <td><?= date('M Y', strtotime($m['month'] . '-01')) ?></td>
                <td><?= number_format($m['total_requests']) ?></td>
                <td style="color:var(--success);"><?= number_format($m['approved']) ?></td>
                <td style="color:var(--warning);"><?= number_format($m['pending']) ?></td>
                <td style="color:var(--danger);"><?= number_format($m['rejected']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>

    <!-- Permohonan Pelajar Bulanan -->
    <div class="stats-card">
        <h4>Permohonan Pelajar Mengikut Bulan</h4>
        <?php if (count($appsMonthly) > 0): ?>
        <table class="mini-table">
            <tr style="font-weight:600;border-bottom:2px solid var(--gray-300);">
                <td>Bulan</td><td>Jumlah Permohonan</td>
            </tr>
            <?php foreach ($appsMonthly as $m): ?>
            <tr>
                <td><?= date('M Y', strtotime($m['month'] . '-01')) ?></td>
                <td><?= number_format($m['total_apps']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p style="color:var(--gray-500);font-size:0.85rem;">Tiada data.</p>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================== -->
<!--  FOOTER                                   -->
<!-- ========================================== -->
<div style="text-align:center; margin-top:30px; padding-top:16px; border-top:1px solid var(--gray-200);">
    <a href="<?= BASE_URL ?>dashboard.php" class="btn btn-secondary">Kembali ke Dashboard</a>
</div>

</div>

<?php include '../includes/footer.php'; ?>