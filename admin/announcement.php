<?php
require_once '../includes/config.php';
if (!isAdmin()) redirect('../login.php');

$message = '';
$error = '';

// Proses upload
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['upload'])) {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) die("CSRF token tidak sah.");
    
    $title = trim($_POST['title'] ?? '');
    $msg = trim($_POST['message'] ?? '');
    
    if (empty($title)) {
        $error = "Sila masukkan tajuk.";
    } else {
        $imageFile = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] == UPLOAD_ERR_OK) {
            $imageFile = uploadFile($_FILES['image'], '../uploads/announcements/');
            if (!$imageFile) {
                $error = "Gagal muat naik gambar. Format: JPG, PNG, GIF (max 2MB).";
            }
        }
        
        if (empty($error)) {
            $stmt = $pdo->prepare("INSERT INTO announcements (title, message, image_file) VALUES (?, ?, ?)");
            $stmt->execute([$title, $msg, $imageFile]);
            logActivity('ANNOUNCEMENT_UPLOAD', "Admin upload announcement: $title");
            $message = "✅ Announcement berjaya dimuat naik.";
        }
    }
}

// Proses padam
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("SELECT image_file FROM announcements WHERE id = ?");
    $stmt->execute([$id]);
    $ann = $stmt->fetch();
    if ($ann && $ann['image_file']) {
        @unlink('../uploads/announcements/' . $ann['image_file']);
    }
    $stmt = $pdo->prepare("DELETE FROM announcements WHERE id = ?");
    $stmt->execute([$id]);
    $_SESSION['success_message'] = "Announcement dipadam.";
    redirect('admin/announcement.php');
}

// Dapatkan senarai
$stmt = $pdo->query("SELECT * FROM announcements ORDER BY created_at DESC");
$announcements = $stmt->fetchAll();

include '../includes/header.php';
?>
<h2>📢 Urus Announcement</h2>

<?php if ($message): ?>
    <div class="success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<!-- Borang Upload -->
<div class="card" style="margin-bottom:30px;">
    <h3>Muat Naik Announcement Baharu</h3>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
        <input type="hidden" name="upload" value="1">
        
        <label>Tajuk <span style="color:var(--danger);">*</span>:</label>
        <input type="text" name="title" required>
        
        <label>Mesej (optional):</label>
        <textarea name="message" rows="3"></textarea>
        
        <label>Gambar (JPG/PNG/GIF):</label>
        <input type="file" name="image" accept=".jpg,.jpeg,.png,.gif">
        <small style="display:block; color:var(--gray-600);">Saiz maksimum 2MB. Biarkan kosong jika tiada gambar.</small>
        
        <button type="submit" class="btn btn-primary">Muat Naik</button>
    </form>
</div>

<!-- Senarai Announcement -->
<h3>Senarai Announcement</h3>
<div class="table-responsive">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Gambar</th>
                <th>Tajuk</th>
                <th>Mesej</th>
                <th>Status</th>
                <th>Tarikh</th>
                <th>Tindakan</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($announcements as $ann): ?>
            <tr>
                <td><?= $ann['id'] ?></td>
                <td>
                    <?php if ($ann['image_file']): ?>
                        <img src="<?= BASE_URL ?>uploads/announcements/<?= $ann['image_file'] ?>" style="width:60px; height:60px; object-fit:cover; border-radius:4px;">
                    <?php else: ?>
                        <span style="color:var(--gray-400);">Tiada</span>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($ann['title']) ?></td>
                <td><?= nl2br(htmlspecialchars($ann['message'])) ?></td>
                <td>
                    <span class="badge badge-<?= $ann['is_active'] ? 'success' : 'danger' ?>">
                        <?= $ann['is_active'] ? 'Aktif' : 'Tidak Aktif' ?>
                    </span>
                </td>
                <td><?= date('d/m/Y', strtotime($ann['created_at'])) ?></td>
                <td>
                    <a href="?delete=<?= $ann['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Padam announcement ini?')">🗑️</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php include '../includes/footer.php'; ?>