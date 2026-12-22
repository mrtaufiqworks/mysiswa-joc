<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once 'includes/config.php';
if (!isLoggedIn()) redirect('login.php');

$showContactPopup = false;
if (isset($_SESSION['show_contact_popup']) && $_SESSION['show_contact_popup'] === true) {
    $showContactPopup = true;
    unset($_SESSION['show_contact_popup']);
}

$stats = [];
// ============================================
//  🔥 PERUBAHAN: Takrifkan $blockJobs DI SINI
// ============================================
$blockJobs = false;
$blockApp = null;

if (isStaff()) {
    $userId = $_SESSION['user_id'];
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE user_id = ?");
    $stmt->execute([$userId]);
    $stats['total_requests'] = $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM applications a JOIN requests r ON a.request_id = r.id WHERE r.user_id = ? AND a.status = 'submitted'");
    $stmt->execute([$userId]);
    $stats['submitted'] = $stmt->fetchColumn();
} else if (isAdmin()) {
    $stmt = $pdo->query("SELECT COUNT(*) FROM requests WHERE status = 'pending'");
    $stats['pending'] = $stmt->fetchColumn();

    $stmt = $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'submitted'");
    $stats['submitted'] = $stmt->fetchColumn();
} else if (isHQ()) {
    $stmt = $pdo->query("SELECT COUNT(*) FROM requests WHERE status = 'approved'");
    $stats['approved_requests'] = $stmt->fetchColumn();
    
    $stmt = $pdo->query("SELECT COUNT(*) FROM applications a JOIN requests r ON a.request_id = r.id WHERE r.status = 'approved' AND a.status = 'submitted'");
    $stats['submitted'] = $stmt->fetchColumn();
} else if (isStudent()) {
    $userId = $_SESSION['user_id'];
    // Kira permohonan aktif (kecuali rejected, cancelled, notinterested)
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE user_id = ? AND status NOT IN ('rejected', 'cancelled', 'notinterested')");
    $stmt->execute([$userId]);
    $stats['applied'] = $stmt->fetchColumn();
}

include 'includes/header.php';

// ============================================
//  SEMAK PROFIL PELAJAR - JIKA TIDAK LENGKAP, REDIRECT
// ============================================
$timelineApp = null; // 🔥 TAKRIFKAN DI SINI UNTUK ELAK RALAT

