<?php
// PDF Raport Generation System
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/barcode.php';
require_once __DIR__ . '/signatory_qr.php';
require_once __DIR__ . '/raport_merdeka.php';

class PDFRaportGenerator {
    private $pdo;
    private $student_id;
    private $academic_year_id;
    private $semester_id;
    
    public function __construct($pdo, $student_id, $academic_year_id, $semester_id) {
        $this->pdo = $pdo;
        $this->student_id = $student_id;
        $this->academic_year_id = $academic_year_id;
        $this->semester_id = $semester_id;
    }
    
    /**
     * Generate PDF raport
     */
    public function generatePDF(): string
    {
        $reportData = RaportMerdeka::getReportData(
            $this->pdo,
            $this->student_id,
            $this->academic_year_id,
            $this->semester_id
        );
        $studentName = $reportData['student']['name'] ?? 'Siswa';
        $html = $this->renderReportHtmlContent($reportData);

        return $this->createPDF($html, $studentName);
    }

    /**
     * Generate one merged PDF for all students in a class.
     */
    public static function generateClassPDF($pdo, int $classId, int $academicYearId, int $semesterId): string
    {
        $stmt = $pdo->prepare('SELECT name FROM kelas WHERE id = ? LIMIT 1');
        $stmt->execute([$classId]);
        $class = $stmt->fetch();
        if (!$class) {
            throw new InvalidArgumentException(t('class_not_found'));
        }

        $stmt = $pdo->prepare('
            SELECT id, name
            FROM siswa
            WHERE class_id = ?
            ORDER BY name
        ');
        $stmt->execute([$classId]);
        $students = $stmt->fetchAll();
        if (!$students) {
            throw new InvalidArgumentException(t('class_has_no_students'));
        }

        $htmlPages = [];
        foreach ($students as $student) {
            $generator = new self($pdo, (int) $student['id'], $academicYearId, $semesterId);
            $reportData = RaportMerdeka::getReportData(
                $pdo,
                (int) $student['id'],
                $academicYearId,
                $semesterId
            );
            $htmlPages[] = $generator->renderReportHtmlContent($reportData);
        }

        $classSlug = preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $class['name']);
        $basename = 'raport_kelas_' . $classSlug . '_' . date('Y-m-d');

        return self::createMultiPagePDF($htmlPages, $basename, (string) $class['name']);
    }

    /**
     * Generate a ZIP archive with one PDF/HTML raport per student in a class.
     */
    public static function generateClassZip($pdo, int $classId, int $academicYearId, int $semesterId): string
    {
        $stmt = $pdo->prepare('SELECT name FROM kelas WHERE id = ? LIMIT 1');
        $stmt->execute([$classId]);
        $class = $stmt->fetch();
        if (!$class) {
            throw new InvalidArgumentException(t('class_not_found'));
        }

        $stmt = $pdo->prepare('
            SELECT id, name
            FROM siswa
            WHERE class_id = ?
            ORDER BY name
        ');
        $stmt->execute([$classId]);
        $students = $stmt->fetchAll();
        if (!$students) {
            throw new InvalidArgumentException(t('class_has_no_students'));
        }

        if (!class_exists('ZipArchive')) {
            throw new RuntimeException(t('zip_not_available'));
        }

        $classSlug = preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $class['name']);
        $zipPath = __DIR__ . '/../downloads/raport_kelas_' . $classSlug . '_' . date('Y-m-d_H-i-s') . '.zip';
        self::ensureDownloadDir(dirname($zipPath));

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException(t('zip_create_failed'));
        }

        foreach ($students as $student) {
            $generator = new self($pdo, (int) $student['id'], $academicYearId, $semesterId);
            $filepath = $generator->generatePDF();
            $zip->addFile($filepath, basename($filepath));
        }

        $zip->close();

