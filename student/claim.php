<?php
require_once '../includes/config.php';

if (!isLoggedIn()) redirect('login.php');
if ($_SESSION['role'] != 'student') die("Akses ditolak.");

$user_id = $_SESSION['user_id'];

// ============================================
//  DAPATKAN SEMUA PROJEK AKTIF PELAJAR
// ============================================
$stmtProjects = $pdo->prepare("
    SELECT a.id as application_id, a.status, a.bank_statement_file, 
           r.id as request_id, r.project_name, r.start_date, r.end_date, r.place, r.supervisor_name
    FROM applications a
    JOIN requests r ON a.request_id = r.id
    WHERE a.user_id = ? AND a.status IN ('accepted', 'appointed')
    ORDER BY r.start_date DESC
");
$stmtProjects->execute([$user_id]);
$projects = $stmtProjects->fetchAll();

if (empty($projects)) {
    $error = "Anda belum mempunyai sebarang tawaran yang aktif.";
}

// ============================================
//  TENTUKAN PROJEK YANG DIPILIH
// ============================================
$selected_app_id = isset($_GET['project']) ? (int)$_GET['project'] : 0;
if ($selected_app_id == 0 && !empty($projects)) {
    $selected_app_id = $projects[0]['application_id'];
}

$selected_project = null;
foreach ($projects as $p) {
    if ($p['application_id'] == $selected_app_id) {
        $selected_project = $p;
        break;
    }
}
if (!$selected_project && !empty($projects)) {
    $selected_project = $projects[0];
    $selected_app_id = $selected_project['application_id'];
}

// ============================================
//  TARIKH DARI DAN HINGGA (GET)
// ============================================
$date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';

// Jika tiada tarikh, tetapkan kepada tarikh mula dan akhir projek
if (empty($date_from) && $selected_project) {
    $date_from = $selected_project['start_date'];
}
if (empty($date_to) && $selected_project) {
    $date_to = $selected_project['end_date'];
}

// ============================================
//  DAPATKAN REKOD KEHADIRAN MENGIKUT JULAT
// ============================================
$attendanceLogs = [];
$totalHours = 0;
$filteredTotalHours = 0;
if ($selected_project) {
    $sql = "SELECT * FROM attendance_logs 
            WHERE application_id = ? ";
    $params = [$selected_app_id];
    if (!empty($date_from) && !empty($date_to)) {
        $sql .= "AND date BETWEEN ? AND ? ";
        $params[] = $date_from;
        $params[] = $date_to;
    }
    $sql .= "ORDER BY date DESC, clock_in_time DESC";
    $stmtLogs = $pdo->prepare($sql);
    $stmtLogs->execute($params);
    $attendanceLogs = $stmtLogs->fetchAll();
    $totalHours = array_sum(array_column($attendanceLogs, 'hours_worked'));
    // Dapatkan jumlah keseluruhan tanpa filter untuk paparan
    $stmtAll = $pdo->prepare("SELECT SUM(hours_worked) as total FROM attendance_logs WHERE application_id = ?");
    $stmtAll->execute([$selected_app_id]);
    $allTotal = $stmtAll->fetchColumn();
    $filteredTotalHours = $totalHours;
}

include '../includes/header.php';

// ============================================
//  SEMAK PROFIL LENGKAP
// ============================================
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
}

?>

