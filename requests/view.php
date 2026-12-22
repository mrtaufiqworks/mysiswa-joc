<?php
require_once '../includes/config.php';
if (!isLoggedIn()) redirect('login.php');

// ============================================
//  SENARAI SKOP (UNTUK BORANG EDIT)
// ============================================
$scopeOptions = [
    'Pentadbiran dan Operasi',
    'Perkhidmatan',
    'Teknikal',
    'Project Based / Profesional',
    'Keusahawanan'
];

$id = $_GET['id'] ?? 0;
$stmt = $pdo->prepare("SELECT r.*, u.name as staff_name FROM requests r JOIN users u ON r.user_id = u.id WHERE r.id = ?");
$stmt->execute([$id]);
$request = $stmt->fetch();
if (!$request) die("Permohonan tidak dijumpai.");

// ============================================
//  LOGIK KEBENARAN MENGIKUT ROLE
// ============================================
if (isAdmin()) {
    // Admin boleh lihat semua
} elseif (isHQ()) {
    if ($request['status'] != 'approved') {
        die('Anda hanya boleh melihat permohonan yang diluluskan.');
    }
} elseif (isStaff()) {
    if ($request['user_id'] != $_SESSION['user_id']) {
        die("Anda tidak dibenarkan melihat permohonan ini.");
    }
} else {
    die("Akses ditolak.");
}

// ============================================
//  KUOTA PELATIH UNTUK PROJEK INI
// ============================================
$kuota = (int)$request['number_needed'];

// ============================================
//  KIRA BILANGAN PELATIH YANG TELAH MENGISI KUOTA
// ============================================
$stmtFilled = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE request_id = ? AND status IN ('selected', 'submitted', 'appointed', 'accepted')");
$stmtFilled->execute([$id]);
$filledCount = $stmtFilled->fetchColumn();
$kuotaPenuh = ($filledCount >= $kuota);

// ============================================
//  PROSES EDIT PERMOHONAN (POST) - DIPERBAIKI
// ============================================
$edit_error = '';
$edit_success = false;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_request'])) {
    // 🔥 RESET FLAG DULUAN UNTUK ELAK DOUBLE SUBMIT
    if (isset($_SESSION['edit_submitted']) && $_SESSION['edit_submitted'] === true) {
        // Jika masih ada flag, reset dan benarkan proses (jangan tolak terus)
        unset($_SESSION['edit_submitted']);
    }
    
    // Set flag bahawa form sedang diproses
    $_SESSION['edit_submitted'] = true;

    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        unset($_SESSION['edit_submitted']);
        die("CSRF token tidak sah.");
    }

    $allowed_edit = false;
    if (isAdmin()) {
        $allowed_edit = true;
    } elseif (isStaff() && $request['user_id'] == $_SESSION['user_id']) {
        $allowed_edit = true;
    }
    if (!$allowed_edit) {
        unset($_SESSION['edit_submitted']);
        die("Anda tidak dibenarkan mengubah permohonan ini.");
    }

    $editData = [
        'applicant_name' => trim($_POST['applicant_name'] ?? ''),
        'applicant_position' => trim($_POST['applicant_position'] ?? ''),
        'applicant_phone' => trim($_POST['applicant_phone'] ?? ''),
        'applicant_email' => trim($_POST['applicant_email'] ?? ''),
        'faculty' => trim($_POST['faculty'] ?? ''),
        'project_name' => trim($_POST['project_name'] ?? ''),
        'number_needed' => (int)($_POST['number_needed'] ?? 0),
        'start_date' => trim($_POST['start_date'] ?? ''),
        'end_date' => trim($_POST['end_date'] ?? ''),
        'place' => trim($_POST['place'] ?? ''),
        'supervisor_name' => trim($_POST['supervisor_name'] ?? ''),
        'supervisor_email' => trim($_POST['supervisor_email'] ?? ''),
        'notes' => trim($_POST['notes'] ?? ''),
        'duration_days' => (int)($_POST['duration_days'] ?? 0)
    ];
    $editData['scope'] = isset($_POST['scope']) ? array_map('trim', $_POST['scope']) : [];

    $edit_errors = [];

    if (empty($editData['applicant_name'])) $edit_errors[] = "Nama pemohon wajib diisi.";
    if (empty($editData['applicant_position'])) $edit_errors[] = "Jawatan pemohon wajib diisi.";
    if (empty($editData['applicant_phone'])) $edit_errors[] = "No. telefon wajib diisi.";
    if (empty($editData['applicant_email']) || !filter_var($editData['applicant_email'], FILTER_VALIDATE_EMAIL)) {
        $edit_errors[] = "Emel yang sah wajib diisi.";
    }
    if (empty($editData['faculty'])) $edit_errors[] = "Fakulti wajib diisi.";
    if (empty($editData['project_name'])) $edit_errors[] = "Nama projek wajib diisi.";
    if ($editData['number_needed'] < 1) $edit_errors[] = "Bilangan pelatih mestilah sekurang-kurangnya 1.";
    if (empty($editData['start_date'])) $edit_errors[] = "Tarikh mula wajib diisi.";
    if (empty($editData['end_date'])) $edit_errors[] = "Tarikh akhir wajib diisi.";
    if (empty($editData['place'])) $edit_errors[] = "Tempat bertugas wajib diisi.";
    if (empty($editData['notes'])) $edit_errors[] = "Catatan tugasan wajib diisi.";
    if ($editData['duration_days'] <= 0) $edit_errors[] = "Tempoh lantikan mestilah lebih daripada 0 hari.";

    // 🔥 VALIDASI TARIKH – AKHIR TAK BOLEH KURANG DARI MULA
    if (!empty($editData['start_date']) && !empty($editData['end_date'])) {
        $start = strtotime($editData['start_date']);
        $end = strtotime($editData['end_date']);
        if ($start >= $end) {
            $edit_errors[] = "Tarikh akhir mestilah selepas tarikh mula.";
        }
    }

    $selectedScopes = $editData['scope'];
    if (count($selectedScopes) < 1) {
        $edit_errors[] = "Sila pilih sekurang-kurangnya 1 skop kerja.";
    } elseif (count($selectedScopes) > 3) {
        $edit_errors[] = "Anda hanya boleh memilih maksimum 3 skop kerja.";
    } else {
        $editData['scope'] = implode(', ', array_map('strtoupper', $selectedScopes));
    }

    $editData['applicant_name'] = strtoupper($editData['applicant_name']);
    $editData['applicant_position'] = strtoupper($editData['applicant_position']);
    $editData['faculty'] = strtoupper($editData['faculty']);
    $editData['project_name'] = strtoupper($editData['project_name']);
    $editData['place'] = strtoupper($editData['place']);
    $editData['supervisor_name'] = !empty($editData['supervisor_name']) ? strtoupper($editData['supervisor_name']) : null;
    $editData['notes'] = strtoupper($editData['notes']);

    if (empty($edit_errors)) {
        try {
            $updateStmt = $pdo->prepare("
                UPDATE requests SET 
                    applicant_name = ?, applicant_position = ?, applicant_phone = ?, applicant_email = ?,
                    faculty = ?, project_name = ?, scope = ?, number_needed = ?,
                    start_date = ?, end_date = ?, place = ?, supervisor_name = ?,
                    supervisor_email = ?, notes = ?, duration_days = ?
                WHERE id = ?
            ");
            $updateStmt->execute([
                $editData['applicant_name'],
                $editData['applicant_position'],
                encryptData($editData['applicant_phone']),
                encryptData($editData['applicant_email']),
                $editData['faculty'],
                $editData['project_name'],
                $editData['scope'],
                $editData['number_needed'],
                $editData['start_date'],
                $editData['end_date'],
                $editData['place'],
                $editData['supervisor_name'],
                encryptData($editData['supervisor_email']),
                $editData['notes'],
                $editData['duration_days'],
                $id
            ]);

            logActivity('EDIT_REQUEST', "Permohonan #$id dikemaskini oleh " . $_SESSION['name']);
            
            // 🔥 RESET FLAG SELEPAS BERJAYA
            unset($_SESSION['edit_submitted']);
            
            $_SESSION['success'] = "✅ Permohonan #$id berjaya dikemaskini.";

            // ============================================
            //  📧 HANTAR EMAIL KEPADA ADMIN
            // ============================================
            $adminStmt = $pdo->query("SELECT email, name FROM users WHERE role = 'admin'");
            $admins = $adminStmt->fetchAll();

            foreach ($admins as $admin) {
                $adminEmail = !empty($admin['email']) ? decryptData($admin['email']) : '';
                if (!empty($adminEmail) && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                    $subject = "Permohonan #$id Telah Dikemaskini";
                    $body = "
                    <p>Assalamualaikum,</p>
                    <p>Permohonan <strong>#$id</strong> telah dikemaskini oleh <strong>" . $_SESSION['name'] . "</strong>.</p>
                    <p><strong>Nama Pemohon:</strong> " . htmlspecialchars($editData['applicant_name']) . "</p>
                    <p><strong>Projek:</strong> " . htmlspecialchars($editData['project_name']) . "</p>
                    <p>Sila log masuk ke sistem untuk melihat butiran.</p>
                    <p><a href='" . BASE_URL . "requests/view.php?id=$id'>Klik di sini untuk lihat</a></p>
                    <p>Terima kasih.</p>
                    ";
                    sendEmail($adminEmail, $subject, $body);
                }
            }

            // 🔥 Redirect TANPA parameter edit=1 (borang tertutup)
            redirect('requests/view.php?id=' . $id);
            exit;

        } catch (Exception $e) {
            $edit_error = "❌ Ralat: " . $e->getMessage();
            logActivity('EDIT_REQUEST_ERROR', "Gagal kemaskini permohonan #$id: " . $e->getMessage());
            unset($_SESSION['edit_submitted']);
        }
    } else {
        $edit_error = implode('<br>', $edit_errors);
        unset($_SESSION['edit_submitted']);
    }
}

