<?php
require_once '../includes/config.php';
if (!isLoggedIn()) redirect('login.php');

$id = $_GET['id'] ?? 0;
if (!$id) die("ID pelajar tidak sah.");

$stmt = $pdo->prepare("SELECT a.*, r.project_name, r.faculty as request_faculty, r.status as request_status, r.id as request_id, u.name as staff_name 
                       FROM applications a 
                       JOIN requests r ON a.request_id = r.id 
                       JOIN users u ON r.user_id = u.id 
                       WHERE a.id = ?");
$stmt->execute([$id]);
$student = $stmt->fetch();

// Decrypt sensitive data
if ($student) {
    $student['email'] = decryptData($student['email']);
    $student['phone'] = decryptData($student['phone']);
    $student['ic'] = decryptData($student['ic']);
    $student['bank_account'] = decryptData($student['bank_account']);
}

if (!$student) die("Data pelajar tidak dijumpai.");

if (isAdmin()) {
    // Admin bebas
} elseif (isHQ()) {
    if ($student['request_status'] != 'approved') {
        die('Anda hanya boleh melihat profil pelajar untuk projek yang diluluskan.');
    }
} elseif (isStaff()) {
    $stmtCheck = $pdo->prepare("SELECT user_id FROM requests WHERE id = ?");
    $stmtCheck->execute([$student['request_id']]);
    $reqOwner = $stmtCheck->fetchColumn();
    if ($reqOwner != $_SESSION['user_id']) {
        die("Anda tidak dibenarkan melihat profil ini.");
    }
} elseif (isStudent()) {
    if ($student['user_id'] != $_SESSION['user_id']) {
        die("Anda tidak dibenarkan melihat profil pelajar lain.");
    }
} else {
    die("Akses ditolak.");
}

include '../includes/header.php';
?>

<style>
.badge-saved {
    background: #fff3e0;
    color: #e65100;
}
</style>

<h2>Profil / Butiran Pelajar</h2>

<div class="card" style="max-width:800px; margin:auto;">
    <h3 style="margin-top:0; border-bottom:1px solid #eee; padding-bottom:10px;">Maklumat Pelajar</h3>
    <table class="detail-table" style="width:100%;">
        <tr><th style="width:30%;">Nama Penuh</th><td><?= htmlspecialchars($student['name']) ?></td></tr>
        <tr><th>No. Matrik</th><td><?= htmlspecialchars($student['matric']) ?></td></tr>
        <tr><th>No. Kad Pengenalan</th><td><?= htmlspecialchars(decryptData($student['ic'])) ?></td></tr>
        <tr><th>No. Telefon</th><td><?= htmlspecialchars(decryptData($student['phone'])) ?></td></tr>
        <tr><th>Emel</th><td><?= htmlspecialchars(decryptData($student['email'])) ?></td></tr>
        <tr><th>Fakulti</th><td><?= htmlspecialchars($student['faculty']) ?></td></tr>
<tr>
    <th>Semester / Tahun</th>
<td><?= getSemesterLabel($student['semester']) ?> / Tahun <?= htmlspecialchars($student['year_of_study']) ?></td>
</tr>
        <tr><th>PNGK Semasa</th><td><?= htmlspecialchars($student['pngk']) ?></td></tr>
        <tr><th>Kategori Golongan</th><td><span class="badge badge-info"><?= htmlspecialchars($student['category']) ?></span></td></tr>
        <tr><th>No. Akaun Bank</th><td><?= htmlspecialchars(decryptData($student['bank_account'])) ?></td></tr>
        <tr>
            <th>Penyata Bank</th>
            <td>
                <?php if ($student['bank_statement_file']): ?>
                    <a href="<?= BASE_URL ?>uploads/bank_statements/<?= $student['bank_statement_file'] ?>" target="_blank" class="btn btn-sm btn-info">Papar Dokumen</a>
                <?php else: ?>
                    <span style="color:red;">Tiada fail</span>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <h3 style="margin-top:30px; border-bottom:1px solid #eee; padding-bottom:10px;">Maklumat Permohonan</h3>
    <table class="detail-table" style="width:100%;">
        <tr><th style="width:30%;">Projek Dipohon</th><td><strong><?= htmlspecialchars($student['project_name']) ?></strong></td></tr>
        <tr><th>Nama Staf Pengurus</th><td><?= htmlspecialchars($student['staff_name']) ?></td></tr>
        <tr><th>Status Permohonan</th><td>
            <?php 
            $statusLabel = getAppStatusLabel($student['status']);
            $badgeClass = $student['status'];
            if ($student['status'] == 'saved') {
                $badgeClass = 'saved';
            }
            ?>
            <span class="badge badge-<?= $badgeClass ?>"><?= $statusLabel ?></span>
        </td></tr>
        <tr><th>Tarikh Mohon</th><td><?= date('d/m/Y h:i A', strtotime($student['applied_at'])) ?></td></tr>
        
        <?php if (in_array($student['status'], ['accepted', 'appointed'])): ?>
        <tr>
            <th>Log Kehadiran (Terkini)</th>
            <td>
                <div style="display:flex; flex-wrap:wrap; gap:8px; justify-content:center;">
                    <?php if (isAdmin() || isHQ()): ?>
                        <a href="<?= BASE_URL ?>clock.php?project_id=<?= $student['request_id'] ?>" class="btn btn-sm btn-primary">📋 Lihat Log Bertugas (Semua Pelajar)</a>
                    <?php else: ?>
                        <a href="<?= BASE_URL ?>clock.php?id=<?= $student['id'] ?>" class="btn btn-sm btn-primary">📋 Lihat Log Bertugas (Individu)</a>
                    <?php endif; ?>
                    
                    <?php if (isStaff()): ?>
                        <!-- <a href="<?= BASE_URL ?>admin/edit_attendance.php?id=<?= $student['id'] ?>" class="btn btn-sm btn-warning">✏️ Ubah Jam</a> -->
                    <?php endif; ?>
                    
                    <?php if (isAdmin() || isHQ() || isStaff()): ?>
                        <a href="<?= BASE_URL ?>admin/download_attendance_pdf.php?type=student&id=<?= $student['id'] ?>" target="_blank" class="btn btn-sm btn-success">📄 Cetak Kehadiran</a>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
        <?php endif; ?>
    </table>

    <?php if (in_array($student['status'], ['accepted', 'appointed'])): ?>
        <div style="background:#e8f5e9; padding:15px; border-radius:6px; margin-top:20px; border:1px solid #c8e6c9;">
            <h4 style="margin-top:0; color:var(--success);">📑 Dokumen Pengesahan Pelajar</h4>
            <p style="font-size:0.9rem; margin-bottom:10px;">Pelajar ini telah menerima tawaran. Anda boleh memuat turun dokumen sokongan berikut:</p>
            <a href="<?= BASE_URL ?>applications/generate_docs.php?id=<?= $student['id'] ?>&type=akuan" class="btn btn-sm btn-success">📄 Muat Turun Akuan Terima (.docx)</a>
            <a href="<?= BASE_URL ?>applications/generate_docs.php?id=<?= $student['id'] ?>&type=akujanji" class="btn btn-sm btn-success">📄 Muat Turun Aku Janji (.docx)</a>
        </div>
    <?php endif; ?>
</div>

<!-- <div style="text-align:center; margin:20px 0;">
    <a href="<?= BASE_URL . (isStudent() ? 'dashboard.php' : 'requests/view.php?id=' . $student['request_id']) ?>" class="btn btn-secondary">
        <?= isStudent() ? 'Kembali ke Dashboard' : 'Kembali ke Projek' ?>
    </a>
</div> -->

<?php if (isStudent() && $student['user_id'] == $_SESSION['user_id'] && $student['status'] == 'pending'): ?>
    <div style="text-align:center; margin:20px 0;">
        <a href="<?= BASE_URL ?>applications/edit.php?id=<?= $student['id'] ?>" class="btn btn-warning">✏️ Ubah Permohonan</a>
    </div>
<?php endif; ?>
<?php include '../includes/footer.php'; ?>