if (isStudent()) {
    $stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmtUser->execute([$_SESSION['user_id']]);
    $user = $stmtUser->fetch();
    
    $user['email'] = !empty($user['email']) ? decryptData($user['email']) : '';
    $user['phone'] = !empty($user['phone']) ? decryptData($user['phone']) : '';
    $user['ic'] = !empty($user['ic']) ? decryptData($user['ic']) : '';
    $user['bank_account'] = !empty($user['bank_account']) ? decryptData($user['bank_account']) : '';
    
    $requiredFields = ['name', 'matric', 'ic', 'phone', 'email', 'semester', 'year_of_study', 'pngk', 'faculty', 'category', 'bank_name', 'bank_account'];
    $incomplete = false;
    foreach ($requiredFields as $f) {
        if (empty($user[$f])) {
            $incomplete = true;
            break;
        }
    }
    
    if ($incomplete) {
        $_SESSION['warning_message'] = "⚠️ Sila lengkapkan profil anda sebelum menggunakan sistem.";
        redirect('profile_update.php');
    }
    
    // ============================================
    //  🔥 TAMBAHAN: AUTO-CANCEL expired applications (start_date passed)
    //  Membersihkan permohonan 'pending', 'saved', 'selected' 
    //  yang projeknya sudah bermula (start_date < CURDATE())
    // ============================================
    /*$stmtCleanup = $pdo->prepare("
        UPDATE applications a
        JOIN requests r ON a.request_id = r.id
        SET a.status = 'cancelled'
        WHERE a.user_id = ? 
        AND a.status IN ('pending', 'saved', 'selected')
        AND r.start_date < CURDATE()
    ");
    $stmtCleanup->execute([$_SESSION['user_id']]);
    $cleaned = $stmtCleanup->rowCount();
    if ($cleaned > 0) {
        echo '<div class="info">🧹 ' . $cleaned . ' permohonan yang telah tamat tempoh (projek sudah bermula) telah dibatalkan secara automatik.</div>';
    }*/

    // ============================================
    //  DAPATKAN PERMOHONAN AKTIF TERBARU UNTUK PAPARAN TIMELINE
    // ============================================
    $stmtTimeline = $pdo->prepare("
        SELECT a.status, r.project_name, r.start_date, r.end_date
        FROM applications a
        JOIN requests r ON a.request_id = r.id
        WHERE a.user_id = ? 
        AND a.status IN ('pending', 'selected', 'submitted', 'appointed', 'accepted', 'saved')
        ORDER BY a.id DESC
        LIMIT 1
    ");
    $stmtTimeline->execute([$_SESSION['user_id']]);
    $timelineApp = $stmtTimeline->fetch();
}
?>

<h2 style="margin-bottom: 20px">Selamat Datang, <?php echo htmlspecialchars($_SESSION['name']); ?></h2>

<?php if (isset($_SESSION['success_message'])): ?>
    <div class="success"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
<?php endif; ?>
<?php if (isset($_SESSION['error_message'])): ?>
    <div class="error"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
<?php endif; ?>
<?php if (isset($_SESSION['info_message'])): ?>
    <div class="info"><?php echo $_SESSION['info_message']; unset($_SESSION['info_message']); ?></div>
<?php endif; ?>

<div class="dashboard-stats" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:20px; margin-bottom:30px;">
    <?php foreach ($stats as $key => $val): 
        $labels = [
            'total_requests' => 'Jumlah Permohonan Anda',
            'pending' => 'Menunggu Kelulusan',
            'submitted' => 'Calon Dihantar ke JOC',
            'applied' => 'Jawatan Dipohon',
            'approved_requests' => 'Projek Aktif'
        ];
    ?>
    <div class="stat-card" style="background:#fff; padding:20px; box-shadow:0 2px 5px rgba(0,0,0,0.1); text-align:center;">
        <h3 style="margin:0; font-size:2rem; color:var(--primary);"><?php echo $val; ?></h3>
        <p style="margin:5px 0 0; color:var(--gray-600);"><?php echo isset($labels[$key]) ? $labels[$key] : $key; ?></p>
    </div>
    <?php endforeach; ?>
</div>

<!-- ============================================ -->
<!--  📌 TIMELINE STATUS PERMOHONAN (UNTUK PELAJAR) -->
<!-- ============================================ -->
<?php if ($timelineApp): 
    $currentPhase = getStudentPhase($timelineApp['status']);
    $phaseLabel = getPhaseLabel($currentPhase);
?>
<!--<div style="margin: 20px 0 30px 0; background: #fff; border: 1px solid var(--gray-200); padding: 20px;">
    <h4 style="margin-top: 0;">📌 Status Permohonan Anda</h4>
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
        <?php 
        $steps = [
            1 => ['label' => '📝 Mohon', 'color' => 'var(--gray-400)'],
            2 => ['label' => '📩 Tawaran', 'color' => 'var(--gray-400)'],
            3 => ['label' => '📤 JOC', 'color' => 'var(--gray-400)'],
            4 => ['label' => '✅ Lantik', 'color' => 'var(--gray-400)'],
            5 => ['label' => '⏰ Hadir', 'color' => 'var(--gray-400)']
        ];
        foreach ($steps as $step => $info):
            $isActive = ($step == $currentPhase);
            $isCompleted = ($step < $currentPhase);
            $bgColor = $isCompleted ? 'var(--success)' : ($isActive ? 'var(--primary)' : 'var(--gray-200)');
            $textColor = ($isActive || $isCompleted) ? '#fff' : 'var(--gray-600)';
        ?>
        <div style="display: flex; align-items: center; gap: 8px;">
            <div style="background: <?= $bgColor ?>; color: <?= $textColor ?>; padding: 8px 14px; border-radius: 20px; font-weight: <?= $isActive ? 'bold' : 'normal' ?>;">
                <?= $info['label'] ?>
            </div>
            <?php if ($step < 5): ?>
                <span style="color: var(--gray-300);">→</span>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <p style="margin-top: 10px; font-size: 0.9rem; color: var(--gray-600);">
        <strong>Projek:</strong> <?= htmlspecialchars($timelineApp['project_name']) ?> &nbsp;|&nbsp; 
        <strong>Fasa Semasa:</strong> <?= $phaseLabel ?>
    </p>
</div>-->
<?php endif; ?>

<!-- ============================================ -->
<!--  📢 ANNOUNCEMENT / PENGUMUMAN (SLIDESHOW)    -->
<!--  Satu frame, papar bergilir-gilir            -->
<!-- ============================================ -->
<?php
$stmtAnn = $pdo->prepare("SELECT * FROM announcements WHERE is_active = 1 ORDER BY created_at DESC");
$stmtAnn->execute();
$announcements = $stmtAnn->fetchAll();
$totalSlides = count($announcements);
?>

<?php if ($totalSlides > 0): ?>
<div style="margin: 30px 0 25px 0; position: relative; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.12); background: #fff; border: 1px solid var(--gray-200);">
    
    <!-- SLIDES CONTAINER -->
    <div id="announcementSlides" style="position: relative; width: 100%; min-height: 200px;">
        
        <?php foreach ($announcements as $index => $ann): ?>
            <div class="announcement-slide" data-index="<?= $index ?>" 
                 style="display: <?= $index === 0 ? 'block' : 'none' ?>; width: 100%;">
                
                <?php if ($ann['image_file']): ?>
                    <!-- Gambar penuh -->
                    <div style="width: 100%; max-height: 500px; overflow: hidden; position: relative;">
                        <img src="<?= BASE_URL ?>uploads/announcements/<?= $ann['image_file'] ?>" 
                             alt="<?= htmlspecialchars($ann['title']) ?>"
                             style="width: 100%; height: auto; max-height: 500px; object-fit: contain; display: block; background: #f0f4f8;">
                        
                        <!-- Overlay teks di bawah gambar -->
                        <div style="position: absolute; bottom: 0; left: 0; right: 0; padding: 30px 25px 25px 25px; 
                                    background: linear-gradient(to top, rgba(0,0,0,0.7) 0%, rgba(0,0,0,0) 100%);">
                            <h2 style="margin: 0 0 5px 0; font-size: 1.5rem; color: #fff; text-shadow: 0 2px 8px rgba(0,0,0,0.3);">
                                <?= htmlspecialchars($ann['title']) ?>
                            </h2>
                            <?php if ($ann['message']): ?>
                                <p style="margin: 0; font-size: 1rem; color: rgba(255,255,255,0.9); text-shadow: 0 1px 4px rgba(0,0,0,0.3);">
                                    <?= nl2br(htmlspecialchars($ann['message'])) ?>
                                </p>
                            <?php endif; ?>
                            <div style="margin-top: 8px; font-size: 0.75rem; color: rgba(255,255,255,0.6);">
                                <?= date('d/m/Y', strtotime($ann['created_at'])) ?>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Tiada gambar – guna background warna -->
                    <div style="padding: 40px 30px; min-height: 200px; background: linear-gradient(135deg, var(--primary), #0b2a4a); color: #fff; display: flex; flex-direction: column; justify-content: center;">
                        <h2 style="margin: 0 0 8px 0; font-size: 1.8rem;"><?= htmlspecialchars($ann['title']) ?></h2>
                        <?php if ($ann['message']): ?>
                            <p style="margin: 0; font-size: 1.1rem; opacity: 0.9;"><?= nl2br(htmlspecialchars($ann['message'])) ?></p>
                        <?php endif; ?>
                        <div style="margin-top: 10px; font-size: 0.8rem; opacity: 0.6;">
                            <?= date('d/m/Y', strtotime($ann['created_at'])) ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        
        <!-- BUTANG NAVIGASI (KIRI/KANAN) -->
        <?php if ($totalSlides > 1): ?>
        <button onclick="changeSlide(-1)" 
                style="position: absolute; top: 50%; left: 15px; transform: translateY(-50%); background: rgba(0,0,0,0.4); color: #fff; border: none; border-radius: 50%; width: 40px; height: 40px; font-size: 1.5rem; cursor: pointer; z-index: 10; transition: background 0.3s;"
                onmouseover="this.style.background='rgba(0,0,0,0.7)'" 
                onmouseout="this.style.background='rgba(0,0,0,0.4)'">
            ❮
        </button>
        <button onclick="changeSlide(1)" 
                style="position: absolute; top: 50%; right: 15px; transform: translateY(-50%); background: rgba(0,0,0,0.4); color: #fff; border: none; border-radius: 50%; width: 40px; height: 40px; font-size: 1.5rem; cursor: pointer; z-index: 10; transition: background 0.3s;"
                onmouseover="this.style.background='rgba(0,0,0,0.7)'" 
                onmouseout="this.style.background='rgba(0,0,0,0.4)'">
            ❯
        </button>
        <?php endif; ?>
        
        <!-- INDICATOR DOTS -->
        <?php if ($totalSlides > 1): ?>
        <div style="position: absolute; bottom: 15px; left: 50%; transform: translateX(-50%); display: flex; gap: 8px; z-index: 10; background: rgba(0,0,0,0.3); padding: 6px 12px; border-radius: 20px;">
            <?php for ($i = 0; $i < $totalSlides; $i++): ?>
                <span class="dot" data-index="<?= $i ?>" 
                      style="display: inline-block; width: 12px; height: 12px; border-radius: 50%; background: <?= $i === 0 ? '#fff' : 'rgba(255,255,255,0.5)'; ?>; cursor: pointer; transition: background 0.3s;"
                      onclick="goToSlide(<?= $i ?>)"></span>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
        
    </div>
</div>

<script>
let currentSlide = 0;
const totalSlides = <?= $totalSlides ?>;
let slideInterval;

function showSlide(index) {
    // Sembunyi semua slide
    document.querySelectorAll('.announcement-slide').forEach(el => el.style.display = 'none');
    // Tunjuk slide yang dipilih
    const slides = document.querySelectorAll('.announcement-slide');
    if (slides.length === 0) return;
    if (index < 0) index = totalSlides - 1;
    if (index >= totalSlides) index = 0;
    currentSlide = index;
    slides[index].style.display = 'block';
    
    // Kemas kini dots
    document.querySelectorAll('.dot').forEach((dot, i) => {
        dot.style.background = i === currentSlide ? '#fff' : 'rgba(255,255,255,0.5)';
    });
}

function changeSlide(direction) {
    showSlide(currentSlide + direction);
    resetInterval();
}

function goToSlide(index) {
    showSlide(index);
    resetInterval();
}

function resetInterval() {
    if (slideInterval) {
        clearInterval(slideInterval);
        slideInterval = null;
    }
    // Auto play setiap 5 saat
    if (totalSlides > 1) {
        slideInterval = setInterval(() => {
            showSlide(currentSlide + 1);
        }, 5000);
    }
}

// Mulakan slideshow
document.addEventListener('DOMContentLoaded', function() {
    if (totalSlides > 1) {
        slideInterval = setInterval(() => {
            showSlide(currentSlide + 1);
        }, 5000);
    }
});

// Berhenti auto play bila hover
document.getElementById('announcementSlides')?.addEventListener('mouseenter', function() {
    if (slideInterval) {
        clearInterval(slideInterval);
        slideInterval = null;
    }
});

document.getElementById('announcementSlides')?.addEventListener('mouseleave', function() {
    if (totalSlides > 1 && !slideInterval) {
        slideInterval = setInterval(() => {
            showSlide(currentSlide + 1);
        }, 5000);
    }
});
</script>

<?php else: ?>
    <!-- Tiada announcement -->
    <div style="margin: 30px 0 20px 0; padding: 25px 20px; background: var(--gray-50); border-radius: 12px; text-align: center; border: 1px solid var(--gray-200);">
        <span style="font-size: 2.5rem; display: block; margin-bottom: 8px;">📢</span>
        <p style="margin: 0; color: var(--gray-500); font-size:0.95rem;">Tiada pengumuman buat masa ini.</p>
    </div>
<?php endif; ?>
<!-- ============================================ -->

<?php if (isStudent()): ?>

    <?php 
    // ============================================
    //  KAD PROJEK AKTIF UTAMA
    // ============================================
    // Cari projek yang paling aktif (prioritise appointed/accepted)
    $stmtMainProject = $pdo->prepare("
        SELECT a.id, a.status, r.project_name, r.start_date, r.end_date, r.attendance_closed
        FROM applications a
        JOIN requests r ON a.request_id = r.id
        WHERE a.user_id = ? 
        AND a.status IN ('submitted', 'appointed', 'accepted')
        AND r.end_date >= CURDATE()
        ORDER BY r.end_date ASC
        LIMIT 1
    ");
    $stmtMainProject->execute([$_SESSION['user_id']]);
    $mainProject = $stmtMainProject->fetch();
    ?>

    <?php if ($mainProject): 
        $daysLeft = ceil((strtotime($mainProject['end_date']) - time()) / 86400);
        $today = date('Y-m-d');
        $canClock = ($today >= $mainProject['start_date'] && $today <= $mainProject['end_date'] && $mainProject['attendance_closed'] == 0);
    ?>
    <div style="background: linear-gradient(135deg, var(--primary), #0b2a4a); color: #fff; border-radius: 12px; padding: 25px 30px; margin: 20px 0 30px 0; box-shadow: 0 4px 20px rgba(0,0,0,0.15);">
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 15px;">
            <div>
                <h3 style="margin: 0 0 5px 0; font-size: 1.3rem;">⏰ Projek Aktif Anda</h3>
                <p style="margin: 0; font-size: 1.1rem; font-weight: 600;"><?= htmlspecialchars($mainProject['project_name']) ?></p>
                <p style="margin: 5px 0 0 0; opacity: 0.8; font-size: 0.9rem;">
                    <?= date('d/m/Y', strtotime($mainProject['start_date'])) ?> → <?= date('d/m/Y', strtotime($mainProject['end_date'])) ?>
                    <span style="margin-left: 15px; background: <?= $daysLeft <= 3 ? 'var(--danger)' : 'var(--success)' ?>; padding: 2px 12px; border-radius: 20px; font-size: 0.8rem; font-weight: 600;">
                        <?= $daysLeft > 0 ? $daysLeft . ' hari lagi' : 'Tamat hari ini' ?>
                    </span>
                </p>
            </div>
            <div>
                <?php if ($canClock): ?>
                    <a href="<?= BASE_URL ?>clock.php?id=<?= $mainProject['id'] ?>" class="btn btn-warning" style="padding: 12px 30px; font-size: 1rem; background: #f4c542; color: #000; font-weight: 700;">
                        📋 Rekod Kehadiran
                    </a>
                <?php elseif ($mainProject['attendance_closed'] == 1): ?>
                    <span class="btn" style="background: var(--gray-500); cursor: not-allowed; opacity: 0.7; padding: 12px 30px;">🔒 Clock In Ditutup</span>
                <?php else: ?>
                    <span class="btn" style="background: var(--gray-500); cursor: not-allowed; opacity: 0.7; padding: 12px 30px;">⏳ Belum dalam tempoh lantikan</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ======================================================== -->
    <!-- 1. SEMAK PERMOHONAN AKTIF (TERUS DARI DATABASE)         -->
    <!--    🔥 SEKARANG SEMAK TARIKH TAMAT JUGA                 -->
    <!-- ======================================================== -->
    <?php
    // 🔥 PERUBAHAN: Panggil reviveCancelledApplications() untuk hidupkan semula yang 'cancelled'
    $revived = reviveCancelledApplications($pdo, $_SESSION['user_id']);
    if ($revived > 0) {
        echo '<div class="info">🔔 ' . $revived . ' permohonan yang dibatalkan telah dihidupkan semula kerana projek masih aktif.</div>';
    }

    // Query: Semak sama ada pelajar ada permohonan dengan status aktif DAN projek belum tamat
    $stmtCheck = $pdo->prepare("
        SELECT a.id, a.status, r.project_name, r.end_date
        FROM applications a
        JOIN requests r ON a.request_id = r.id
        WHERE a.user_id = ? 
        AND a.status IN ('offer_accepted', 'submitted', 'appointed', 'accepted')
        AND r.end_date >= CURDATE()  -- 🔥 TAMBAH: Hanya projek yang belum tamat
        LIMIT 1
    ");
    $stmtCheck->execute([$_SESSION['user_id']]);
    $blockApp = $stmtCheck->fetch();
    
    // Jika ada projek aktif (belum tamat), block = true
    $blockJobs = ($blockApp !== false);
    ?>

    <!-- ======================================================== -->
    <!-- 1A. BUTTON CLOCK IN (jika ada projek accepted & aktif)   -->
    <!-- ======================================================== -->
    <?php
    // Cari projek accepted yang aktif dan attendance terbuka
    $stmtClock = $pdo->prepare("
        SELECT a.id, r.project_name, r.start_date, r.end_date
        FROM applications a
        JOIN requests r ON a.request_id = r.id
        WHERE a.user_id = ? 
        AND a.status = 'accepted'
        AND r.end_date >= CURDATE()
        AND r.attendance_closed = 0
        LIMIT 1
    ");
    $stmtClock->execute([$_SESSION['user_id']]);
    $clockApp = $stmtClock->fetch();
    
    if ($clockApp):
    ?>
        <div class="card" style="border-left:5px solid var(--success); background:#e8f5e9; margin-bottom:20px; text-align:center; padding:15px 20px;">
            <p style="margin:0 0 10px 0; font-size:1.1rem;">
                <strong>⏰ Rekod Kehadiran</strong> – Projek: <?php echo htmlspecialchars($clockApp['project_name']); ?>
            </p>
            <a href="<?php echo BASE_URL; ?>clock.php?id=<?php echo $clockApp['id']; ?>" class="btn btn-warning" style="padding:12px 40px; font-size:1.1rem;">
                📋 Klik di sini untuk rekod kehadiran
            </a>
        </div>
    <?php endif; ?>

    <!-- ======================================================== -->
    <!-- 1B. PROJEK AKTIF (SEMUA STATUS AKTIF)                   -->
    <!--    🔥 SEKARANG HANYA PAPAR PROJEK YANG BELUM TAMAT      -->
    <!-- ======================================================== -->
    <!--<div class="card" style="border-left: 5px solid var(--primary); margin-bottom: 30px; background: #f8f9ff; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.06);">
        <h3 style="margin-top: 0; display: flex; align-items: center; gap: 10px;">
            <span style="font-size: 1.8rem;">⏰</span> 
            Projek Aktif
        </h3>
        
        <?php
        // Dapatkan SEMUA permohonan aktif yang BELUM TAMAT untuk paparan
        $stmtActive = $pdo->prepare("
            SELECT a.*, r.project_name, r.end_date, r.attendance_closed, r.start_date
            FROM applications a 
            JOIN requests r ON a.request_id = r.id 
            WHERE a.user_id = ? 
            AND a.status IN ('offer_accepted', 'submitted', 'appointed', 'accepted')
            AND r.end_date >= CURDATE()  -- 🔥 TAMBAH: Hanya projek yang belum tamat
            ORDER BY r.end_date ASC
        ");
        $stmtActive->execute([$_SESSION['user_id']]);
        $activeApps = $stmtActive->fetchAll();
        ?>
        
        <?php if (count($activeApps) > 0): ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Projek</th>
                            <th>Tarikh Mula</th>
                            <th>Tarikh Tamat</th>
                            <th>Status Semasa</th>
                            <th>Tindakan / Makluman</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($activeApps as $app): 
                        $isActive = strtotime($app['end_date']) >= strtotime(date('Y-m-d'));
                        $statusLabel = getAppStatusLabel($app['status']);
                        $statusBadge = $app['status'];
                        
                        $actionMessage = '';
                        if ($app['status'] == 'offer_accepted') {
                            $actionMessage = '⏳ Dalam proses menunggu surat lantikan';
                        } elseif ($app['status'] == 'submitted') {
                            $actionMessage = '📤 Telah dihantar ke JoC. Surat lantikan akan dikeluarkan';
                        } elseif ($app['status'] == 'accepted') {
                            $actionMessage = '📩 Berjaya Ditawarkan';
                        } elseif ($app['status'] == 'appointed') {
                            if ($isActive && $app['attendance_closed'] != 1) {
                                // 🔥 SEMAK TARIKH SEMASA DALAM TEMPOH PROJEK
                                $today = date('Y-m-d');
                                if ($today >= $app['start_date'] && $today <= $app['end_date']) {
                                    $actionMessage = '<a href="'.BASE_URL.'clock.php?id='.$app['id'].'" class="btn btn-warning btn-sm">Klik di sini untuk rekod kehadiran</a>';
                                } else {
                                    $actionMessage = '⏳ Rekod kehadiran hanya boleh diakses dalam tempoh lantikan (' . date('d/m/Y', strtotime($app['start_date'])) . ' - ' . date('d/m/Y', strtotime($app['end_date'])) . ').';
                                }
                            } elseif (!$isActive) {
                                $actionMessage = '✅ Projek telah tamat.';
                            } elseif ($app['attendance_closed'] == 1) {
                                $actionMessage = '🔒 Clock In/Out ditutup.';
                            }
                        }
                    ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($app['project_name']); ?></strong></td>
                            <td><?php echo date('d/m/Y', strtotime($app['start_date'])); ?></td>
                            <td><?php echo date('d/m/Y', strtotime($app['end_date'])); ?></td>
                            <td><span class="badge badge-<?php echo $statusBadge; ?>"><?php echo $statusLabel; ?></span></td>
                            <td><?php echo $actionMessage; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div style="padding: 15px; background: #e9ecef; border-radius: 6px; text-align: center;">
                <p style="margin: 0; color: var(--gray-600);">
                    🎯 Anda tiada projek aktif pada masa ini. 
                    Sila semak <strong>Peluang Kerja</strong> di bawah untuk memohon jawatan baharu.
                </p>
            </div>
        <?php endif; ?>
    </div>-->

    <!-- ========================================================= -->
    <!-- 2. PELUANG LATIHAN / PEKERJAAN TERBUKA                   -->
    <!--    HANYA DIPAPAR JIKA TIADA PERMOHONAN AKTIF (BELUM TAMAT) -->
    <!-- ========================================================= -->
    <?php if (!$blockJobs): // 🔥 Sekarang hanya block jika ada projek BELUM TAMAT ?>
    
    <h3>📢 Peluang Kerja</h3>
    <?php
    $stmtApp = $pdo->prepare("SELECT request_id FROM applications WHERE user_id = ?");
    $stmtApp->execute([$_SESSION['user_id']]);
    $appliedRequestIds = $stmtApp->fetchAll(PDO::FETCH_COLUMN);
    
    if (count($appliedRequestIds) > 0) {
        $placeholders = implode(',', array_fill(0, count($appliedRequestIds), '?'));
        $sql = "SELECT r.*, u.name as staff_name 
                FROM requests r 
                JOIN users u ON r.user_id = u.id 
                WHERE r.status = 'approved' 
                AND (r.is_closed = 0 OR (r.is_closed = 1 AND r.id IN ($placeholders)))
                ORDER BY r.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($appliedRequestIds);
    } else {
        $sql = "SELECT r.*, u.name as staff_name 
                FROM requests r 
                JOIN users u ON r.user_id = u.id 
                WHERE r.status = 'approved' AND r.is_closed = 0 
                ORDER BY r.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
    }
    
    $jobs = $stmt->fetchAll();
    ?>

    <?php if (count($jobs) > 0): ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Jawatan / Projek</th>
                        <th>Fakulti / Jabatan</th>
                        <th>Kekosongan</th>
                        <th>Tarikh</th>
                        <th>Poster</th>
                        <th style="width:200px;">Status / Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($jobs as $job): 
                    $isClosed = $job['is_closed'] == 1;
                    $hasApplied = in_array($job['id'], $appliedRequestIds);
                ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($job['project_name']); ?></strong></td>
                        <td><?php echo htmlspecialchars($job['faculty']); ?></td>
                        <td><?php echo htmlspecialchars($job['number_needed']); ?></td>
                        <td>
                            Mula: <?php echo date('d/m/Y', strtotime($job['start_date'])); ?><br>
                            Tamat: <?php echo date('d/m/Y', strtotime($job['end_date'])); ?>
                        </td>
                        <td class="poster-section">
                            <?php if ($job['poster_file']): ?>
                                <?php $ext = strtolower(pathinfo($job['poster_file'], PATHINFO_EXTENSION)); ?>
                                <?php if (in_array($ext, ['jpg', 'jpeg', 'png'])): ?>
                                    <div class="poster-container" style="text-align:center;">
                                        <a href="<?php echo BASE_URL; ?>uploads/posters/<?php echo $job['poster_file']; ?>">
                                            <img src="<?php echo BASE_URL; ?>uploads/posters/<?php echo $job['poster_file']; ?>" alt="Poster" class="poster-thumb" style="width:80px; height:80px; object-fit:cover; border-radius:4px;">
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <a href="<?php echo BASE_URL; ?>uploads/posters/<?php echo $job['poster_file']; ?>" target="_blank" class="btn btn-sm btn-info">📄 PDF</a>
                                <?php endif; ?>
                            <?php else: ?>
                                <span style="color:var(--gray-500); font-size:0.9rem;">Tiada poster</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:center; vertical-align:middle;">
                            <?php if ($isClosed && !$hasApplied): ?>
                                <span class="badge badge-danger" style="font-size:0.9rem; padding:6px 15px;">🔒 Ditutup</span>
                            <?php elseif ($hasApplied): 
                                $stmtAppDetails = $pdo->prepare("SELECT id, status FROM applications WHERE request_id = ? AND user_id = ?");
                                $stmtAppDetails->execute([$job['id'], $_SESSION['user_id']]);
                                $myApp = $stmtAppDetails->fetch();
                                
                                if ($myApp):
                                    if ($myApp['status'] == 'selected'): 
                                    ?>
                                        <form method="POST" action="<?php echo BASE_URL; ?>applications/process_offer.php" style="display:inline-flex; gap: 10px; justify-content:center; flex-direction:column;">
                                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRF(); ?>">
                                            <input type="hidden" name="app_id" value="<?php echo $myApp['id']; ?>">
                                            <button type="submit" name="action" value="accept" class="btn btn-success btn-sm" onclick="return confirm('⚠️ PERHATIAN:\n\nJika anda MENERIMA tawaran ini, anda akan terikat dengan projek ini dan TIDAK BOLEH menerima tawaran projek lain.\n\nAnda hanya boleh memohon/terima tawaran SELEPAS projek ini TAMAT.\n\nAdakah anda pasti mahu menerima tawaran ini?')">✅ Terima & Hantar ke JOC</button>
                                            <button type="submit" name="action" value="decline" class="btn btn-danger btn-sm" onclick="return confirm('Anda pasti mahu MENOLAK tawaran ini? Tindakan ini tidak boleh dibatalkan.')">❌ Tolak</button>
                                        </form>
                                    <?php elseif ($myApp['status'] == 'offer_accepted'): ?>
                                        <span class="badge badge-warning" style="display:block; margin-bottom:10px;">⏳ Menunggu JOC</span>
                                    <?php elseif ($myApp['status'] == 'submitted'): ?>
                                        <span class="badge badge-info" style="display:block; margin-bottom:10px;">📤 Dihantar ke JOC</span>
                                    <?php elseif ($myApp['status'] == 'appointed' || $myApp['status'] == 'accepted'): ?>
                                        <span class="badge badge-success" style="display:block; margin-bottom:10px;">✅ Berjaya Ditawarkan</span>
                                        <div style="display:flex; gap:5px; flex-wrap:wrap; justify-content:center;">
                                            <a href="<?php echo BASE_URL; ?>applications/generate_docs.php?id=<?php echo $myApp['id']; ?>&type=akuan" class="btn btn-sm btn-info" style="font-size:0.8rem; margin-bottom:5px;">📄 Akuan Terima</a>
                                            <a href="<?php echo BASE_URL; ?>applications/generate_docs.php?id=<?php echo $myApp['id']; ?>&type=akujanji" class="btn btn-sm btn-info" style="font-size:0.8rem;">📄 Aku Janji</a>
                                        </div>
                                    <?php elseif ($myApp['status'] == 'notinterested'): ?>
                                        <span class="badge badge-danger">❌ Anda Tolak Tawaran</span>
                                    <?php elseif ($myApp['status'] == 'saved'): ?>
                                        <span class="badge badge-saved" style="display:block; margin-bottom:10px;">🔄 Simpanan</span>
                                        <!-- 🔥 BUTANG UBAH UNTUK SAVED TELAH DIBUANG -->
                                    <?php elseif ($myApp['status'] == 'pending'): ?>
                                        <span class="badge badge-pending" style="display:block; margin-bottom:10px;">⏳ Baru Mohon</span>
                                        <a href="<?php echo BASE_URL; ?>applications/edit.php?id=<?php echo $myApp['id']; ?>" class="btn btn-sm btn-warning" style="font-size:0.8rem;">✏️ Ubah</a>
                                    <?php elseif ($myApp['status'] == 'cancelled'): ?>
                                        <span class="badge badge-cancelled">❌ Dibatalkan (Projek Tamat)</span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary"><?php echo getAppStatusLabel($myApp['status']); ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            <?php else: ?>
                                <a href="<?php echo BASE_URL; ?>applications/apply.php?token=<?php echo $job['apply_token']; ?>" class="btn btn-success btn-mohon" style="padding:10px 25px; font-size:1rem;">Mohon</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p>Tiada peluang latihan buat masa ini. Sila semak semula kemudian.</p>
    <?php endif; ?>
    
    <?php else: // Jika ada permohonan aktif (BELUM TAMAT) ?>
        <div class="card" style="border-left:5px solid var(--warning); background:#fff8e1; text-align:center; padding:30px 20px;">
            <div style="font-size:3rem; margin-bottom:10px;">🔒</div>
            <p style="margin:0; color:var(--gray-700); font-size:1rem;">
                Anda sedang dalam projek aktif <strong><?php echo htmlspecialchars($blockApp['project_name']); ?></strong> 
                sehingga <strong><?php echo date('d/m/Y', strtotime($blockApp['end_date'])); ?></strong>.
                <br><span style="color:var(--danger);">⛔ Anda tidak boleh memohon kerja baharu sehingga projek ini tamat.</span>
            </p>
        </div>
    <?php endif; ?>

<?php endif; ?>

<!-- ========================================== -->
<!--  POPUP HUBUNGI SEKRETARIAT                 -->
<!-- ========================================== -->
<?php if ($showContactPopup): ?>
    <?php include 'popup_notice.php'; ?>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>