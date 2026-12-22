<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once 'includes/config.php';

// Jika sudah login, redirect ke dashboard
if (isLoggedIn()) {
    redirect('dashboard.php');
}

// ============================================
//  Dapatkan semua permohonan yang diluluskan & terbuka
// ============================================
$stmt = $pdo->prepare("SELECT r.*, u.name as staff_name 
                       FROM requests r 
                       JOIN users u ON r.user_id = u.id 
                       WHERE r.status = 'approved' AND r.is_closed = 0 
                       ORDER BY r.created_at DESC");
$stmt->execute();
$jobs = $stmt->fetchAll();

// Pastikan setiap job ada apply_token
foreach ($jobs as &$job) {
    if (empty($job['apply_token'])) {
        $token = bin2hex(random_bytes(32));
        $update = $pdo->prepare("UPDATE requests SET apply_token = ? WHERE id = ?");
        $update->execute([$token, $job['id']]);
        $job['apply_token'] = $token;
    }
}
unset($job);

include 'includes/header.php';
?>
<style>
    .poster-thumb {
        width: 140px;
        height: 140px;
        object-fit: cover;
        border-radius: 6px;
        border: 2px solid #dee2e6;
        transition: all 0.25s ease;
        box-shadow: 0 2px 6px rgba(0,0,0,0.08);
        cursor: pointer;
    }
    .poster-thumb:hover {
        transform: scale(1.05);
        border-color: #c9a84c;
        box-shadow: 0 6px 20px rgba(0,0,0,0.15);
    }
    .poster-thumb-container {
        position: relative;
        display: inline-block;
    }
    .poster-hint {
        position: absolute;
        bottom: 6px;
        left: 50%;
        transform: translateX(-50%);
        background: rgba(0,0,0,0.7);
        color: #fff;
        font-size: 0.7rem;
        padding: 2px 12px;
        border-radius: 20px;
        opacity: 0;
        transition: opacity 0.3s ease;
        pointer-events: none;
        white-space: nowrap;
    }
    .poster-thumb-container:hover .poster-hint {
        opacity: 1;
    }
    .table-jobs {
        width: 100%;
        min-width: auto;
    }
    .table-jobs td,
    .table-jobs th {
        text-align: center;
        vertical-align: middle;
        padding: 12px 12px;
        font-size: 0.85rem;
    }
    .table-jobs thead th {
        font-size: 0.75rem;
        padding: 10px 12px;
        background: var(--primary);
        color: #fff;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .table-jobs tbody tr:hover {
        background: var(--gray-50);
    }
    .btn-mohon {
        padding: 8px 20px;
        font-size: 0.9rem;
    }
    .job-name {
        font-weight: 600;
        color: var(--primary);
    }
    .job-notes {
        font-size: 0.8rem;
        color: var(--gray-600);
        max-width: 300px;
        display: -webkit-box;
        -webkit-line-clamp: 3;
        -webkit-box-orient: vertical;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .job-place {
        font-size: 0.85rem;
        font-weight: 500;
        color: var(--gray-700);
    }
</style>

<h2>Peluang Kerja MySISWA@JoC UPNM</h2>

<?php if (count($jobs) > 0): ?>
<p style="margin-bottom:20px;">Klik pada poster untuk lihat dengan lebih jelas dan bersedia untuk memohon.</p>
    <div class="table-responsive">
        <table class="table-jobs">
            <thead>
                <tr>
                    <th style="width:12%;">Poster</th>
                    <th style="width:18%;">Jawatan / Projek</th>
                    <th style="width:8%;">Kekosongan</th>
                    <th style="width:13%;">Tarikh Lantikan</th>
                    <th style="width:13%;">Tempat Bertugas</th>
                    <th style="width:21%;">Ringkasan Tugas Kerja</th>
                    <th style="width:15%;">Tindakan</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($jobs as $job): ?>
                <tr>
                    <td>
                        <?php if ($job['poster_file']): ?>
                            <?php
                            $ext = strtolower(pathinfo($job['poster_file'], PATHINFO_EXTENSION));
                            if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])): ?>
                                <div class="poster-thumb-container">
                                    <a href="<?= BASE_URL ?>uploads/posters/<?= $job['poster_file'] ?>">
                                        <img src="<?= BASE_URL ?>uploads/posters/<?= $job['poster_file'] ?>" 
                                             alt="Poster" 
                                             class="poster-thumb">
                                    </a>
                                    <span class="poster-hint">Klik untuk buka</span>
                                </div>
                            <?php else: ?>
                                <a href="<?= BASE_URL ?>uploads/posters/<?= $job['poster_file'] ?>" class="btn btn-sm btn-info">Lihat Poster</a>
                            <?php endif; ?>
                        <?php else: ?>
                            <span style="color:var(--gray-500); font-size:0.9rem;">Tiada poster</span>
                        <?php endif; ?>
                    </td>
                    <td class="job-name"><?= htmlspecialchars($job['project_name']) ?></td>
                    <td><?= $job['number_needed'] ?></td>
                    <td>
                        <?= date('d/m/Y', strtotime($job['start_date'])) ?><br>
                        <span style="font-size:0.7rem; color:var(--gray-500);">hingga</span><br>
                        <?= date('d/m/Y', strtotime($job['end_date'])) ?>
                    </td>
                    <td class="job-place"><?= htmlspecialchars($job['place']) ?></td>
                    <td>
                        <div class="job-notes"><?= nl2br(htmlspecialchars($job['notes'])) ?></div>
                    </td>
                    <td>
                        <a href="<?= BASE_URL ?>applications/apply.php?token=<?= $job['apply_token'] ?>" class="btn btn-success btn-mohon">Mohon</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <div class="info">
        <p>Tiada peluang latihan buat masa ini. Sila semak semula kemudian.</p>
    </div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>