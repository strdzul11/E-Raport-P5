<?php
require __DIR__ . '/../../config/config.php';
requireRole(['siswa', 'guru', 'kepala_sekolah', 'admin']);
require_once __DIR__ . '/../../config/school_settings.php';

$role = $_SESSION['user']['role'];
$isSiswa = ($role === 'siswa');

// Determine Student ID
$studentId = null;
if ($isSiswa) {
    $stmt = $pdo->prepare('SELECT id FROM siswa WHERE user_id = ? LIMIT 1');
    $stmt->execute([$_SESSION['user']['id']]);
    $studentId = (int)($stmt->fetchColumn() ?: 0);
} else {
    $studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
}

if (!$studentId) {
    die('ID Siswa tidak valid.');
}

// Fetch student details
$student = $pdo->prepare('
    SELECT s.*, c.name AS class_name 
    FROM siswa s 
    LEFT JOIN kelas c ON c.id = s.class_id 
    WHERE s.id = ?
    LIMIT 1
');
$student->execute([$studentId]);
$student = $student->fetch();

if (!$student) {
    die('Siswa tidak ditemukan.');
}

// School info
$schoolBranding = SchoolSettings::getBranding($pdo);
$schoolName = $schoolBranding['name'] ?? 'SMP Negeri 1 Contoh';
$schoolAddress = $schoolBranding['address'] ?? 'Jl. Pendidikan No. 1';

// Academic Year
$academicPeriod = $pdo->query('
    SELECT ay.name AS year_name 
    FROM tahun_akademik ay 
    WHERE ay.is_active = 1 
    LIMIT 1
')->fetchColumn() ?: '2025/2026';

// Check if TCPDF class exists
if (!class_exists('TCPDF')) {
    die('Library TCPDF tidak ditemukan. Pastikan vendor terinstall.');
}

// Initialize TCPDF in Landscape mode, CR80 dimensions (85.6mm x 54mm)
$pdf = new TCPDF('L', 'mm', array(85.6, 54), true, 'UTF-8', false);
$pdf->SetCreator('E-Raport SMP');
$pdf->SetAuthor('E-Raport SMP');
$pdf->SetTitle('Kartu Pelajar Digital - ' . $student['name']);
$pdf->SetMargins(2, 2, 2);
$pdf->SetAutoPageBreak(false, 0);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->AddPage();

// Colors & Layout Styling (Dark Theme)
// Background block
$pdf->Rect(0, 0, 85.6, 54, 'F', array(), array(30, 41, 59)); // Slate-800 background

// Header banner block
$pdf->Rect(0, 0, 85.6, 12, 'F', array(), array(15, 23, 42)); // Slate-900 header block

// Header School Name
$pdf->SetTextColor(56, 189, 248); // sky-400
$pdf->SetFont('helvetica', 'B', 7);
$pdf->SetXY(2, 2.2);
$pdf->Cell(81.6, 4, strtoupper($schoolName), 0, 1, 'C');

// Header School Subtext
$pdf->SetTextColor(203, 213, 225); // slate-300
$pdf->SetFont('helvetica', '', 4.5);
$pdf->SetXY(2, 5.8);
$pdf->Cell(81.6, 3, $schoolAddress, 0, 1, 'C');

// Border line separating header
$pdf->Line(0, 12, 85.6, 12, array('width' => 0.3, 'color' => array(56, 189, 248)));

// Draw Student Photo
$photoPath = '';
if (!empty($student['foto_profil'])) {
    $fullPath = dirname(__DIR__) . '/../public/' . $student['foto_profil'];
    if (is_file($fullPath)) {
        $photoPath = $fullPath;
    }
}

$photoX = 4;
$photoY = 15;
$photoW = 22;
$photoH = 22;

if ($photoPath !== '') {
    // Draw actual student image
    $pdf->Image($photoPath, $photoX, $photoY, $photoW, $photoH, '', '', '', false, 300, '', false, false, 0, false, false, false);
} else {
    // Draw placeholder box
    $pdf->Rect($photoX, $photoY, $photoW, $photoH, 'DF', array('width' => 0.2, 'color' => array(71, 85, 105)), array(51, 65, 85));
    // Text initials in the box
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetXY($photoX, $photoY + ($photoH / 2) - 3);
    
    $initials = '';
    $parts = explode(' ', $student['name']);
    foreach (array_slice($parts, 0, 2) as $part) {
        $initials .= mb_substr($part, 0, 1);
    }
    $pdf->Cell($photoW, 6, strtoupper($initials), 0, 1, 'C');
}

// Student Info Labels (Next to photo)
$infoX = 29;
$infoY = 15;

$pdf->SetTextColor(248, 250, 252); // slate-50
$pdf->SetFont('helvetica', 'B', 7.5);
$pdf->SetXY($infoX, $infoY);
$pdf->Cell(35, 4, $student['name'], 0, 1, 'L');

$pdf->SetTextColor(148, 163, 184); // slate-400
$pdf->SetFont('helvetica', '', 5);

$pdf->SetXY($infoX, $infoY + 5.5);
$pdf->Cell(10, 3, 'NIS / NISN', 0, 0, 'L');
$pdf->SetTextColor(248, 250, 252);
$pdf->SetFont('helvetica', 'B', 6);
$pdf->Cell(25, 3, ': ' . ($student['nis'] ?? '-') . ' / ' . ($student['nisn'] ?? '-'), 0, 1, 'L');

$pdf->SetTextColor(148, 163, 184);
$pdf->SetFont('helvetica', '', 5);
$pdf->SetXY($infoX, $infoY + 9.5);
$pdf->Cell(10, 3, 'KELAS', 0, 0, 'L');
$pdf->SetTextColor(248, 250, 252);
$pdf->SetFont('helvetica', 'B', 6);
$pdf->Cell(25, 3, ': ' . ($student['class_name'] ?? '-'), 0, 1, 'L');

$pdf->SetTextColor(148, 163, 184);
$pdf->SetFont('helvetica', '', 5);
$pdf->SetXY($infoX, $infoY + 13.5);
$pdf->Cell(10, 3, 'BERLAKU', 0, 0, 'L');
$pdf->SetTextColor(248, 250, 252);
$pdf->SetFont('helvetica', 'B', 6);
$pdf->Cell(25, 3, ': T.A. ' . $academicPeriod, 0, 1, 'L');

// QR Code (Right side)
$qrX = 66;
$qrY = 15;
$qrSize = 15;
$qrText = SignatoryQR::getBaseUrl() . '/pages/siswa/profile.php?student_id=' . $studentId;

// Vector QR Code using TCPDF built-in barcode writer
$style = array(
    'border' => 0,
    'vpadding' => 'auto',
    'hpadding' => 'auto',
    'fgcolor' => array(255, 255, 255),
    'bgcolor' => false, // transparent
    'module_width' => 1,
    'module_height' => 1
);
$pdf->write2DBarcode($qrText, 'QRCODE,L', $qrX, $qrY, $qrSize, $qrSize, $style, 'N');

// Small helper label below QR Code
$pdf->SetTextColor(148, 163, 184);
$pdf->SetFont('helvetica', '', 4.5);
$pdf->SetXY($qrX - 2, $qrY + $qrSize + 0.5);
$pdf->Cell($qrSize + 4, 3, 'SCAN VERIFIKASI', 0, 1, 'C');

// Footer notes
$pdf->SetTextColor(203, 213, 225);
$pdf->SetFont('helvetica', 'I', 4.5);
$pdf->SetXY(4, 48);
$pdf->Cell(77.6, 3, 'Kartu ini diterbitkan oleh sistem E-Raport SMP sebagai identitas digital resmi.', 0, 1, 'C');

// Output PDF directly inline
$pdf->Output('kartu_pelajar_' . $student['nisn'] . '.pdf', 'I');
?>
