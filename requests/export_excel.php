<?php
require_once '../includes/config.php';
if (!isLoggedIn()) redirect('login.php');

// ============================================
//  USE STATEMENT
// ============================================
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

// ============================================
//  🔥 FUNGSI FORMAT TEKS UNTUK EXCEL
// ============================================

/**
 * Capitalize setiap perkataan, kecuali NAMA (kekal UPPERCASE)
 */
function formatExcelText($value, $isName = false) {
    if (empty($value)) return '';
    
    if ($isName) {
        return strtoupper($value);
    }
    
    return ucwords(strtolower($value));
}

/**
 * Format IC: 000101-10-1234
 * Jika sudah ada '-', biarkan asal
 */
function formatIC($ic) {
    if (empty($ic)) return '';
    
    // Jika sudah ada '-', return asal
    if (strpos($ic, '-') !== false) {
        return $ic;
    }
    
    // Bersihkan non-digit
    $ic = preg_replace('/[^0-9]/', '', $ic);
    
    if (strlen($ic) == 12) {
        return substr($ic, 0, 6) . '-' . substr($ic, 6, 2) . '-' . substr($ic, 8, 4);
    }
    
    return $ic;
}

/**
 * Format Phone: 012-3456789 atau 012-345-6789
 * Jika sudah ada '-', biarkan asal
 */
function formatPhone($phone) {
    if (empty($phone)) return '';
    
    // Jika sudah ada '-', return asal
    if (strpos($phone, '-') !== false) {
        return $phone;
    }
    
    // Bersihkan non-digit
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    if (strlen($phone) == 10) {
        return substr($phone, 0, 3) . '-' . substr($phone, 3, 7);
    } elseif (strlen($phone) == 11) {
        return substr($phone, 0, 3) . '-' . substr($phone, 3, 8);
    }
    
    return $phone;
}

// Hanya admin & HQ boleh export
if (!isAdmin() && !isHQ() && !isStaff()) {
    die('Akses ditolak.');
}

$request_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($request_id <= 0) die('ID permohonan tidak sah.');

$stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ?");
$stmt->execute([$request_id]);
$request = $stmt->fetch();
if (!$request) die('Permohonan tidak dijumpai.');

// Staf hanya boleh export projek sendiri
if (isStaff() && $request['user_id'] != $_SESSION['user_id']) {
    die('Akses ditolak.');
}

// HQ hanya boleh export untuk projek diluluskan
if (isHQ() && $request['status'] != 'approved') {
    die('Anda hanya boleh export untuk projek diluluskan.');
}

$exportType = isset($_GET['type']) ? $_GET['type'] : 'lantik';