// ============================================
//  PROSES BATAL PERMOHONAN (POST)
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_request'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }

    $allowed_delete = false;
    if (isAdmin()) {
        $allowed_delete = true;
    } elseif (isStaff() && $request['user_id'] == $_SESSION['user_id']) {
        $allowed_delete = true;
    }
    if (!$allowed_delete) {
        die("Anda tidak dibenarkan membatalkan permohonan ini.");
    }

    try {
        $deleteStmt = $pdo->prepare("DELETE FROM requests WHERE id = ?");
        $deleteStmt->execute([$id]);

        logActivity('DELETE_REQUEST', "Permohonan #$id dibatalkan oleh " . $_SESSION['name']);
        $_SESSION['success_message'] = "✅ Permohonan #$id telah dibatalkan.";

        // ============================================
        //  📧 HANTAR EMAIL KEPADA ADMIN
        // ============================================
        $adminStmt = $pdo->query("SELECT email, name FROM users WHERE role = 'admin'");
        $admins = $adminStmt->fetchAll();

        foreach ($admins as $admin) {
            $adminEmail = !empty($admin['email']) ? decryptData($admin['email']) : '';
            if (!empty($adminEmail) && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                $subject = "Permohonan #$id Telah Dibatalkan";
                $body = "
                <p>Assalamualaikum,</p>
                <p>Permohonan <strong>#$id</strong> telah dibatalkan oleh <strong>" . $_SESSION['name'] . "</strong>.</p>
                <p><strong>Nama Pemohon:</strong> " . htmlspecialchars($request['applicant_name']) . "</p>
                <p><strong>Projek:</strong> " . htmlspecialchars($request['project_name']) . "</p>
                <p>Permohonan ini telah dibatalkan daripada sistem.</p>
                <p>Terima kasih.</p>
                ";
                sendEmail($adminEmail, $subject, $body);
            }
        }

        redirect('requests/list.php');
        exit;

    } catch (Exception $e) {
        $_SESSION['error_message'] = "❌ Gagal membatalkan permohonan: " . $e->getMessage();
        redirect('requests/view.php?id=' . $id);
        exit;
    }
}

// ============================================
//  Statistik Pemohon
// ============================================
$stats = [
    'total'      => 0,
    'pending'    => 0,
    'accepted'   => 0,
    'rejected'   => 0,
    'notinterested' => 0,
    'submitted'  => 0,
    'selected'   => 0,
    'saved'      => 0,
    'cancelled'  => 0
];
$stmtStats = $pdo->prepare("SELECT status, COUNT(*) as count FROM applications WHERE request_id = ? GROUP BY status");
$stmtStats->execute([$id]);
while ($row = $stmtStats->fetch()) {
    $stats[$row['status']] = $row['count'];
    $stats['total'] += $row['count'];
}

$linkDisabled = false;
$linkMessage = '';
if ($request['status'] != 'approved') {
    $linkDisabled = true;
    $linkMessage = 'Permohonan belum diluluskan.';
}

$hasPoster = !empty($request['poster_file']);

include '../includes/header.php';
?>

<style>
/* Buang border merah pada input required (jika ada) */
input:required {
    border-color: var(--gray-300) !important;
}
input:invalid {
    border-color: var(--gray-300) !important;
    box-shadow: none !important;
}
.badge-saved {
    background: #fff3e0;
    color: #e65100;
}
</style>

<?php if (isset($_SESSION['success'])): ?>
    <div class="success"><?= htmlspecialchars($_SESSION['success']) ?></div>
    <?php unset($_SESSION['success']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['warning'])): ?>
    <div class="warning"><?= htmlspecialchars($_SESSION['warning']) ?></div>
    <?php unset($_SESSION['warning']); ?>
<?php endif; ?>

<h2>Butiran Permohonan #<?= $request['id'] ?></h2>