        return $zipPath;
    }

    private function renderReportHtmlContent(array $reportData): string
    {
        $signatures = $this->getSignatureSigners();
        $isEnglish = getCurrentLanguage() === 'en';
        $homeroom = $signatures['homeroom'];
        $principal = $signatures['principal'];
        $wkBarcode = BarcodeGenerator::qrDataUri(
            $this->buildSignProfileUrl('wk', $homeroom['id'])
        );
        $ksBarcode = BarcodeGenerator::qrDataUri(
            $this->buildSignProfileUrl('ks', $principal['id'])
        );
        $scanHint = $isEnglish ? 'Scan to view profile' : 'Pindai untuk melihat profil';

        return RaportMerdeka::renderReportHtml(
            $reportData,
            $signatures,
            $wkBarcode,
            $ksBarcode,
            $scanHint,
            $isEnglish,
            true
        );
    }
    
    /**
     * Wali kelas & kepala sekolah for signature barcodes.
     */
    private function getSignatureSigners(): array {
        $homeroom = ['id' => 0, 'name' => '-'];
        $principal = ['id' => 0, 'name' => '-'];

        $stmt = $this->pdo->prepare('
            SELECT u.id, u.name, u.email
            FROM siswa s
            JOIN kelas c ON c.id = s.class_id
            LEFT JOIN pengguna u ON u.id = c.homeroom_teacher_id
            WHERE s.id = ?
        ');
        $stmt->execute([$this->student_id]);
        $row = $stmt->fetch();
        if ($row && !empty($row['id'])) {
            $homeroom = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'email' => (string) ($row['email'] ?? ''),
            ];
        }

        $stmt = $this->pdo->query("
            SELECT id, name, email FROM pengguna WHERE role = 'kepala_sekolah' ORDER BY id ASC LIMIT 1
        ");
        $row = $stmt->fetch();
        if ($row) {
            $principal = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'email' => (string) ($row['email'] ?? ''),
            ];
        }

        return [
            'homeroom' => $homeroom,
            'principal' => $principal,
        ];
    }

    private function buildSignProfileUrl(string $roleCode, int $signerId): string
    {
        return SignatoryQR::buildProfileUrl(
            $roleCode,
            $this->student_id,
            $this->academic_year_id,
            $this->semester_id,
            $signerId
        );
    }

    /**
     * Create PDF using TCPDF
     */
    private function createPDF($html, $student_name): string {
        $filename = 'raport_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $student_name) . '_' . date('Y-m-d');
        return self::createMultiPagePDF([$html], $filename, $student_name);
    }

    private static function ensureDownloadDir(string $dir): void
    {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    private static function createMultiPagePDF(array $htmlPages, string $basename, string $titleLabel): string
    {
        self::ensureDownloadDir(__DIR__ . '/../downloads');

        if (!class_exists('TCPDF')) {
            $filename = $basename . '.html';
            $filepath = __DIR__ . '/../downloads/' . $filename;
            if (count($htmlPages) === 1) {
                file_put_contents($filepath, $htmlPages[0]);
            } else {
                file_put_contents($filepath, RaportMerdeka::buildClassBundleHtml($htmlPages, $titleLabel));
            }
            return $filepath;
        }

        $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
        $pdf->SetCreator('E-Raport SMP');
        $pdf->SetAuthor('E-Raport SMP System');
        $pdf->SetTitle('Academic Report - ' . $titleLabel);
        $pdf->SetSubject('Student Academic Report');
        $pdf->SetMargins(15, 20, 15);
        $pdf->SetHeaderMargin(10);
        $pdf->SetFooterMargin(10);
        $pdf->SetAutoPageBreak(true, 15);

        foreach ($htmlPages as $index => $html) {
            $pdf->AddPage();
            $pdf->writeHTML($html, true, false, true, false, '');
        }

        $filename = $basename . '.pdf';
        $filepath = __DIR__ . '/../downloads/' . $filename;
        $pdf->Output($filepath, 'F');

        return $filepath;
    }
}

