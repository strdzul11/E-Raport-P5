<?php
// CLI script to generate reports in background.
if (PHP_SAPI !== 'cli') {
    die('Only CLI execution is allowed.');
}

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Services\ExecutiveReportService;

if ($argc < 8) {
    die("Usage: php generate_report_job.php [id_user] [type] [year_id] [sem_id] [grade] [month] [format] [log_id]\n");
}

$userId = (int)$argv[1];
$type = $argv[2];
$yearId = (int)$argv[3];
$semId = (int)$argv[4];
$grade = $argv[5] === 'NULL' || $argv[5] === '' ? '' : $argv[5];
$month = $argv[6] === 'NULL' || $argv[6] === '' ? '' : $argv[6];
$format = $argv[7];
$logId = isset($argv[8]) ? (int)$argv[8] : 0;

try {
    $service = new ExecutiveReportService($pdo);

    // Generate file path
    if (strtolower($format) === 'pdf') {
        $filePath = $service->exportPdf($type, $yearId, $semId, $grade, $month);
    } else {
        $filePath = $service->exportExcel($type, $yearId, $semId, $grade, $month);
    }

    $fileName = basename($filePath);

    // Update log status/path
    if ($logId > 0) {
        $stmt = $pdo->prepare('UPDATE log_laporan SET path_file = ? WHERE id = ?');
        $stmt->execute([$fileName, $logId]);
    } else {
        $service->logReport($userId, $type, json_encode([
            'year_id' => $yearId,
            'sem_id' => $semId,
            'grade' => $grade,
            'month' => $month
        ]), $format, $fileName);
    }

    // Send email notification (write simulated email to logs/email_notifications.log)
    $stmt = $pdo->prepare('SELECT name, email FROM pengguna WHERE id = ?');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    $userEmail = $user['email'] ?? 'kepsek@example.com';
    $userName = $user['name'] ?? 'Kepala Sekolah';

    $subject = "Laporan Eksekutif E-Raport SMP Selesai Diproses";
    $downloadUrl = route('downloads/' . $fileName);
    $emailBody = "Yth. $userName,\n\n"
               . "Laporan Eksekutif dengan tipe '$type' dan format '$format' yang Anda minta telah selesai diproses di latar belakang.\n"
               . "Anda dapat mengunduh laporan tersebut melalui tautan berikut:\n"
               . "$downloadUrl\n\n"
               . "Laporan ini juga telah tercatat di riwayat laporan sistem.\n\n"
               . "Salam,\nTim E-Raport SMP";

    $logDir = dirname(__DIR__) . '/logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    file_put_contents(
        $logDir . '/email_notifications.log',
        "[" . date('Y-m-d H:i:s') . "] To: $userEmail | Subject: $subject\n$emailBody\n" . str_repeat('=', 50) . "\n",
        FILE_APPEND
    );

} catch (Throwable $e) {
    // Write error to logs
    $logDir = dirname(__DIR__) . '/logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    file_put_contents(
        $logDir . '/background_job_errors.log',
        "[" . date('Y-m-d H:i:s') . "] Error generating report: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n" . str_repeat('=', 50) . "\n",
        FILE_APPEND
    );
}