<!-- ========================================== -->
<!--  🔥 KUOTA METER (PROGRESS BAR) UNTUK STAFF -->
<!-- ========================================== -->
<?php 
$remaining = max(0, $kuota - $filledCount);
$percent = $kuota > 0 ? round(($filledCount / $kuota) * 100, 0) : 0;
$isComplete = ($filledCount >= $kuota);
?>
<div style="background: #f8f9fa; padding: 15px 20px; border-radius: 6px; margin-bottom: 20px; border: 1px solid #dee2e6;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <div>
            <strong style="font-size: 1rem;">📊 Kuota Pelatih</strong>
            <span style="margin-left: 15px; font-weight: 600;">
                <?= $filledCount ?> / <?= $kuota ?> 
                <span style="font-weight: 400; color: var(--gray-600);">(<?= $percent ?>%)</span>
            </span>
        </div>
        <div>
            <?php if ($isComplete): ?>
                <span style="background: var(--success); color: #fff; padding: 4px 16px; border-radius: 20px; font-weight: 600; font-size: 0.85rem;">
                    ✅ Kuota Penuh
                </span>
            <?php else: ?>
                <span style="background: var(--warning); color: #fff; padding: 4px 16px; border-radius: 20px; font-weight: 600; font-size: 0.85rem;">
                    ⚠️ Baki <?= $remaining ?> slot lagi
                </span>
            <?php endif; ?>
        </div>
    </div>
    <!-- Progress Bar -->
    <div style="width: 100%; height: 10px; background: #e9ecef; border-radius: 10px; margin-top: 10px; overflow: hidden;">
        <div style="width: <?= min(100, $percent) ?>%; height: 100%; background: <?= $isComplete ? 'var(--success)' : ($percent >= 50 ? 'var(--warning)' : 'var(--danger)') ?>; border-radius: 10px; transition: width 0.5s ease;">
        </div>
    </div>
    <!-- Pecahan Status (Ringkasan) -->
    <div style="display: flex; flex-wrap: wrap; gap: 15px; margin-top: 8px; font-size: 0.8rem; color: var(--gray-600);">
        <span>⏳ <strong>Menunggu Tindakan:</strong> <?= $stats['pending'] ?? 0 ?></span>
        <span>📤 <strong>Dihantar ke JOC:</strong> <?= $stats['submitted'] ?? 0 ?></span>
        <span>✅ <strong>Dilantik:</strong> <?= $stats['appointed'] ?? 0 ?></span>
        <!--<span>📄 <strong>Terima Tawaran:</strong> <?= $stats['accepted'] ?? 0 ?></span>-->
        <!--<span>💾 <strong>Simpanan:</strong> <?= $stats['saved'] ?? 0 ?></span>-->

    </div>
</div>

<!-- Statistik ringkas -->
<!--<div class="dashboard-stats" style="margin-bottom:20px;">
    <div class="stat-card"><div class="number"><?= $stats['total'] ?></div><div class="label">Jumlah Permohonan</div></div>
    <div class="stat-card"><div class="number"><?= $stats['pending'] ?></div><div class="label">Belum Ditindak</div></div>
    <div class="stat-card"><div class="number"><?= $stats['selected'] ?></div><div class="label">Terpilih</div></div>
    <div class="stat-card"><div class="number"><?= $stats['saved'] ?></div><div class="label">Simpanan</div></div>
    <div class="stat-card"><div class="number"><?= $stats['submitted'] ?></div><div class="label">Dihantar ke JOC</div></div>
    <div class="stat-card"><div class="number"><?= $stats['accepted'] ?></div><div class="label">Terima Tawaran</div></div>
    <div class="stat-card"><div class="number"><?= $stats['notinterested'] ?></div><div class="label">Tolak Tawaran</div></div>
    <div class="stat-card"><div class="number"><?= $stats['rejected'] ?></div><div class="label">Ditolak</div></div>
    <div class="stat-card"><div class="number"><?= $stats['cancelled'] ?></div><div class="label">❌ Dibatalkan</div></div>
</div>-->

<div class="table-responsive">
<table class="detail-table">
    <tr><th>Nama Pemohon</th><td><?= htmlspecialchars(strtoupper($request['applicant_name'])) ?></td></tr>
    <tr><th>Jawatan Pemohon</th><td><?= htmlspecialchars(strtoupper($request['applicant_position'])) ?></td></tr>
    <tr><th>No Telefon</th><td><?= htmlspecialchars(decryptData($request['applicant_phone'])) ?></td></tr>
    <tr><th>Emel</th><td><?= htmlspecialchars(decryptData($request['applicant_email'])) ?></td></tr>
    <tr><th>Fakulti/Pusat/Jabatan</th><td><?= htmlspecialchars(strtoupper($request['faculty'])) ?></td></tr>
    <tr><th>Nama Projek / Latihan</th><td><?= htmlspecialchars(strtoupper($request['project_name'])) ?></td></tr>
    <tr><th>Skop Kerja</th><td><?= htmlspecialchars(strtoupper($request['scope'])) ?></td></tr>
    <tr><th>Bilangan Pelatih</th><td><?= $request['number_needed'] ?></td></tr>
    <tr><th>Tarikh Lantikan</th><td><?= !empty($request['start_date']) ? date('d-m-2026', strtotime($request['start_date'])) : '-' ?></td></tr>
    <tr><th>Tarikh Akhir</th><td><?= !empty($request['end_date']) ? date('d-m-2026', strtotime($request['end_date'])) : '-' ?></td></tr>
    <tr><th>Tempat Bertugas</th><td><?= htmlspecialchars(strtoupper($request['place'])) ?></td></tr>
    <tr><th>Elaun</th><td>RM 6/jam</td></tr>
    <tr><th>Nama Penyelia</th><td><?= htmlspecialchars(strtoupper($request['supervisor_name'] ?: '-')) ?></td></tr>
    <tr><th>Emel Penyelia</th><td><?= htmlspecialchars(decryptData($request['supervisor_email'] ?: '-')) ?></td></tr>
    <tr><th>Catatan Tugasan</th><td><?= nl2br(htmlspecialchars(strtoupper($request['notes']))) ?></td></tr>
    <tr><th>Tempoh Lantikan (Hari)</th><td><?= $request['duration_days'] ?></td></tr>
    <tr><th>Status Kelulusan</th><td><span class="badge badge-<?= $request['status'] ?>"><?= getRequestStatusLabel($request['status']) ?></span></td></tr>
    <?php if ($request['status'] == 'rejected' && !empty($request['reject_reason'])): ?>
    <tr>
        <th>Sebab Penolakan</th>
        <td style="background:#fce4ec; color:#b71c1c; font-weight:500;">
            <?= nl2br(htmlspecialchars(strtoupper($request['reject_reason']))) ?>
        </td>
    </tr>
    <?php endif; ?>
    <?php if ($request['poster_file']): ?>
    <tr><th>Poster Hebahan</th><td><a href="<?= BASE_URL ?>uploads/posters/<?= $request['poster_file'] ?>" class="btn btn-info">Lihat Poster</a></td></tr>
    <?php endif; ?>
</table>
</div>