// ============================================================
//  1. JIKA 'data_pelatih' – EXPORT DATA SAHAJA
// ============================================================
if ($exportType == 'data_pelatih') {
    $stmt = $pdo->prepare("SELECT * FROM applications WHERE request_id = ? AND status = 'appointed' ORDER BY name ASC");
    $stmt->execute([$request_id]);
    $students = $stmt->fetchAll();

    if (count($students) == 0) {
        die('Tiada pelajar untuk projek ini.');
    }

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    $headers = [
        'Nama Pelajar', 'No. Matrik', 'No. IC', 'No. Telefon', 'Emel',
        'Semester', 'Tahun Pengajian', 'PNGK', 'Fakulti', 'Kategori',
        'No. Akaun Bank', 'Status', 'Tarikh Mohon'
    ];

    // Header
    $rowIndex = 1;
    $colIndex = 1;
    foreach ($headers as $header) {
        $cellCoordinate = Coordinate::stringFromColumnIndex($colIndex) . $rowIndex;
        $sheet->setCellValue($cellCoordinate, $header);
        $colIndex++;
    }

    $headerRange = 'A1:' . Coordinate::stringFromColumnIndex(count($headers)) . '1';
    $sheet->getStyle($headerRange)->getFont()->setBold(true);
    $sheet->getStyle($headerRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFCCCCCC');

    // 🔥 Dapatkan column index untuk No. Akaun Bank
    $bankAccountColIndex = array_search('No. Akaun Bank', $headers) + 1;
    $bankAccountLetter = Coordinate::stringFromColumnIndex($bankAccountColIndex);

    // Data rows
    $rowIndex = 2;
    foreach ($students as $s) {
        $email = !empty($s['email']) ? decryptData($s['email']) : '';
        $phone = !empty($s['phone']) ? decryptData($s['phone']) : '';
        $ic = !empty($s['ic']) ? decryptData($s['ic']) : '';
        $bank_account = !empty($s['bank_account']) ? decryptData($s['bank_account']) : '';
        
        $colIndex = 1;
        
        // Nama Pelajar
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($s['name'], true));
        $colIndex++;
        
        // No. Matrik
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $s['matric']);
        $colIndex++;
        
        // No. IC (dengan format)
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatIC($ic));
        $colIndex++;
        
        // No. Telefon (dengan format)
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatPhone($phone));
        $colIndex++;
        
        // Emel
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $email);
        $colIndex++;
        
        // Semester
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, getSemesterLabel($s['semester']));
        $colIndex++;
        
        // Tahun Pengajian
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $s['year_of_study']);
        $colIndex++;
        
        // PNGK
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, number_format($s['pngk'], 2));
        $colIndex++;
        
        // Fakulti
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($s['faculty']));
        $colIndex++;
        
        // Kategori
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($s['category']));
        $colIndex++;
        
        // 🔥 No. Akaun Bank - guna setCellValueExplicit dengan TYPE_STRING
        $cell = $bankAccountLetter . $rowIndex;
        $sheet->setCellValueExplicit($cell, $bank_account, DataType::TYPE_STRING);
        $colIndex++;
        
        // Status
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $s['status']);
        $colIndex++;
        
        // Tarikh Mohon
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $s['applied_at']);
        $colIndex++;
        
        $rowIndex++;
    }

    // 🔥 SET FORMAT TEKS UNTUK SELURUH COLUMN NO. AKAUN BANK
    $lastRow = $rowIndex - 1;
    if ($lastRow >= 2) {
        $sheet->getStyle($bankAccountLetter . '2:' . $bankAccountLetter . $lastRow)
              ->getNumberFormat()
              ->setFormatCode(NumberFormat::FORMAT_TEXT);
    }

    // Auto size columns
    foreach (range(1, count($headers)) as $col) {
        $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
    }

    logActivity('EXPORT_DATA_PELATIH', "Export data pelatih untuk projek #$request_id");

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="data_pelatih_projek_' . $request_id . '_' . date('Ymd') . '.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// ============================================================
//  2. JIKA 'senarai_pemohon' – EXPORT SEMUA PEMOHON
// ============================================================
if ($exportType == 'senarai_pemohon') {
    $stmt = $pdo->prepare("SELECT * FROM applications WHERE request_id = ? ORDER BY name ASC");
    $stmt->execute([$request_id]);
    $students = $stmt->fetchAll();

    if (count($students) == 0) {
        die('Tiada pelajar untuk projek ini.');
    }

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    $headers = [
        'Nama Pelajar', 'No. Matrik', 'No. IC', 'No. Telefon', 'Emel',
        'Semester', 'Tahun Pengajian', 'PNGK', 'Fakulti', 'Kategori',
        'No. Akaun Bank', 'Status', 'Tarikh Mohon'
    ];

    $rowIndex = 1;
    $colIndex = 1;
    foreach ($headers as $header) {
        $cellCoordinate = Coordinate::stringFromColumnIndex($colIndex) . $rowIndex;
        $sheet->setCellValue($cellCoordinate, $header);
        $colIndex++;
    }

    $headerRange = 'A1:' . Coordinate::stringFromColumnIndex(count($headers)) . '1';
    $sheet->getStyle($headerRange)->getFont()->setBold(true);
    $sheet->getStyle($headerRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFCCCCCC');

    $bankAccountColIndex = array_search('No. Akaun Bank', $headers) + 1;
    $bankAccountLetter = Coordinate::stringFromColumnIndex($bankAccountColIndex);

    $rowIndex = 2;
    foreach ($students as $s) {
        $email = !empty($s['email']) ? decryptData($s['email']) : '';
        $phone = !empty($s['phone']) ? decryptData($s['phone']) : '';
        $ic = !empty($s['ic']) ? decryptData($s['ic']) : '';
        $bank_account = !empty($s['bank_account']) ? decryptData($s['bank_account']) : '';
        
        $colIndex = 1;
        
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($s['name'], true));
        $colIndex++;
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $s['matric']);
        $colIndex++;
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatIC($ic));
        $colIndex++;
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatPhone($phone));
        $colIndex++;
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $email);
        $colIndex++;
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, getSemesterLabel($s['semester']));
        $colIndex++;
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $s['year_of_study']);
        $colIndex++;
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, number_format($s['pngk'], 2));
        $colIndex++;
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($s['faculty']));
        $colIndex++;
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($s['category']));
        $colIndex++;
        
        $cell = $bankAccountLetter . $rowIndex;
        $sheet->setCellValueExplicit($cell, $bank_account, DataType::TYPE_STRING);
        $colIndex++;
        
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $s['status']);
        $colIndex++;
        $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $s['applied_at']);
        $colIndex++;
        
        $rowIndex++;
    }

    $lastRow = $rowIndex - 1;
    if ($lastRow >= 2) {
        $sheet->getStyle($bankAccountLetter . '2:' . $bankAccountLetter . $lastRow)
              ->getNumberFormat()
              ->setFormatCode(NumberFormat::FORMAT_TEXT);
    }

    foreach (range(1, count($headers)) as $col) {
        $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
    }

    logActivity('EXPORT_SENARAI_PEMOHON', "Export senarai pemohon untuk projek #$request_id");

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="senarai_pemohon_projek_' . $request_id . '_' . date('Ymd') . '.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// ============================================================
//  3. DEFAULT: EXPORT & LANTIK
// ============================================================