<div style="max-width: 1200px; margin: 0 auto;">

    <h2 style="border-bottom: 3px solid var(--secondary); padding-bottom: 12px; margin-bottom: 24px;">🧾 Tuntutan Elaun</h2>

    <?php if (isset($error)): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php else: ?>

    <!-- ========================================== -->
    <!--  DROPDOWN PILIH PROJEK                    -->
    <!-- ========================================== -->
    <div style="background: #fff; border: 1px solid var(--gray-200); padding: 16px 20px; margin-bottom: 24px;">
        <form method="get" action="">
            <label style="font-weight: 600; display: block; margin-bottom: 6px;">📁 Pilih Projek:</label>
            <select name="project" onchange="this.form.submit()" style="width: 100%; padding: 10px 14px; border: 1px solid var(--gray-300); font-size: 1rem;">
                <?php foreach ($projects as $p): ?>
                    <option value="<?= $p['application_id'] ?>" <?= $p['application_id'] == $selected_app_id ? 'selected' : '' ?>>
                        <?= htmlspecialchars($p['project_name']) ?> (<?= date('d/m/Y', strtotime($p['start_date'])) ?> - <?= date('d/m/Y', strtotime($p['end_date'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <!-- Simpan tarikh yang dipilih -->
            <input type="hidden" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
            <input type="hidden" name="date_to" value="<?= htmlspecialchars($date_to) ?>">
        </form>
    </div>

    <?php if ($selected_project): ?>


    <!-- ========================================== -->
    <!--  STATUS PROJEK                            -->
    <!-- ========================================== -->
    <div style="background: #fff; border: 1px solid var(--gray-200); padding: 16px 20px; margin-bottom: 24px; border-left: 4px solid var(--primary);">
        <table style="width: 100%; border-collapse: collapse; font-size: 0.9rem;">
            <tr>
                <td style="padding: 4px 12px 4px 0; font-weight: 600; width: 150px;">Nama Projek</td>
                <td style="padding: 4px 0;"><?= htmlspecialchars($selected_project['project_name']) ?></td>
            </tr>
            <tr>
                <td style="padding: 4px 12px 4px 0; font-weight: 600;">Status</td>
                <td style="padding: 4px 0;"><span class="badge badge-<?= $selected_project['status'] ?>"><?= getAppStatusLabel($selected_project['status']) ?></span></td>
            </tr>
            <tr>
                <td style="padding: 4px 12px 4px 0; font-weight: 600;">Tempoh Lantikan</td>
                <td style="padding: 4px 0;"><?= date('d/m/Y', strtotime($selected_project['start_date'])) ?> hingga <?= date('d/m/Y', strtotime($selected_project['end_date'])) ?></td>
            </tr>
        </table>
    </div>

    <!-- ========================================== -->
    <!--  SENARAI REKOD KEHADIRAN (JADUAL)         -->
    <!-- ========================================== -->
    <div style="background: #fff; border: 1px solid var(--gray-200); overflow-x: auto; margin-bottom: 24px;">
        <h4 style="padding: 12px 16px; margin: 0; border-bottom: 1px solid var(--gray-200);">📋 Rekod Kehadiran (Julat Terpilih)</h4>
        <?php if (count($attendanceLogs) > 0): ?>
            <table style="width: 100%; border-collapse: collapse; min-width: 500px; font-size: 0.9rem;">
                <thead>
                    <tr>
                        <th style="padding: 8px 12px; text-align: center;">Bil.</th>
                        <th style="padding: 8px 12px; text-align: center;">Tarikh</th>
                        <th style="padding: 8px 12px; text-align: center;">Clock In</th>
                        <th style="padding: 8px 12px; text-align: center;">Clock Out</th>
                        <th style="padding: 8px 12px; text-align: center;">Jam</th>
                    </tr>
                </thead>
                <tbody>
                <?php $i = 1; foreach ($attendanceLogs as $log): ?>
                    <tr>
                        <td style="padding: 6px 12px; text-align: center;"><?= $i++ ?></td>
                        <td style="padding: 6px 12px; text-align: center;"><?= date('d/m/Y', strtotime($log['date'])) ?></td>
                        <td style="padding: 6px 12px; text-align: center;"><?= date('h:i A', strtotime($log['clock_in_time'])) ?></td>
                        <td style="padding: 6px 12px; text-align: center;"><?= $log['clock_out_time'] ? date('h:i A', strtotime($log['clock_out_time'])) : '-' ?></td>
                        <td style="padding: 6px 12px; text-align: center; font-weight: 600;"><?= number_format($log['hours_worked'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
                    <tr style="background: #f0f0f0; font-weight: bold;">
                        <td colspan="4" style="padding: 8px 12px; text-align: right;">JUMLAH</td>
                        <td style="padding: 8px 12px; text-align: center;"><?= number_format($filteredTotalHours, 2) ?></td>
                    </tr>
                </tbody>
            </table>
        <?php else: ?>
            <div style="padding: 20px; text-align: center; color: var(--gray-500);">Tiada rekod kehadiran dalam julat tarikh yang dipilih.</div>
        <?php endif; ?>
    </div>


    <!-- ========================================== -->
    <!--  PILIH JULAT TARIKH UNTUK REKOD            -->
    <!-- ========================================== -->
    <div style="background: #f8f9fa; border: 1px solid var(--gray-200); padding: 16px 20px; margin-bottom: 24px;">
        <form method="get" action="" id="dateRangeForm">
            <input type="hidden" name="project" value="<?= $selected_app_id ?>">
            <div style="display: flex; flex-wrap: wrap; gap: 15px; align-items: flex-end;">
                <div>
                    <label style="display: block; font-weight: 600; font-size: 0.9rem; margin-bottom: 4px;">📅 Dari</label>
                    <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" style="padding: 6px 10px; border: 1px solid var(--gray-300);">
                </div>
                <div>
                    <label style="display: block; font-weight: 600; font-size: 0.9rem; margin-bottom: 4px;">📅 Hingga</label>
                    <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>" style="padding: 6px 10px; border: 1px solid var(--gray-300);">
                </div>
                <div>
                    <button type="submit" class="btn btn-primary" style="padding: 6px 20px;">🔍 Tunjukkan Rekod</button>
                </div>
                <div>
                    <a href="<?= BASE_URL ?>student/claim.php?project=<?= $selected_app_id ?>" class="btn btn-secondary" style="padding: 6px 20px;">↺ Reset</a>
                </div>
            </div>
        </form>
        <div style="margin-top: 10px; font-size: 0.9rem; color: var(--gray-600);">
            <?php if (!empty($date_from) && !empty($date_to)): ?>
                Menunjukkan rekod dari <strong><?= date('d/m/Y', strtotime($date_from)) ?></strong> hingga <strong><?= date('d/m/Y', strtotime($date_to)) ?></strong>.
                Jumlah jam: <strong><?= number_format($filteredTotalHours, 2) ?></strong> jam
                <?php if ($filteredTotalHours != $allTotal): ?>
                    <span style="color: var(--gray-500); font-size: 0.8rem;">(Keseluruhan: <?= number_format($allTotal, 2) ?> jam)</span>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- ========================================== -->
    <!--  BUTANG TINDAKAN UNTUK REKOD              -->
    <!-- ========================================== -->
    <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 24px; justify-content: center;">
        <?php if (count($attendanceLogs) > 0): ?>
            <a href="<?= BASE_URL ?>admin/download_attendance_pdf.php?type=student&id=<?= $selected_app_id ?>&date_from=<?= urlencode($date_from) ?>&date_to=<?= urlencode($date_to) ?>" 
               class="btn btn-success" target="_blank">
                📥 Muat Turun Rekod Bertugas (Julat Ini)
            </a>
            <!--<button onclick="window.print()" class="btn btn-info">
                🖨️ Cetak Rekod
            </button>-->
        <?php endif; ?>
        <a href="<?= BASE_URL ?>admin/download_attendance_pdf.php?type=student&id=<?= $selected_app_id ?>" target="_blank" class="btn btn-secondary">
            📄 Muat Turun Semua Rekod Bertugas
        </a>
    </div>

    <!-- ========================================== -->
    <!--  SENARAI DOKUMEN (TABLE)                  -->
    <!-- ========================================== -->
    <div style="background: #fff; border: 1px solid var(--gray-200); overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; min-width: 600px; font-size: 0.9rem;">
            <thead>
                <tr>
                    <th style="padding: 12px 16px; text-align: center; width: 30%;">Dokumen</th>
                    <th style="padding: 12px 16px; text-align: center; width: 50%;">Keterangan</th>
                    <th style="padding: 12px 16px; text-align: center; width: 20%;">Tindakan</th>
                </tr>
            </thead>
            <tbody>

                <!-- 1. BORANG EFT -->
                <tr>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); font-weight: 600;">Borang EFT</td>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); font-size: 0.85rem; color: var(--gray-600);">
                        Sila cetak dan isi dengan maklumat yang betul. Pastikan Nama Bank dan No. Akaun Bank sama dengan yang didaftarkan bagi projek ini.
                    </td>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); text-align: center;">
                        <a href="<?= BASE_URL ?>downloads/Borang_EFT.pdf" class="btn btn-sm btn-info">Muat Turun</a>
                    </td>
                </tr>

                <!-- 2. SALINAN PENYATA AKAUN BANK -->
                <tr>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); font-weight: 600;">Penyata Akaun Bank</td>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); font-size: 0.85rem; color: var(--gray-600);">
                        Salinan penyata bank
                        <?php if (!empty($selected_project['bank_statement_file'])): ?>
                            <span style="display: inline-block; background: #e8f5e9; color: #1b5e20; padding: 0 10px; font-size: 0.7rem; margin-left: 8px;">✅</span>
                        <?php else: ?>
                            <span style="display: inline-block; background: #fff3e0; color: #b85c00; padding: 0 10px; font-size: 0.7rem; margin-left: 8px;">⚠️ Belum muat naik</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); text-align: center;">
                        <?php if (!empty($selected_project['bank_statement_file'])): ?>
                            <a href="<?= BASE_URL ?>uploads/bank_statements/<?= $selected_project['bank_statement_file'] ?>" class="btn btn-sm btn-info">Muat Turun</a>
                        <?php else: ?>
                            <span style="color: var(--gray-500); font-size: 0.8rem;">Tiada fail</span>
                        <?php endif; ?>
                    </td>
                </tr>

                <!-- 3. BORANG TUNTUTAN (PDF) -->
                <tr>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); font-weight: 600;">Borang Tuntutan Pelatih</td>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); font-size: 0.85rem; color: var(--gray-600);">
                        Sila cetak dan isi dengan betul. Rujuk rekod kehadiran untuk mengisi maklumat.
                    </td>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); text-align: center;">
                        <a href="<?= BASE_URL ?>downloads/Borang_TP.pdf" class="btn btn-sm btn-info">Muat Turun</a>
                    </td>
                </tr>

                <!-- 4. REKOD KEHADIRAN (BUTANG SEKARANG DI ATAS) -->

                <!-- 5. SURAT LANTIKAN -->
                <tr>
                    <td style="padding: 12px 16px; border-bottom: none; font-weight: 600;">Surat Lantikan</td>
                    <td style="padding: 12px 16px; border-bottom: none; font-size: 0.85rem; color: var(--gray-600);">
                        Surat Lantikan Rasmi
                    </td>
                    <td style="padding: 12px 16px; border-bottom: none; text-align: center;">
                        <span style="color: var(--gray-500); font-size: 0.8rem;">Sedia ada di Pejabat JoC</span>
                    </td>
                </tr>

                <!-- 6. AKUAN TERIMA -->
                <tr>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); font-weight: 600;">Akuan Terima</td>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); font-size: 0.85rem; color: var(--gray-600);">
                        Muat turun Akuan Terima 
                    </td>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); text-align: center;">
                        <a href="<?php echo BASE_URL; ?>applications/generate_docs.php?id=<?php echo $selected_app_id; ?>&type=akuan" class="btn btn-sm btn-info" style="font-size:0.8rem; margin-bottom:5px;">Muat Turun</a>
                    </td>
                </tr>

                <!-- 7. AKU JANJI -->
                <tr>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); font-weight: 600;">Aku Janji</td>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); font-size: 0.85rem; color: var(--gray-600);">
                        Muat turun Aku Janji
                    </td>
                    <td style="padding: 12px 16px; border-bottom: 1px solid var(--gray-200); text-align: center;">
                        <a href="<?php echo BASE_URL; ?>applications/generate_docs.php?id=<?php echo $selected_app_id; ?>&type=akujanji" class="btn btn-sm btn-info" style="font-size:0.8rem;">Muat Turun</a>
                    </td>
                </tr>

            </tbody>
        </table>
    </div>

    <!-- ========================================== -->
    <!--  NOTA PENTING                             -->
    <!-- ========================================== -->
    <div style="margin-top: 24px; padding: 16px 20px; background: #fff3cd; border-left: 4px solid #ffc107; font-size: 0.9rem; color: #856404;">
        ⚠️ <strong>Nota Penting:</strong> Sila muat turun dan lengkapkan semua dokumen di atas. Serahkan dokumen yang telah ditandatangani bersama penyata bank kepada Penyelaras untuk proses tuntutan elaun.
    </div>

    <?php endif; // selected_project ?>
    <?php endif; // error ?>

    <div style="margin-top: 30px; text-align: center;">
        <a href="<?= BASE_URL ?>dashboard.php" class="btn btn-secondary">Kembali ke Dashboard</a>
    </div>

</div>

<?php include '../includes/footer.php'; ?>