<?php if ($request['status'] == 'approved'): ?>
    <!-- ========================================================== -->
    <!--  BAHAGIAN PENGURUSAN PROJEK (UNTUK STAFF SAHAJA)           -->
    <!-- ========================================================== -->
    <?php if (isStaff()): ?>
        <div style="margin-top:25px; border:1px solid var(--gray-200); border-radius:var(--border-radius); overflow:hidden;">
            <div style="background:var(--primary); color:#fff; padding:12px 20px; font-weight:600; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                <span>Pengurusan Projek</span>
                <?php if ($hasPoster): ?>
                    <span style="background:var(--success); color:#fff; padding:2px 14px; border-radius:20px; font-size:0.75rem; font-weight:400;">✅ Poster berjaya dimuat naik</span>
                <?php else: ?>
                    <span style="background:var(--warning); color:#fff; padding:2px 14px; border-radius:20px; font-size:0.75rem; font-weight:400;">⚠️ Poster belum dimuat naik</span>
                <?php endif; ?>
            </div>
            <div style="padding:20px;">
                <!-- STEP 1: UPLOAD POSTER -->
                <div style="margin-bottom:20px; padding:15px; background:var(--gray-50); border-radius:var(--border-radius); border-left:4px solid var(--warning);">
                    <h4 style="margin:0 0 8px 0; color:var(--primary);">1. Poster Hebahan</h4>
                    <?php if ($hasPoster): ?>
                        <div style="display:flex; flex-wrap:wrap; align-items:center; gap:15px;">
                            <?php
                            $ext = strtolower(pathinfo($request['poster_file'], PATHINFO_EXTENSION));
                            if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])): ?>
                                <div><img src="<?= BASE_URL ?>uploads/posters/<?= $request['poster_file'] ?>" alt="Poster" style="max-width:150px; max-height:150px; border-radius:6px; border:1px solid var(--gray-300);"></div>
                            <?php else: ?>
                                <div><a href="<?= BASE_URL ?>uploads/posters/<?= $request['poster_file'] ?>" target="_blank" class="btn btn-sm btn-info">📄 Lihat Poster (PDF)</a></div>
                            <?php endif; ?>
                            <div style="display:flex; flex-wrap:wrap; gap:8px;">
                                <form method="post" action="<?= BASE_URL ?>requests/upload_poster.php" enctype="multipart/form-data" style="display:inline; flex-wrap:wrap; gap:8px; align-items:center;">
                                    <input type="hidden" name="id" value="<?= $id ?>">
                                    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                                    <input type="file" name="poster" accept=".pdf,.jpg,.jpeg,.png" style="display:inline; width:auto; min-height:auto; padding:6px;">
                                    <button type="submit" class="btn btn-sm btn-warning">Ganti Poster</button>
                                </form>
                                <form method="post" action="<?= BASE_URL ?>requests/upload_poster.php" style="display:inline;">
                                    <input type="hidden" name="id" value="<?= $id ?>">
                                    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                                    <input type="hidden" name="remove" value="1">
                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Padam poster ini?')">Padam</button>
                                </form>
                            </div>
                        </div>
                    <?php else: ?>
                        <form method="post" action="<?= BASE_URL ?>requests/upload_poster.php" enctype="multipart/form-data" style="display:inline; flex-wrap:wrap; gap:10px; align-items:center;">
                            <input type="hidden" name="id" value="<?= $id ?>">
                            <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                            <input type="file" name="poster" accept=".pdf,.jpg,.jpeg,.png" required style="display:inline-block; width:auto; min-height:auto; padding:6px;">
                            <button type="submit" class="btn btn-sm btn-success">Muat Naik Poster</button>
                        </form>
                        <small style="display:block; color:var(--danger); margin-top:8px; font-weight:500;">Sila muat naik poster terlebih dahulu. <a href="https://www.canva.com/design/DAHMtBFUFFM/BFZ6u81d8WZLJ7oHrj-p1w/edit" target="_blank">Klik di sini untuk TEMPLATE POSTER</a></small>
                    <?php endif; ?>
                </div>
                <!-- STEP 2: PAUTAN -->
                <div style="margin-bottom:20px; padding:15px; background:<?= $hasPoster ? 'var(--gray-50)' : '#f8f8f8' ?>; border-radius:var(--border-radius); border-left:4px solid <?= $hasPoster ? 'var(--success)' : 'var(--gray-400)' ?>;">
                    <h4 style="margin:0 0 8px 0; color:var(--primary);">2. Pautan Permohonan Pelajar</h4>
                    <?php if ($hasPoster): ?>
                        <?php
                        if (empty($request['apply_token']) && $request['status'] == 'approved') {
                            $token = bin2hex(random_bytes(32));
                            $update = $pdo->prepare("UPDATE requests SET apply_token = ? WHERE id = ?");
                            $update->execute([$token, $id]);
                            $request['apply_token'] = $token;
                        }
                        ?>
                        <?php if (!empty($request['apply_token'])): ?>
                            <div style="display:inline; flex-wrap:wrap; align-items:center; gap:10px;">
                                <span id="copyMessage" style="color:var(--success); font-size:0.85rem; display:none;">✅ Disalin!</span>
                                <form method="post" action="<?= BASE_URL ?>requests/toggle_close.php" style="display:inline; margin-left: 15px;">
                                    <input type="hidden" name="id" value="<?= $id ?>">
                                    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                                    <button type="submit" class="btn <?= $request['is_closed'] ? 'btn-success' : 'btn-danger' ?>" style="padding:4px 16px; font-size:0.8rem;" onclick="return confirm('<?= $request['is_closed'] ? 'Buka' : 'Tutup' ?> permohonan ini?')">
                                        <?= $request['is_closed'] ? '🔓 Buka Permohonan' : '🔒 Tutup Permohonan' ?>
                                    </button>
                                </form>
                            </div>
                            <small style="display:block; color:var(--gray-600); margin-top:8px;">Status: <strong><?= $request['is_closed'] ? '🔒 Ditutup (Pelajar tidak boleh memohon)' : '🔓 Terbuka (Pelajar boleh memohon)' ?></strong></small>
                        <?php endif; ?>
                    <?php else: ?>
                        <p style="margin:0; color:var(--gray-500); font-style:italic;">Sila muat naik poster terlebih dahulu untuk mengaktifkan pautan.</p>
                    <?php endif; ?>
                </div>
                <!-- STEP 3: CLOCK IN/OUT -->
                <div style="padding:15px; background:<?= $hasPoster ? 'var(--gray-50)' : '#f8f8f8' ?>; border-radius:var(--border-radius); border-left:4px solid <?= $hasPoster ? 'var(--success)' : 'var(--gray-400)' ?>;">
                    <h4 style="margin:0 0 8px 0; color:var(--primary);">3. Kawalan Clock In/Out</h4>
                    <?php if ($hasPoster): ?>
                        <div style="display:inline; flex-wrap:wrap; align-items:center; gap:10px;">
                            <form method="post" action="<?= BASE_URL ?>requests/toggle_attendance.php" style="display:inline;">
                                <input type="hidden" name="id" value="<?= $id ?>">
                                <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                                <button type="submit" class="btn <?= $request['attendance_closed'] ? 'btn-success' : 'btn-danger' ?>" style="padding:4px 16px; font-size:0.8rem;" onclick="return confirm('<?= $request['attendance_closed'] ? 'Buka' : 'Tutup' ?> clock in/out untuk projek ini?')">
                                    <?= $request['attendance_closed'] ? '🔓 Buka Clock In/Out' : '🔒 Tutup Clock In/Out' ?>
                                </button>
                            </form>
                            <span style="font-size:0.85rem; margin-left: 15px; color:var(--gray-600);">Status: <strong><?= $request['attendance_closed'] ? '🔒 Ditutup' : '🔓 Dibuka' ?></strong></span>
                        </div>
                        <small style="display:block; color:var(--gray-600); margin-top:15px;">Clock In/Out secara default adalah <strong>DITUTUP</strong> selepas diluluskan. Buka jika pelajar perlu merekod kehadiran.</small>
                    <?php else: ?>
                        <p style="margin:0; color:var(--gray-500); font-style:italic;">Sila muat naik poster terlebih dahulu untuk mengaktifkan pautan.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <!-- ========================================================== -->

    <?php
    $stmtApps = $pdo->prepare("SELECT * FROM applications WHERE request_id = ? ORDER BY applied_at DESC");
    $stmtApps->execute([$id]);
    $apps = $stmtApps->fetchAll();
    ?>

    <?php if (count($apps) > 0): ?>
    <h3 style="margin-top:30px;">Senarai Pemohon</h3>
    <a href="<?= BASE_URL ?>requests/export_excel.php?type=senarai_pemohon&id=<?= urlencode($request['id']) ?>" class="btn btn-info btn-sm">Muat Turun Senarai Pemohon</a>
    <div class="table-responsive">
    <table class="table-view-applicants">
        <thead><tr><th>Nama</th><th>Matrik</th><th>PNGK</th><th>Kategori</th><th>Status</th><th>Profil</th><?php if (isStaff() || isAdmin() || isHQ()): ?><th>Tindakan</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($apps as $a): ?>
        <tr>
            <td><?= htmlspecialchars(strtoupper($a['name'])) ?></td>
            <td><?= htmlspecialchars($a['matric']) ?></td>
            <td><?= number_format($a['pngk'], 2) ?></td>
            <td><?= $a['category'] ?></td>
            <td><span class="badge badge-<?= $a['status'] ?>"><?= getAppStatusLabel($a['status']) ?></span></td>
            <td><a href="<?= BASE_URL ?>applications/view.php?id=<?= $a['id'] ?>" class="btn-action btn-view">Lihat Profil</a></td>