$stmt = $pdo->prepare("SELECT * FROM applications WHERE request_id = ? AND status = 'submitted' ORDER BY name ASC");
$stmt->execute([$request_id]);
$students = $stmt->fetchAll();

if (count($students) == 0) {
    die('Tiada pelajar dihantar untuk projek ini.');
}

// Update status ke 'appointed'
$updatedCount = 0;

try {
    $pdo->beginTransaction();

    $updateStmt = $pdo->prepare("UPDATE applications SET status = 'appointed' WHERE id = ?");

    foreach ($students as $student) {
        $updateStmt->execute([$student['id']]);
        $updatedCount++;
        logActivity('EXPORT_EXCEL_APPOINT', "Pelajar {$student['name']} (ID: {$student['id']}) dilantik melalui export Excel untuk projek #$request_id");
    }

    $pdo->commit();

} catch (Exception $e) {
    $pdo->rollBack();
    die("❌ Ralat semasa mengemaskini status: " . $e->getMessage());
}

// Export
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

$headers = [
    'Nama Pelajar', 'No. Matrik', 'No. IC', 'No. Telefon', 'Emel',
    'Semester', 'Tahun Pengajian', 'PNGK', 'Fakulti', 'Kategori',
    'No. Akaun Bank', 'Jenis Latihan/Pekerjaan', 'Skop Kerja/Kategori',
    'Tempat Bertugas', 'Elaun', 'Tarikh Mula', 'Tarikh Tamat',
    'Nama Penyelia', 'Emel Penyelia'
];

$rowIndex = 1;
$colIndex = 1;
foreach ($headers as $header) {
    $cellCoordinate = Coordinate::stringFromColumnIndex($colIndex) . $rowIndex;
    $sheet->setCellValue($cellCoordinate, $header);
    $colIndex++;
}

$headerRange = 'A1:' . Coordinate::stringFromColumnIndex(count($headers)) . '1';
$sheet->getStyle($headerRange)->getFont()->setBold(true);
$sheet->getStyle($headerRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFCCCCCC');

$bankAccountColIndex = array_search('No. Akaun Bank', $headers) + 1;
$bankAccountLetter = Coordinate::stringFromColumnIndex($bankAccountColIndex);

$rowIndex = 2;
foreach ($students as $s) {
    $email = !empty($s['email']) ? decryptData($s['email']) : '';
    $phone = !empty($s['phone']) ? decryptData($s['phone']) : '';
    $ic = !empty($s['ic']) ? decryptData($s['ic']) : '';
    $bank_account = !empty($s['bank_account']) ? decryptData($s['bank_account']) : '';
    $svemail = !empty($s['supervisor_email']) ? decryptData($s['supervisor_email']) : '';
    
    $colIndex = 1;
    
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($s['name'], true));
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $s['matric']);
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatIC($ic));
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatPhone($phone));
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $email);
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, getSemesterLabel($s['semester']));
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $s['year_of_study']);
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, number_format($s['pngk'], 2));
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($s['faculty']));
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($s['category']));
    $colIndex++;
    
    // 🔥 No. Akaun Bank - guna setCellValueExplicit dengan TYPE_STRING
    $cell = $bankAccountLetter . $rowIndex;
    $sheet->setCellValueExplicit($cell, $bank_account, DataType::TYPE_STRING);
    $colIndex++;
    
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($request['project_name']));
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($request['scope']));
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($request['place']));
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, 'RM 6/jam');
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $request['start_date']);
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $request['end_date']);
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, formatExcelText($request['supervisor_name'] ?? ''));
    $colIndex++;
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIndex) . $rowIndex, $svemail);
    $colIndex++;
    
    $rowIndex++;
}

$lastRow = $rowIndex - 1;
if ($lastRow >= 2) {
    $sheet->getStyle($bankAccountLetter . '2:' . $bankAccountLetter . $lastRow)
          ->getNumberFormat()
          ->setFormatCode(NumberFormat::FORMAT_TEXT);
}

foreach (range(1, count($headers)) as $col) {
    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
}

logActivity('EXPORT_EXCEL_BULK', "Export Excel untuk projek #$request_id, $updatedCount pelajar dilantik.");

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="pelatih_projek_' . $request_id . '_' . date('Ymd') . '.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;