<?php
require_once '../includes/config.php';
if (!isStudent()) redirect('../login.php');

$id = (int)($_GET['id'] ?? 0);
if (!$id) die("ID permohonan tidak sah.");

// Semak pemilikan dan status (hanya pending atau saved boleh diubah)
$stmt = $pdo->prepare("SELECT a.*, r.user_id as staff_user_id, r.project_name FROM applications a JOIN requests r ON a.request_id = r.id WHERE a.id = ? AND a.user_id = ?");
$stmt->execute([$id, $_SESSION['user_id']]);
$app = $stmt->fetch();
if (!$app) die("Permohonan tidak dijumpai atau anda tidak dibenarkan.");
if (!in_array($app['status'], ['pending', 'saved'])) {
    die("Permohonan ini sudah diproses dan tidak boleh diubah.");
}

// Decrypt data
$app['ic'] = decryptData($app['ic']);
$app['phone'] = decryptData($app['phone']);
$app['email'] = decryptData($app['email']);
$app['bank_account'] = decryptData($app['bank_account']);

$error = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) die("CSRF token tidak sah.");
    
    $data = [
        'name' => trim($_POST['name']),
        'matric' => trim($_POST['matric']),
        'ic' => trim($_POST['ic']),
        'phone' => trim($_POST['phone']),
        'email' => trim($_POST['email']),
        'semester' => (int)$_POST['semester'],
        'year_of_study' => (int)$_POST['year_of_study'],
        'pngk' => (float)$_POST['pngk'],
        'faculty' => trim($_POST['faculty']),
        'category' => trim($_POST['category']),
        'bank_name' => trim($_POST['bank_name']),
        'bank_account' => trim($_POST['bank_account'])
    ];
    
    // Validation
    $errors = [];
    if (empty($data['name'])) $errors[] = "Nama wajib diisi.";
    if (empty($data['matric'])) $errors[] = "No. Matrik wajib diisi.";
    if (empty($data['ic'])) $errors[] = "No. IC wajib diisi.";
    if (empty($data['phone'])) $errors[] = "No. Telefon wajib diisi.";
    if (empty($data['email']) || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = "Emel sah wajib diisi.";
    if (!in_array($data['semester'], [1,2,3])) $errors[] = "Semester tidak sah.";
    if (!in_array($data['year_of_study'], [1,2,3,4,5])) $errors[] = "Tahun pengajian tidak sah.";
    if ($data['pngk'] < 2.50 || $data['pngk'] > 4.00) $errors[] = "PNGK antara 2.50 dan 4.00.";
    if (empty($data['faculty'])) $errors[] = "Fakulti wajib diisi.";
    if (!in_array($data['category'], ['B40','M40','T20','OKU'])) $errors[] = "Kategori tidak sah.";
    if (empty($data['bank_name'])) $errors[] = "Bank wajib diisi.";
    if (empty($data['bank_account'])) $errors[] = "No. Akaun Bank wajib diisi.";
    
    if (empty($errors)) {
        // Update application
        $updateApp = $pdo->prepare("
            UPDATE applications SET 
                name = ?, matric = ?, ic = ?, phone = ?, email = ?,
                semester = ?, year_of_study = ?, pngk = ?, faculty = ?,
                category = ?, bank_name = ?, bank_account = ?
            WHERE id = ?
        ");
        $updateApp->execute([
            $data['name'],
            $data['matric'],
            encryptData($data['ic']),
            encryptData($data['phone']),
            encryptData($data['email']),
            $data['semester'],
            $data['year_of_study'],
            $data['pngk'],
            $data['faculty'],
            $data['category'],
            $data['bank_name'],
            encryptData($data['bank_account']),
            $id
        ]);
        
        // Also update user profile to keep consistent
        $updateUser = $pdo->prepare("
            UPDATE users SET 
                name = ?, matric = ?, ic = ?, phone = ?, email = ?,
                semester = ?, year_of_study = ?, pngk = ?, faculty = ?,
                category = ?, bank_name = ?, bank_account = ?
            WHERE id = ?
        ");
        $updateUser->execute([
            $data['name'],
            $data['matric'],
            encryptData($data['ic']),
            encryptData($data['phone']),
            encryptData($data['email']),
            $data['semester'],
            $data['year_of_study'],
            $data['pngk'],
            $data['faculty'],
            $data['category'],
            $data['bank_name'],
            encryptData($data['bank_account']),
            $_SESSION['user_id']
        ]);
        
        // Notify staff
        $staffStmt = $pdo->prepare("SELECT email, name FROM users WHERE id = ?");
        $staffStmt->execute([$app['staff_user_id']]);
        $staff = $staffStmt->fetch();
        if ($staff) {
            $staffEmail = decryptData($staff['email']);
            if (!empty($staffEmail) && filter_var($staffEmail, FILTER_VALIDATE_EMAIL)) {
                $subject = "Permohonan Pelajar Dikemaskini - " . $app['project_name'];
                $body = "
                <p>Assalamualaikum,</p>
                <p>Pelajar <strong>{$data['name']}</strong> telah mengemaskini permohonan untuk projek <strong>{$app['project_name']}</strong>.</p>
                <p>Sila log masuk ke sistem untuk melihat perubahan.</p>
                <p><a href='" . BASE_URL . "requests/view.php?id=" . $app['request_id'] . "'>Lihat Permohonan</a></p>
                ";
                sendEmail($staffEmail, $subject, $body);
            }
        }
        
        logActivity('EDIT_APPLICATION', "Pelajar {$data['name']} mengemaskini permohonan #$id");
        $_SESSION['success_message'] = "Permohonan berjaya dikemaskini. Staf akan dimaklumkan.";
        redirect('dashboard.php');
    } else {
        $error = implode('<br>', $errors);
    }
}

include '../includes/header.php';
?>
<h2>Ubah Permohonan – <?= htmlspecialchars($app['project_name']) ?></h2>
<?php if ($error): ?>
    <div class="error"><?= $error ?></div>
<?php endif; ?>
<?php if ($message): ?>
    <div class="success"><?= $message ?></div>
<?php endif; ?>
<form method="post">
    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
    <fieldset>
        <legend>Maklumat Diri</legend>
        <label>Nama Penuh:</label>
        <input type="text" name="name" value="<?= htmlspecialchars($app['name']) ?>" required>
        <label>No. Matrik:</label>
        <input type="text" name="matric" value="<?= htmlspecialchars($app['matric']) ?>" required>
        <label>No. IC:</label>
        <input type="text" name="ic" value="<?= htmlspecialchars($app['ic']) ?>" required>
        <label>No. Telefon:</label>
        <input type="text" name="phone" value="<?= htmlspecialchars($app['phone']) ?>" required>
        <label>Emel:</label>
        <input type="email" name="email" value="<?= htmlspecialchars($app['email']) ?>" required>
        <label>Semester Terkini:</label>
        <select name="semester" required>
            <option value="1" <?= $app['semester']==1?'selected':'' ?>>Semester 1</option>
            <option value="2" <?= $app['semester']==2?'selected':'' ?>>Semester 2</option>
            <option value="3" <?= $app['semester']==3?'selected':'' ?>>Semester Pendek</option>
        </select>
        <label>Tahun Pengajian:</label>
        <select name="year_of_study" required>
            <?php for($i=1;$i<=5;$i++): ?>
                <option value="<?= $i ?>" <?= $app['year_of_study']==$i?'selected':'' ?>>Tahun <?= $i ?></option>
            <?php endfor; ?>
        </select>
        <label>PNGK (2.50 - 4.00):</label>
        <input type="number" step="0.01" name="pngk" min="2.50" max="4.00" value="<?= $app['pngk'] ?>" required>
        <label>Fakulti:</label>
        <select name="faculty" required>
            <option value="">-- Pilih --</option>
            <?php 
            $faculties = ['FAKULTI KEJURUTERAAN','FAKULTI PENGAJIAN & PENGURUSAN PERTAHANAN','FAKULTI PERUBATAN & KESIHATAN PERTAHANAN','FAKULTI SAINS & TEKNOLOGI PERTAHANAN','AKADEMI KECERGASAN PERTAHANAN','AKADEMI PENGAJIAN PERTAHANAN ISLAM','PUSAT ASASI PERTAHANAN','PUSAT BAHASA'];
            foreach($faculties as $f): ?>
                <option value="<?= $f ?>" <?= $app['faculty']==$f?'selected':'' ?>><?= $f ?></option>
            <?php endforeach; ?>
        </select>
        <label>Kategori:</label>
        <select name="category" required>
            <option value="B40" <?= $app['category']=='B40'?'selected':'' ?>>B40</option>
            <option value="M40" <?= $app['category']=='M40'?'selected':'' ?>>M40</option>
            <option value="T20" <?= $app['category']=='T20'?'selected':'' ?>>T20</option>
            <option value="OKU" <?= $app['category']=='OKU'?'selected':'' ?>>OKU</option>
        </select>
        <label>Nama Bank:</label>
        <input type="text" name="bank_name" value="<?= htmlspecialchars($app['bank_name']) ?>" required>
        <label>No. Akaun Bank:</label>
        <input type="text" name="bank_account" value="<?= htmlspecialchars($app['bank_account']) ?>" required>
    </fieldset>
    <div style="text-align:center; margin:20px 0;">
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
        <a href="<?= BASE_URL ?>dashboard.php" class="btn btn-secondary">Batal</a>
    </div>
</form>
<?php include '../includes/footer.php'; ?>