<td class="action-links" style="white-space:nowrap; min-width:120px;">
    <div style="display:inline-flex; flex-wrap:nowrap; gap:4px; align-items:center;">

        <!-- ===== STATUS PENDING ===== -->
        <?php if (isStaff() && $a['status'] == 'pending'): ?>
            <?php if (!$kuotaPenuh): ?>
                <button type="button" class="btn-action btn-select" style="padding:2px 8px; font-size:0.7rem;" onclick="validateQuota('select', <?= $a['id'] ?>, this)">Pilih</button>
            <?php else: ?>
                <span style="color:var(--danger); font-size:0.75rem; font-weight:500;">Kuota penuh</span>
            <?php endif; ?>
            <form method="post" action="<?= BASE_URL ?>applications/select.php" style="display:inline-block; margin:0;">
                <input type="hidden" name="id" value="<?= $a['id'] ?>">
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                <button type="submit" class="btn-action btn-reject" style="padding:2px 8px; font-size:0.7rem;">Tolak</button>
            </form>

        <!-- ===== STATUS SAVED ===== -->
        <?php elseif ($a['status'] == 'saved'): ?>
            <span class="badge badge-saved">Simpanan</span>
            <!-- Butang Buang untuk saved -->
            <form method="post" action="<?= BASE_URL ?>applications/select.php" style="display:inline-block; margin:0; padding:0;" 
                  onsubmit="return confirm('⚠️ Anda pasti mahu membuang pelajar ini daripada senarai simpanan?\n\nPelajar ini akan ditolak (status -> rejected) dan tidak boleh dipulihkan.')">
                <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                <input type="hidden" name="id" value="<?= $a['id'] ?>">
                <input type="hidden" name="action" value="reject">
                <button type="submit" class="btn-action btn-danger" style="padding:2px 8px; font-size:0.65rem; min-height:22px;" title="Buang daripada Simpanan">
                    🗑️ Buang
                </button>
            </form>

        <!-- ===== STATUS REJECTED ===== -->
        <?php elseif ($a['status'] == 'rejected'): ?>
            <span class="badge badge-rejected">Pelajar Ditolak</span>

        <!-- ===== STATUS SUBMITTED ===== -->
        <?php elseif ($a['status'] == 'submitted'): ?>
            <em>Surat Lantikan sedang diproses</em>
            <?php if (isAdmin() || (isStaff() && $request['user_id'] == $_SESSION['user_id'])): ?>
                <form method="post" action="<?= BASE_URL ?>applications/drop.php" style="display:inline-block; margin:0; padding:0;" onsubmit="return confirm('Anda pasti mahu menggugurkan tawaran untuk pelajar ini? Tindakan ini tidak boleh dibatalkan.');">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                    <input type="hidden" name="app_id" value="<?= $a['id'] ?>">
                    <button type="submit" class="btn-action btn-danger" style="padding:2px 8px; font-size:0.7rem;">Gugur</button>
                </form>
            <?php endif; ?>

        <!-- ===== STATUS OFFER_ACCEPTED ===== -->
        <?php elseif ($a['status'] == 'offer_accepted'): ?>
            <em>Sila Hantar ke JoC</em>

        <!-- ===== STATUS NOTINTERESTED ===== -->
        <?php elseif ($a['status'] == 'notinterested'): ?>
            <em>Pelajar Tolak Tawaran</em>

        <!-- ===== STATUS SELECTED ===== -->
        <?php elseif ($a['status'] == 'selected'): ?>
            <span class="badge badge-selected">Menunggu Tindakan Pelajar</span>
            <?php if (isAdmin() || (isStaff() && $request['user_id'] == $_SESSION['user_id'])): ?>
                <form method="post" action="<?= BASE_URL ?>applications/drop.php" style="display:inline-block; margin:0; padding:0;" onsubmit="return confirm('Anda pasti mahu menggugurkan tawaran untuk pelajar ini? Tindakan ini tidak boleh dibatalkan.');">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                    <input type="hidden" name="app_id" value="<?= $a['id'] ?>">
                    <button type="submit" class="btn-action btn-danger" style="padding:2px 8px; font-size:0.7rem;">Gugur</button>
                </form>
            <?php endif; ?>

        <!-- ===== STATUS APPOINTED ===== -->
        <?php elseif ($a['status'] == 'appointed'): ?>
            <span class="badge badge-appointed">Selesai - Berjaya Ditawarkan</span>
            <?php if (isAdmin() || (isStaff() && $request['user_id'] == $_SESSION['user_id'])): ?>
                <form method="post" action="<?= BASE_URL ?>applications/drop.php" style="display:inline-block; margin:0; padding:0;" onsubmit="return confirm('Anda pasti mahu menggugurkan tawaran untuk pelajar ini? Tindakan ini tidak boleh dibatalkan.');">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                    <input type="hidden" name="app_id" value="<?= $a['id'] ?>">
                    <button type="submit" class="btn-action btn-danger" style="padding:2px 8px; font-size:0.7rem;">Gugur</button>
                </form>
            <?php endif; ?>

        <!-- ===== STATUS ACCEPTED ===== -->
        <?php elseif ($a['status'] == 'accepted'): ?>
            <span class="badge badge-accepted">Diterima</span>
            <a href="<?= BASE_URL ?>applications/generate_docs.php?id=<?= $a['id'] ?>&type=akujanji" class="btn-action btn-info" style="padding:2px 6px; font-size:0.7rem;" title="Aku Janji">📄 Janji</a>
            <a href="<?= BASE_URL ?>applications/generate_docs.php?id=<?= $a['id'] ?>&type=akuan" class="btn-action btn-info" style="padding:2px 6px; font-size:0.7rem;" title="Akuan Terima">📄 Terima</a>
            <?php if (isAdmin() || (isStaff() && $request['user_id'] == $_SESSION['user_id'])): ?>
                <form method="post" action="<?= BASE_URL ?>applications/drop.php" style="display:inline-block; margin:0; padding:0;" onsubmit="return confirm('Anda pasti mahu menggugurkan tawaran untuk pelajar ini? Tindakan ini tidak boleh dibatalkan.');">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                    <input type="hidden" name="app_id" value="<?= $a['id'] ?>">
                    <button type="submit" class="btn-action btn-danger" style="padding:2px 8px; font-size:0.7rem;">Gugur</button>
                </form>
            <?php endif; ?>

        <!-- ===== STATUS CANCELLED ===== -->
        <?php elseif ($a['status'] == 'cancelled'): ?>
            <span class="badge badge-cancelled">❌ Dibatalkan (Projek Aktif)</span>

        <!-- ===== LAIN-LAIN ===== -->
        <?php else: ?>
            <em>--</em>
        <?php endif; ?>
    </div>
