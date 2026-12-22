<?php
require_once '../includes/config.php';
if (!isStudent()) redirect('login.php');

$id = (int)($_GET['id'] ?? 0);
if (!$id) die("ID permohonan tidak sah.");

// Semak permohonan milik student
$stmt = $pdo->prepare("SELECT a.*, r.project_name, r.user_id as staff_user_id 
                       FROM applications a 
                       JOIN requests r ON a.request_id = r.id 
                       WHERE a.id = ? AND a.user_id = ?");
$stmt->execute([$id, $_SESSION['user_id']]);
$app = $stmt->fetch();
if (!$app) die("Permohonan tidak dijumpai atau anda tidak dibenarkan.");

// Semak status - hanya boleh terima jika status 'appointed'
if ($app['status'] != 'appointed') {
    die("Status permohonan anda tidak membenarkan tindakan ini. Sila hubungi pihak JOC.");
}
if ($app['appointment_letter_generated'] != 1) {
    die("Surat lantikan belum dikeluarkan. Sila hubungi pihak JOC.");
}
if ($app['status'] == 'accepted') {
    die("Anda telah menerima tawaran ini.");
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }

    // 🔥 SEMAK SAMA ADA PELAJAR SUDAH ADA PERMOHONAN AKTIF LAIN
    $active = hasActiveApplication($pdo, $_SESSION['user_id']);
    if ($active && $active['id'] != $id) {
        $_SESSION['error_message'] = "⚠️ Anda sudah mempunyai permohonan aktif untuk projek <strong>" . htmlspecialchars($active['project_name']) . "</strong>. Sila selesaikan projek tersebut sebelum menerima tawaran baharu.";
        redirect('dashboard.php');
    }

    // Jana dokumen
    $files = generateAcceptanceDocuments($id);
    if (!$files) {
        die("Gagal menjana dokumen penerimaan. Sila cuba lagi.");
    }

    // Kemaskini status ke 'accepted'
    $update = $pdo->prepare("UPDATE applications SET status = 'accepted', accepted_at = NOW(), hours_worked = 0 WHERE id = ?");
    $update->execute([$id]);

    // 🔥 BATALKAN SEMUA PERMOHONAN LAIN
    cancelOtherApplications($pdo, $_SESSION['user_id'], $id);

    logActivity('ACCEPT_OFFER', "Pelajar {$app['name']} (ID: {$app['id']}) menerima tawaran untuk projek {$app['project_name']}");

    $_SESSION['success_message'] = "✅ Anda telah berjaya menerima tawaran. Dokumen penerimaan telah disimpan dalam sistem. Semua permohonan lain telah dibatalkan.";
    redirect('dashboard.php');
}

// Paparan halaman pengesahan (GET)
include '../includes/header.php';
?>
<h2>Pengesahan Penerimaan Tawaran</h2>

<div class="card">
    <h3>Butiran Tawaran</h3>
    <table class="detail-table">
        <tr><th>Nama Pelajar</th><td><?= htmlspecialchars($app['name']) ?></td></tr>
        <tr><th>No. Matrik</th><td><?= htmlspecialchars($app['matric']) ?></td></tr>
        <tr><th>Projek</th><td><?= htmlspecialchars($app['project_name']) ?></td></tr>
        <tr><th>Status</th><td><span class="badge badge-appointed">Dilantik (Menunggu Pengesahan)</span></td></tr>
    </table>

    <p style="margin-top:20px;">
        Sila pastikan semua maklumat di atas adalah tepat. Dengan mengklik butang <strong>"Setuju Terima"</strong>, 
        anda bersetuju dengan syarat-syarat lantikan dan dua dokumen berikut akan dijana secara automatik:
    </p>
    <ul style="margin-left:20px;">
        <li><strong>Akuan Penerimaan Lantikan</strong></li>
        <li><strong>Aku Janji Pelatih MySISWA@JoC</strong></li>
    </ul>

    <form method="post" action="<?= BASE_URL ?>applications/accept.php?id=<?= $id ?>">
        <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
        <div style="text-align:center; margin:20px 0;">
            <button type="submit" class="btn btn-success" onclick="return confirm('Anda pasti ingin menerima tawaran ini?')">✅ Setuju Terima</button>
            <a href="<?= BASE_URL ?>dashboard.php" class="btn btn-secondary">Batal</a>
        </div>
    </form>
</div>

<?php include '../includes/footer.php'; ?>