// Export functionality
class DataExporter {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Export students to CSV
     */
    public function exportStudentsToCSV(): string {
        $stmt = $this->pdo->query('
            SELECT s.id, s.name, c.name AS class_name, u.email
            FROM siswa s
            LEFT JOIN kelas c ON c.id = s.class_id
            LEFT JOIN pengguna u ON u.id = s.user_id
            ORDER BY s.name
        ');
        $students = $stmt->fetchAll();
        
        $filename = 'students_export_' . date('Y-m-d_H-i-s') . '.csv';
        $filepath = __DIR__ . '/../downloads/' . $filename;
        
        if (!is_dir(dirname($filepath))) {
            mkdir(dirname($filepath), 0755, true);
        }
        
        $file = fopen($filepath, 'w');
        
        // Write CSV header
        fputcsv($file, ['ID', 'Name', 'Class', 'Email']);
        
        // Write data
        foreach ($students as $student) {
            fputcsv($file, [
                $student['id'],
                $student['name'],
                $student['class_name'] ?? '',
                $student['email'] ?? ''
            ]);
        }
        
        fclose($file);
        return $filepath;
    }
    
    /**
     * Export grades to Excel (CSV format)
     */
    public function exportGradesToCSV($academic_year_id, $semester_id): string {
        $stmt = $this->pdo->prepare('
            SELECT s.name AS student_name, c.name AS class_name,
                   sub.name AS subject_name, g.final_score,
                   gc.uh, gc.pts, gc.pas
            FROM siswa s
            LEFT JOIN kelas c ON c.id = s.class_id
            LEFT JOIN nilai g ON g.student_id = s.id AND g.academic_year_id = ? AND g.semester_id = ?
            LEFT JOIN komponen_nilai gc ON gc.student_id = s.id AND gc.subject_id = g.subject_id AND gc.academic_year_id = ? AND gc.semester_id = ?
            LEFT JOIN mata_pelajaran sub ON sub.id = g.subject_id
            ORDER BY s.name, sub.name
        ');
        $stmt->execute([$academic_year_id, $semester_id, $academic_year_id, $semester_id]);
        $grades = $stmt->fetchAll();
        
        $filename = 'grades_export_' . date('Y-m-d_H-i-s') . '.csv';
        $filepath = __DIR__ . '/../downloads/' . $filename;
        
        if (!is_dir(dirname($filepath))) {
            mkdir(dirname($filepath), 0755, true);
        }
        
        $file = fopen($filepath, 'w');
        
        // Write CSV header
        fputcsv($file, ['Student Name', 'Class', 'Subject', 'UH', 'PTS', 'PAS', 'Final Score']);
        
        // Write data
        foreach ($grades as $grade) {
            fputcsv($file, [
                $grade['student_name'],
                $grade['class_name'] ?? '',
                $grade['subject_name'] ?? '',
                $grade['uh'] ?? '',
                $grade['pts'] ?? '',
                $grade['pas'] ?? '',
                $grade['final_score'] ?? ''
            ]);
        }
        
        fclose($file);
        return $filepath;
    }
    
    /**
     * Export attendance to CSV
     */
    public function exportAttendanceToCSV($academic_year_id, $semester_id): string {
        $stmt = $this->pdo->prepare('
            SELECT s.name AS student_name, c.name AS class_name,
                   a.date, a.status
            FROM siswa s
            LEFT JOIN kelas c ON c.id = s.class_id
            LEFT JOIN kehadiran a ON a.student_id = s.id AND a.academic_year_id = ? AND a.semester_id = ?
            ORDER BY s.name, a.date
        ');
        $stmt->execute([$academic_year_id, $semester_id]);
        $attendance = $stmt->fetchAll();
        
        $filename = 'attendance_export_' . date('Y-m-d_H-i-s') . '.csv';
        $filepath = __DIR__ . '/../downloads/' . $filename;
        
        if (!is_dir(dirname($filepath))) {
            mkdir(dirname($filepath), 0755, true);
        }
        
        $file = fopen($filepath, 'w');
        
        // Write CSV header
        fputcsv($file, ['Student Name', 'Class', 'Date', 'Status']);
        
        // Write data
        foreach ($attendance as $record) {
            fputcsv($file, [
                $record['student_name'],
                $record['class_name'] ?? '',
                $record['date'] ?? '',
                $record['status'] ?? ''
            ]);
        }
        
        fclose($file);
        return $filepath;
    }
}
?>