</td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

<?php if (isStaff()): ?>
    <p style="margin-top:15px; text-align:center; color:var(--gray-600);">
        ✅ Pelajar yang menerima tawaran akan secara automatik dihantar ke Jawatankuasa untuk pelantikan.
    </p>
<?php endif; ?>

    <?php else: ?>
    <div style="text-align:center; margin:20px 0;"><p>Tiada permohonan pelajar setakat ini.</p></div>
    <?php endif; ?>
<?php endif; ?>

<!-- ========== BUTANG LULUS/TOLAK UNTUK ADMIN ========== -->
<?php if (isAdmin() && $request['status'] == 'pending'): ?>
    <div style="margin-top:15px; padding:15px; background:var(--gray-100); border:1px solid var(--gray-300);">
        <h4 style="margin:0 0 12px 0;">⚡ Tindakan Pentadbir</h4>
        <div style="display:inline-flex; flex-wrap:wrap; gap:4px; align-items:center;">
            <form method="post" action="<?= BASE_URL ?>requests/approve.php" style="display:inline; margin:0; padding:0;">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
                <button type="submit" class="btn btn-success" style="padding:8px 18px; min-height:38px;" onclick="return confirm('Luluskan permohonan ini?')">✅ Luluskan</button>
            </form>
            <button type="button" class="btn btn-danger" style="padding:8px 18px; min-height:38px;" onclick="openRejectModal()">❌ Tolak</button>
        </div>
        <small style="display:block; color:var(--gray-600); margin-top:8px;">Tindakan ini akan menghantar notifikasi emel kepada pemohon.</small>
    </div>
<?php endif; ?>

<!-- ========================================== -->
<!--  BUTANG UBAH & BATAL (UNTUK ADMIN & STAFF) -->
<!-- ========================================== -->
<div style="text-align:center; margin:20px 0; display:flex; gap:10px; justify-content:center; flex-wrap:wrap;">
    <a href="<?= BASE_URL ?>requests/list.php" class="btn btn-secondary">Kembali ke Senarai</a>
    
    <?php
    // TUNJUK BUTANG UBAH & BATAL UNTUK ADMIN & STAFF PEMILIK
    $allowedAction = false;
    if (isAdmin()) {
        $allowedAction = true;
    } elseif (isStaff() && $request['user_id'] == $_SESSION['user_id']) {
        $allowedAction = true;
    }
    ?>
    <?php if ($allowedAction && $request['status'] != 'approved' && $request['status'] != 'rejected'): ?>
    
        <a href="<?= BASE_URL ?>requests/view.php?id=<?= $id ?>&edit=1" class="btn btn-warning">Ubah Permohonan</a>
    <div style="display:inline-block;">    
        <form method="post" action="<?= BASE_URL ?>requests/view.php?id=<?= $id ?>" onsubmit="return confirm('Anda pasti mahu membatalkan permohonan #<?= $id ?>? Tindakan ini tidak boleh dibatalkan.');">
            <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
            <input type="hidden" name="delete_request" value="1">
            <button type="submit" class="btn">Batal Permohonan</button>
        </form>
    </div>
    <?php endif; ?>
</div>

