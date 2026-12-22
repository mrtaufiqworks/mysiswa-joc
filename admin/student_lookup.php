<?php
// ============================================
//  CARIAN PELAJAR SECARA PUKAL (No. K/P atau No. Matrik)
//  Untuk Admin & HQ sahaja
// ============================================
require_once '../includes/config.php';
if (!isLoggedIn()) redirect('login.php');
if (!isAdmin() && !isHQ()) {
    die('Akses ditolak. Hanya Admin dan HQ dibenarkan.');
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

const MAX_ITEMS = 1000;

/**
 * Ambil No. K/P (12 digit, dengan/tanpa '-') dan No. Matrik (7 digit) daripada teks bebas.
 * Susunan dan pendua dikekalkan. Boleh tampal senarai biasa, lajur Excel atau query SQL.
 */
function extractSearchTerms($text) {
    preg_match_all('/(?<!\d)(\d{6}-?\d{2}-?\d{4}|\d{7})(?!\d)/', $text, $m);
    return array_map(fn($v) => str_replace('-', '', $v), $m[1]);
}

/** Cari semua input; pulangkan satu atau lebih baris bagi setiap input mengikut susunan asal. */
function lookupStudents($pdo, array $terms) {
    $wanted = array_flip($terms);
    $found = [];

    // users diutamakan; applications digunakan jika tiada dalam users
    $queries = [
        "SELECT name, matric, ic, faculty, category FROM users WHERE role = 'student'",
        "SELECT name, matric, ic, faculty, category FROM applications ORDER BY id DESC",
    ];
    foreach ($queries as $sql) {
        $matches = [];
        foreach ($pdo->query($sql) as $row) {
            // IC disimpan secara terenkripsi, jadi perlu decrypt sebelum banding
            $ic = preg_replace('/[^0-9]/', '', (string) decryptData($row['ic']));
            if (strlen($ic) !== 12) $ic = '';
            $matric = trim((string) $row['matric']);

            foreach ([$ic, $matric] as $key) {
                if ($key !== '' && isset($wanted[$key])) {
                    $matches[$key][$matric . '|' . $ic] = [
                        'name' => $row['name'], 'matric' => $matric,
                        'ic' => $ic, 'faculty' => $row['faculty'], 'category' => $row['category'],
                    ];
                }
            }
        }
        $found += $matches; // padanan daripada users tidak ditimpa
    }

    $results = [];
    foreach ($terms as $i => $term) {
        $isIc = strlen($term) === 12;
        $rows = isset($found[$term]) ? array_values($found[$term]) : [null];
        foreach ($rows as $row) {
            $results[] = [
                'seq'     => $i + 1,
                'input'   => $term,
                'found'   => $row !== null,
                'name'    => $row['name'] ?? '',
                'matric'  => $row['matric'] ?? ($isIc ? '' : $term),
                'ic'      => !empty($row['ic']) ? $row['ic'] : ($isIc ? $term : ''),
                'faculty' => $row['faculty'] ?? '',
                'category' => $row['category'] ?? '',
            ];
        }
    }
    return $results;
}

$input = '';
$error = '';
$results = [];
$terms = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        die("CSRF token tidak sah.");
    }
    $input = is_string($_POST['list'] ?? null) ? $_POST['list'] : '';
    $terms = extractSearchTerms($input);

    if (!$terms) {
        $error = "Tiada No. K/P (12 digit) atau No. Matrik (7 digit) dikesan.";
    } elseif (count($terms) > MAX_ITEMS) {
        $error = "Terlalu banyak (" . count($terms) . "). Maksimum " . MAX_ITEMS . " bagi satu carian.";
    } else {
        $results = lookupStudents($pdo, $terms);
        $export = isset($_POST['export']);
        logActivity($export ? 'STUDENT_LOOKUP_EXPORT' : 'STUDENT_LOOKUP', "Carian pukal " . count($terms) . " rekod pelajar");

        if ($export) {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->fromArray(['Bil', 'Carian', 'Nama', 'No. Matrik', 'No. K/P', 'Fakulti', 'Kategori', 'Status'], null, 'A1');
            $sheet->getStyle('A1:H1')->getFont()->setBold(true);
            foreach ($results as $r => $row) {
                $values = [$row['seq'], $row['input'], $row['name'], $row['matric'], $row['ic'], $row['faculty'], $row['category'],
                           $row['found'] ? 'Dijumpai' : 'Tidak dijumpai'];
                foreach ($values as $c => $value) {
                    // Disimpan sebagai teks supaya sifar di depan tidak hilang
                    $sheet->setCellValueExplicit(chr(65 + $c) . ($r + 2), (string) $value, DataType::TYPE_STRING);
                }
            }
            foreach (range('A', 'H') as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="carian_pelajar_' . date('Ymd_His') . '.xlsx"');
            header('Cache-Control: no-store');
            (new Xlsx($spreadsheet))->save('php://output');
            exit;
        }
    }
}

$notFound = count(array_filter($results, fn($r) => !$r['found']));

include '../includes/header.php';
?>

<h2>🔎 Carian Pelajar (Pukal)</h2>

<form method="post" action="<?= BASE_URL ?>admin/student_lookup.php" style="max-width:none;">
    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">
    <fieldset>
        <legend>Tampal senarai No. K/P atau No. Matrik</legend>
        <label for="list">Satu atau banyak, sebarang format (baris, koma, lajur Excel atau query SQL):</label>
        <textarea id="list" name="list" rows="10" required
                  placeholder="000101010001&#10;000202-02-0002&#10;DEMO24001"><?= htmlspecialchars($input) ?></textarea>
        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:14px;">
            <button type="submit" class="btn">Cari</button>
            <button type="submit" name="export" value="1" class="btn btn-success">Muat Turun Excel</button>
            <a href="<?= BASE_URL ?>admin/student_lookup.php" class="btn btn-secondary">Kosongkan</a>
        </div>
    </fieldset>
</form>

<?php if ($error): ?>
    <div class="error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($results): ?>
    <p>
        <strong><?= count($terms) ?></strong> carian &middot;
        <strong><?= count($terms) - $notFound ?></strong> dijumpai &middot;
        <strong><?= $notFound ?></strong> tidak dijumpai
    </p>
    <div class="table-responsive">
        <table>
            <thead>
                <tr><th>Bil</th><th>Carian</th><th>Nama</th><th>No. Matrik</th><th>No. K/P</th><th>Fakulti</th><th>Kategori</th></tr>
            </thead>
            <tbody>
                <?php foreach ($results as $row): ?>
                    <tr>
                        <td><?= (int) $row['seq'] ?></td>
                        <td><?= htmlspecialchars($row['input']) ?></td>
                        <?php if ($row['found']): ?>
                            <td><?= htmlspecialchars($row['name'] ?? '') ?></td>
                            <td><strong><?= htmlspecialchars($row['matric']) ?: '-' ?></strong></td>
                            <td><?= htmlspecialchars($row['ic']) ?: '-' ?></td>
                            <td><?= htmlspecialchars($row['faculty'] ?? '') ?></td>
                            <td><?= htmlspecialchars($row['category'] ?? '') ?: '-' ?></td>
                        <?php else: ?>
                            <td colspan="5"><span class="badge badge-rejected">Tidak dijumpai</span></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
