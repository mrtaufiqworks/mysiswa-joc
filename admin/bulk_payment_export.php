<?php
// ============================================
//  BULK PAYMENT EXPORT (Excel)
//  Untuk admin/submitted_candidates.php - Muat Turun Bulk Payment
// ============================================
require_once '../includes/config.php';
if (!isLoggedIn()) redirect('login.php');

// Hanya admin & HQ boleh export
if (!isAdmin() && !isHQ()) {
    die('Akses ditolak.');
}

$request_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($request_id <= 0) die('ID permohonan tidak sah.');

// Semak projek wujud
$stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ?");
$stmt->execute([$request_id]);
$request = $stmt->fetch();
if (!$request) die('Permohonan tidak dijumpai.');

// Dapatkan pelajar yang status appointed atau accepted
$stmt = $pdo->prepare("
    SELECT a.*, u.ic, u.phone, u.email, u.bank_name, u.bank_account
    FROM applications a
    JOIN users u ON a.user_id = u.id
    WHERE a.request_id = ? AND a.status IN ('appointed', 'accepted')
    ORDER BY a.name ASC
");
$stmt->execute([$request_id]);
$students = $stmt->fetchAll();

if (count($students) == 0) {
    die('Tiada pelajar yang telah dilantik/diterima untuk projek ini.');
}

// ============================================
//  GUNA PhpSpreadsheet
// ============================================
require_once '../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// ============================================
//  HEADER ROW 1 (Tajuk pertama)
// ============================================
$headerRow1 = [
    '',                           // BLANK (kosong)
    'Length : 40 (Char without \'\' or \'/\')',
    'Length: 20 (Char without \'\' or \'/\')',
    'Length: 2 (Num Only)',
    'Length: 16 (Num only)',
    'Length: 11(Num only)',
    'Length : 30 (Char without \'\' or \'/\')',
    'Length: 20 (Char)'
];

// ============================================
//  HEADER ROW 2 (Nama column sebenar)
// ============================================
$headerRow2 = [
    'Number',
    '*Beneficiary Name',
    'Beneficiary ID',
    '*BNM Code',
    '*Account Number',
    '*Payment Amount',
    'Reference Number',
    'Payment Description'
];

// ============================================
//  SET HEADER ROWS
// ============================================
$rowIndex = 1;
$colIndex = 1;
foreach ($headerRow1 as $value) {
    $cellCoordinate = Coordinate::stringFromColumnIndex($colIndex) . $rowIndex;
    $sheet->setCellValue($cellCoordinate, $value);
    $colIndex++;
}

$rowIndex = 2;
$colIndex = 1;
foreach ($headerRow2 as $value) {
    $cellCoordinate = Coordinate::stringFromColumnIndex($colIndex) . $rowIndex;
    $sheet->setCellValue($cellCoordinate, $value);
    $colIndex++;
}

// Style header rows (bold, background)
$headerRange1 = 'A1:' . Coordinate::stringFromColumnIndex(count($headerRow1)) . '1';
$headerRange2 = 'A2:' . Coordinate::stringFromColumnIndex(count($headerRow2)) . '2';

$sheet->getStyle($headerRange1)->getFont()->setBold(true);
$sheet->getStyle($headerRange1)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFCCCCCC');
$sheet->getStyle($headerRange2)->getFont()->setBold(true);
$sheet->getStyle($headerRange2)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFCCCCCC');

// ============================================
//  DATA ROWS (bermula row 3)
// ============================================
$rowIndex = 3;
$number = 1;

// Column indices
$colNumber = 1;
$colName = 2;
$colIC = 3;
$colBankCode = 4;
$colAccount = 5;
$colAmount = 6;
$colRef = 7;
$colDesc = 8;

foreach ($students as $student) {
    // Decrypt data
    $ic = !empty($student['ic']) ? decryptData($student['ic']) : '';
    $bankName = !empty($student['bank_name']) ? strtoupper($student['bank_name']) : '';
    $bankAccount = !empty($student['bank_account']) ? decryptData($student['bank_account']) : '';
    $name = strtoupper($student['name']);

    $paymentAmount = '';

    // Beneficiary ID: IC tanpa '-'
    $beneficiaryID = preg_replace('/[^0-9]/', '', $ic);

    // Set value untuk setiap column
    // Number
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colNumber) . $rowIndex, $number);
    
    // Beneficiary Name
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colName) . $rowIndex, $name);
    
    // Beneficiary ID
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colIC) . $rowIndex, $beneficiaryID);
    
    // BNM Code (Bank Name in CAPS)
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colBankCode) . $rowIndex, $bankName);
    
    // Account Number - sebagai TEXT (guna explicit)
    $cellAccount = Coordinate::stringFromColumnIndex($colAccount) . $rowIndex;
    $sheet->setCellValueExplicit($cellAccount, $bankAccount, DataType::TYPE_STRING);
    
    // Payment Amount
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colAmount) . $rowIndex, '');
    
    // Reference Number - kosong
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colRef) . $rowIndex, '');
    
    // Payment Description - kosong
    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colDesc) . $rowIndex, '');

    $rowIndex++;
    $number++;
}

// ============================================
//  FORMAT COLUMN (supaya nampak kemas)
// ============================================

// 🔥 Set column Account Number sebagai TEXT (untuk elak E+13)
$lastRow = $rowIndex - 1;
if ($lastRow >= 3) {
    $accountColumnLetter = Coordinate::stringFromColumnIndex($colAccount);
    $sheet->getStyle($accountColumnLetter . '3:' . $accountColumnLetter . $lastRow)
          ->getNumberFormat()
          ->setFormatCode(NumberFormat::FORMAT_TEXT);
}

// 🔥 Set column Payment Amount sebagai NUMBER dengan 2 decimal
$amountColumnLetter = Coordinate::stringFromColumnIndex($colAmount);
$sheet->getStyle($amountColumnLetter . '3:' . $amountColumnLetter . $lastRow)
      ->getNumberFormat()
      ->setFormatCode(NumberFormat::FORMAT_NUMBER_00);

// Auto size semua column
foreach (range(1, count($headerRow2)) as $col) {
    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
}

// ============================================
//  LOG & OUTPUT
// ============================================
logActivity('EXPORT_BULK_PAYMENT', "Export Bulk Payment untuk projek #$request_id (" . count($students) . " pelajar)");

$filename = 'Bulk_Payment_Projek_' . $request_id . '_' . date('Ymd') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;