<!-- ========================================== -->
<!--  BORANG EDIT (APABILA ?edit=1)             -->
<!-- ========================================== -->
<?php if (isset($_GET['edit']) && $_GET['edit'] == 1 && $allowedAction): ?>
    <div style="margin-top:25px; border:1px solid var(--gray-300); border-radius:var(--border-radius); padding:20px; background:#fff8e1;">
        <h3 style="margin-top:0;">✏️ Ubah Permohonan #<?= $id ?></h3>

        <?php if (!empty($edit_error)): ?>
            <div class="error"><?= $edit_error ?></div>
        <?php endif; ?>

        <form method="post" action="<?= BASE_URL ?>requests/view.php?id=<?= $id ?>&edit=1" id="editForm">
            <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
            <input type="hidden" name="edit_request" value="1">

            <fieldset>
                <legend>Maklumat Pemohon</legend>
                <label>Nama Penuh <span style="color:var(--danger);">*</span>:</label>
                <input type="text" name="applicant_name" value="<?= htmlspecialchars($request['applicant_name']) ?>" required>

                <label>Jawatan <span style="color:var(--danger);">*</span>:</label>
                <input type="text" name="applicant_position" value="<?= htmlspecialchars($request['applicant_position']) ?>" required>

                <label>No Telefon <span style="color:var(--danger);">*</span>:</label>
                <input type="text" name="applicant_phone" value="<?= htmlspecialchars(decryptData($request['applicant_phone'])) ?>" required>

                <label>Emel <span style="color:var(--danger);">*</span>:</label>
                <input type="email" name="applicant_email" value="<?= htmlspecialchars(decryptData($request['applicant_email'])) ?>" required>

                <label>Fakulti <span style="color:var(--danger);">*</span>:</label>
                <input type="text" name="faculty" value="<?= htmlspecialchars($request['faculty']) ?>" required>
            </fieldset>

            <fieldset>
                <legend>Maklumat Jawatan</legend>
                <label>Nama Projek <span style="color:var(--danger);">*</span>:</label>
                <input type="text" name="project_name" value="<?= htmlspecialchars($request['project_name']) ?>" required>

                <label>Skop Kerja (1-3) <span style="color:var(--danger);">*</span>:</label>
                <div style="display:flex; flex-wrap:wrap; gap:10px; margin-bottom:10px;">
                    <?php
                    $currentScopes = array_map('trim', explode(',', $request['scope'] ?? ''));
                    foreach ($scopeOptions as $scope): ?>
                        <label style="display:flex; align-items:center; gap:5px; background:var(--gray-50); padding:6px 12px; border-radius:6px; border:1px solid var(--gray-300); cursor:pointer;">
                            <input type="checkbox" name="scope[]" value="<?= htmlspecialchars($scope) ?>" <?= in_array(strtoupper($scope), array_map('strtoupper', $currentScopes)) ? 'checked' : '' ?>>
                            <?= htmlspecialchars($scope) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <small style="display:block; color:var(--gray-600); margin-top:4px;">Minimum 1, maksimum 3.</small>

                <label>Bilangan Pelatih <span style="color:var(--danger);">*</span>:</label>
                <input type="number" name="number_needed" min="1" value="<?= $request['number_needed'] ?>" required>

                <label>Tarikh Mula <span style="color:var(--danger);">*</span>:</label>
                <input type="date" name="start_date" id="edit_start_date" value="<?= $request['start_date'] ?>" required>

                <label>Tarikh Akhir <span style="color:var(--danger);">*</span>:</label>
                <input type="date" name="end_date" id="edit_end_date" value="<?= $request['end_date'] ?>" required>

                <label>Tempoh (Hari) <span style="color:var(--danger);">*</span>:</label>
                <input type="number" name="duration_days" id="edit_duration_days" readonly style="background:#e9ecef;" value="<?= $request['duration_days'] ?>" required>

                <label>Tempat Bertugas <span style="color:var(--danger);">*</span>:</label>
                <input type="text" name="place" value="<?= htmlspecialchars($request['place']) ?>" required>

                <label>Nama Penyelia:</label>
                <input type="text" name="supervisor_name" value="<?= htmlspecialchars($request['supervisor_name']) ?>">

                <label>Emel Penyelia:</label>
                <input type="email" name="supervisor_email" value="<?= htmlspecialchars(decryptData($request['supervisor_email'])) ?>">

                <label>Catatan <span style="color:var(--danger);">*</span>:</label>
                <textarea name="notes" rows="4" required><?= htmlspecialchars($request['notes']) ?></textarea>
            </fieldset>

            <div style="text-align:center; margin:20px 0; display:flex; gap:10px; justify-content:center; flex-wrap:wrap;">
                <button type="submit" id="editSubmitBtn" class="btn btn-primary">Kemaskini</button>
                <a href="<?= BASE_URL ?>requests/view.php?id=<?= $id ?>" class="btn btn-secondary">Batal</a>
            </div>
        </form>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const startInput = document.getElementById('edit_start_date');
        const endInput = document.getElementById('edit_end_date');
        const durationInput = document.getElementById('edit_duration_days');

        function calculateDuration() {
            const start = new Date(startInput.value);
            const end = new Date(endInput.value);
            if (startInput.value && endInput.value && end > start) {
                const diffTime = Math.abs(end - start);
                const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
                durationInput.value = diffDays;
            } else {
                durationInput.value = '';
            }
        }

        startInput.addEventListener('change', calculateDuration);
        endInput.addEventListener('change', calculateDuration);

        var form = document.getElementById('editForm');
        var submitBtn = document.getElementById('editSubmitBtn');
        var isSubmitting = false;
        form.addEventListener('submit', function(e) {
            if (isSubmitting) {
                e.preventDefault();
                return false;
            }
            var checked = document.querySelectorAll('#editForm input[name="scope[]"]:checked');
            if (checked.length < 1) {
                alert('Sila pilih sekurang-kurangnya 1 skop kerja.');
                return false;
            }
            if (checked.length > 3) {
                alert('Anda hanya boleh memilih maksimum 3 skop kerja.');
                return false;
            }
            isSubmitting = true;
            submitBtn.disabled = true;
            submitBtn.textContent = '⏳ Sedang diproses...';
            setTimeout(function() {
                isSubmitting = false;
                submitBtn.disabled = false;
                submitBtn.textContent = '💾 Simpan Perubahan';
            }, 10000);
            return true;
        });
    });
    </script>
<?php endif; ?>
<!-- ========================================== -->

<!-- ========================================== -->
<!--  MODAL REJECT REASON                       -->
<!-- ========================================== -->
<div id="rejectModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center; backdrop-filter:blur(3px);">
    <div style="background:#fff; max-width:500px; width:90%; border-radius:12px; padding:25px 30px; box-shadow:0 20px 60px rgba(0,0,0,0.3); position:relative; animation:fadeInUp 0.3s ease;">
        <h3 style="margin-top:0; color:var(--danger);">❌ Tolak Permohonan</h3>
        <p style="margin-bottom:15px; color:var(--gray-600);">Sila nyatakan sebab penolakan:</p>
        <form method="post" action="<?= BASE_URL ?>requests/approve.php" id="rejectForm">
            <input type="hidden" name="id" value="<?= $id ?>">
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
            <input type="hidden" name="reject_reason" id="rejectReasonInputModal">
            <textarea id="rejectReasonText" rows="4" style="width:100%; padding:10px; border-radius:6px; border:1px solid var(--gray-300); font-family:inherit; font-size:14px; resize:vertical;" placeholder="Contoh: Permohonan tidak lengkap, dokumen sokongan tidak mencukupi, dsb."></textarea>
            <div style="display:flex; gap:10px; justify-content:flex-end; margin-top:15px;">
                <button type="button" onclick="closeRejectModal()" class="btn btn-secondary" style="padding:8px 25px;">Batal</button>
                <button type="submit" class="btn btn-danger" style="padding:8px 25px;" onclick="return submitReject()">Tolak Permohonan</button>
            </div>
        </form>
    </div>
</div>

<style>
@keyframes fadeInUp {
    from { opacity:0; transform:translateY(20px); }
    to { opacity:1; transform:translateY(0); }
}
</style>

<script>
function openRejectModal() {
    document.getElementById('rejectModal').style.display = 'flex';
    document.getElementById('rejectReasonText').value = '';
    document.getElementById('rejectReasonText').focus();
}
function closeRejectModal() {
    document.getElementById('rejectModal').style.display = 'none';
}
function submitReject() {
    var reason = document.getElementById('rejectReasonText').value.trim();
    if (!reason) {
        alert('Sila masukkan sebab penolakan.');
        document.getElementById('rejectReasonText').focus();
        return false;
    }
    document.getElementById('rejectReasonInputModal').value = reason;
    return confirm('Anda pasti mahu menolak permohonan ini dengan sebab: "' + reason + '"?');
}
document.getElementById('rejectModal').addEventListener('click', function(e) {
    if (e.target === this) closeRejectModal();
});

// ============================================
//  🔥 KUOTA VALIDATION (SMART SELECT) - DIPERBAIKI
// ============================================
var kuotaPenuh = <?= $kuotaPenuh ? 'true' : 'false' ?>;
var kuota = <?= $kuota ?>;
var filledCount = <?= $filledCount ?>;

function validateQuota(action, appId, buttonElement) {
    if (action !== 'select') {
        // Jika tolak, terus proceed
        processStudent(action, appId, buttonElement);
        return;
    }
    
    // 🔥 Kira baki kuota
    var remainingSlots = kuota - filledCount;
    
    // Semak sama ada kuota penuh
    if (kuotaPenuh) {
        alert('⚠️ Kuota pelatih telah penuh (' + kuota + '/' + kuota + ').\n\nAnda TIDAK BOLEH memilih pelajar baru. Pelajar ini akan kekal dalam senarai.');
        return;
    }
    
    // 🔥 Jika baki tinggal 1 atau 2, beri amaran
    if (remainingSlots <= 2 && remainingSlots > 0) {
        if (!confirm('⚠️ PERHATIAN: Kuota hampir penuh! Baki hanya ' + remainingSlots + ' slot.\n\nPelajar yang dipilih selepas kuota penuh akan menjadi SIMPANAN (saved).\n\nAdakah anda pasti mahu meneruskan?')) {
            return;
        }
    }
    
    // Confirmation biasa
    var confirmMsg = 'Pilih pelajar ini? (Baki kuota: ' + remainingSlots + ')';
    if (!confirm(confirmMsg)) return;
    
    processStudent(action, appId, buttonElement);
}

// ============================================
//  AJAX SELECT/REJECT STUDENT (TANPA RELOAD)
// ============================================
function processStudent(action, appId, buttonElement) {
    if (buttonElement.disabled) return;
    var confirmMsg = (action === 'select') ? 'Pilih pelajar ini?' : 'Tolak pelajar ini? Tindakan ini tidak boleh dibatalkan.';
    if (!confirm(confirmMsg)) return;
    buttonElement.disabled = true;
    buttonElement.textContent = '⏳ Memproses...';
    var csrfToken = document.querySelector('input[name="csrf_token"]').value;
    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?= BASE_URL ?>applications/select.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        if (xhr.status === 200) {
            var row = buttonElement.closest('tr');
            var statusCell = row.querySelector('.status-badge');
            if (!statusCell) {
                statusCell = row.querySelector('td:nth-child(5)');
            }
            if (action === 'select') {
                try {
                    var res = JSON.parse(xhr.responseText);
                    if (res.status) {
                        var badge = row.querySelector('.badge');
                        if (badge) {
                            badge.className = 'badge badge-' + res.status;
                            badge.textContent = res.label;
                        }
                    }
                } catch (e) {}
                showToast('✅ Berjaya! Status pelajar telah dikemaskini.', 'success');
                setTimeout(function() { location.reload(); }, 1000);
            } else {
                statusCell.innerHTML = '<span class="badge badge-rejected">Ditolak</span>';
                var actionCell = row.querySelector('.action-links');
                if (actionCell) actionCell.innerHTML = '<span class="badge badge-rejected">❌ Ditolak</span>';
                showToast('✅ Pelajar berjaya ditolak.', 'success');
                setTimeout(function() { location.reload(); }, 1000);
            }
        } else {
            showToast('❌ Ralat berlaku. Sila cuba lagi.', 'error');
            buttonElement.disabled = false;
            buttonElement.textContent = (action === 'select') ? 'Pilih' : 'Tolak';
        }
    };
    xhr.onerror = function() {
        showToast('❌ Ralat sambungan. Sila cuba lagi.', 'error');
        buttonElement.disabled = false;
        buttonElement.textContent = (action === 'select') ? 'Pilih' : 'Tolak';
    };
    var params = 'id=' + encodeURIComponent(appId) + '&action=' + encodeURIComponent(action) + '&csrf_token=' + encodeURIComponent(csrfToken);
    xhr.send(params);
}

function showToast(message, type) {
    var container = document.getElementById('toastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toastContainer';
        container.style.cssText = 'position:fixed; top:20px; right:20px; z-index:9999; display:flex; flex-direction:column; gap:10px;';
        document.body.appendChild(container);
    }
    var toast = document.createElement('div');
    toast.style.cssText = 'padding:15px 25px; border-radius:8px; color:#fff; font-weight:500; box-shadow:0 4px 15px rgba(0,0,0,0.15); animation:slideInRight 0.4s ease; min-width:280px; max-width:450px;';
    if (type === 'success') toast.style.background = '#24941c';
    else if (type === 'error') toast.style.background = '#d32f2f';
    else toast.style.background = '#1976d2';
    toast.textContent = message;
    container.appendChild(toast);
    setTimeout(function() {
        toast.style.opacity = '0';
        toast.style.transition = 'opacity 0.5s ease';
        setTimeout(function() { if (toast.parentNode) toast.parentNode.removeChild(toast); }, 500);
    }, 3000);
}

var style = document.createElement('style');
style.textContent = `@keyframes slideInRight { from { opacity: 0; transform: translateX(100%); } to { opacity: 1; transform: translateX(0); } }`;
document.head.appendChild(style);

function copyLink() {
    const link = document.getElementById('applyLink');
    if (!link) return;
    const linkUrl = link.href;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(linkUrl).then(() => showCopyMessage()).catch(() => fallbackCopy(linkUrl));
    } else fallbackCopy(linkUrl);
}
function fallbackCopy(text) {
    const textArea = document.createElement('textarea');
    textArea.value = text;
    textArea.style.position = 'fixed';
    textArea.style.left = '-9999px';
    textArea.style.top = '-9999px';
    document.body.appendChild(textArea);
    textArea.select();
    try {
        document.execCommand('copy');
        showCopyMessage();
    } catch (err) {
        alert('Gagal menyalin pautan. Sila salin secara manual.');
    }
    document.body.removeChild(textArea);
}
function showCopyMessage() {
    const msg = document.getElementById('copyMessage');
    if (msg) {
        msg.style.display = 'inline';
        setTimeout(() => { msg.style.display = 'none'; }, 2000);
    }
}
</script>

<?php include '../includes/footer.php'; ?>