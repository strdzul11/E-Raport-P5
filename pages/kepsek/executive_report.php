<?php
require __DIR__ . '/../../config/config.php';
requireRole(['kepala_sekolah', 'admin']);
require_once __DIR__ . '/../../config/academic.php';
require_once __DIR__ . '/../../config/school_settings.php';
require_once __DIR__ . '/../../src/Services/ExecutiveReportService.php';

use App\Services\ExecutiveReportService;

$title = 'Laporan Eksekutif';

$service = new ExecutiveReportService($pdo);

// 1. Resolve active period
$period = resolveViewPeriod(
    $pdo,
    (int)($_GET['view_year'] ?? 0),
    (int)($_GET['view_sem'] ?? 0)
);
if (!$period) {
    requireActiveAcademicPeriod($pdo, route('pages/kepsek/dashboard.php'));
}
$viewYearId = $period['year_id'];
$viewSemId = $period['sem_id'];
$viewYearName = $period['year_name'];
$viewSemName = $period['sem_name'];

// 2. Resolve Grade Filter
$selectedGrade = $_GET['grade'] ?? '';

// 3. Resolve Month Filter for Template B
$selectedMonth = $_GET['month'] ?? '';

// 4. Active Context Label
$contextLabel = "Menampilkan data: Sem. " . htmlspecialchars($viewSemName) . " " . htmlspecialchars($viewYearName) . " · " . ($selectedGrade === '' ? 'Semua tingkat' : 'Tingkat ' . htmlspecialchars($selectedGrade));

// 5. Handle Report Generation Form Post
$error = '';
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        CSRFProtection::requireVerification();

        $action = $_POST['action'] ?? '';
        $templateType = $_POST['template'] ?? '';
        $format = $_POST['format'] ?? 'pdf';
        $selectedMonth = $_POST['month'] ?? '';

        if ($action === 'generate') {
            // Get stats to check student count
            $stats = $service->getStatsRapor($viewYearId, $viewSemId, $selectedGrade);
            $studentCount = $stats['total'];

            if ($studentCount > 500) {
                // Large report: process in background job
                // 1. Create a log record with state 'processing'
                $stmt = $pdo->prepare('
                    INSERT INTO log_laporan (id_user, tipe_laporan, parameter_filter, format, path_file)
                    VALUES (?, ?, ?, ?, ?)
                ');
                $stmt->execute([
                    $_SESSION['user']['id'],
                    $templateType,
                    json_encode([
                        'year_id' => $viewYearId,
                        'sem_id' => $viewSemId,
                        'grade' => $selectedGrade,
                        'month' => $selectedMonth
                    ]),
                    $format,
                    'processing'
                ]);
                $logId = $pdo->lastInsertId();

                // 2. Spawn CLI worker in background (Windows style)
                $cmd = 'start /B php ' 
                     . escapeshellarg(dirname(dirname(__DIR__)) . '/bin/generate_report_job.php') . ' '
                     . (int)$_SESSION['user']['id'] . ' '
                     . escapeshellarg($templateType) . ' '
                     . (int)$viewYearId . ' '
                     . (int)$viewSemId . ' '
                     . escapeshellarg($selectedGrade === '' ? 'NULL' : $selectedGrade) . ' '
                     . escapeshellarg($selectedMonth === '' ? 'NULL' : $selectedMonth) . ' '
                     . escapeshellarg($format) . ' '
                     . (int)$logId;
                
                pclose(popen($cmd, 'r'));

                $_SESSION['flash_success'] = 'Laporan besar (>500 siswa) sedang diproses di latar belakang. Notifikasi email akan dikirim ke email Anda (' . htmlspecialchars($_SESSION['user']['email']) . ') beserta tautan unduhan setelah selesai.';
                header('Location: ' . route('pages/kepsek/executive_report.php?' . http_build_query($_GET)));
                exit;
            } else {
                // Small report: process synchronously
                if ($format === 'pdf') {
                    $filePath = $service->exportPdf($templateType, $viewYearId, $viewSemId, $selectedGrade, $selectedMonth);
                } else {
                    $filePath = $service->exportExcel($templateType, $viewYearId, $viewSemId, $selectedGrade, $selectedMonth);
                }

                // Log to database
                $service->logReport(
                    $_SESSION['user']['id'],
                    $templateType,
                    json_encode([
                        'year_id' => $viewYearId,
                        'sem_id' => $viewSemId,
                        'grade' => $selectedGrade,
                        'month' => $selectedMonth
                    ]),
                    $format,
                    basename($filePath)
                );

                // Push download
                header('Location: ' . route('downloads/' . basename($filePath)));
                exit;
            }
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// 6. Fetch stats for Dashboard Cards
$avgScore = $service->getRataRataNilaiSekolah($viewYearId, $viewSemId, $selectedGrade);
$attRate = $service->getTingkatKehadiran($viewYearId, $viewSemId, $selectedGrade);
$siswaBermasalahCount = $service->getSiswaDiBawahKKMCount($viewYearId, $viewSemId, $selectedGrade);
$approvalStats = $service->getStatsRapor($viewYearId, $viewSemId, $selectedGrade);

// Fetch previous semester stats for Delta calculations
$prevSemId = $service->getPreviousSemesterId($viewSemId);
$prevAvgScore = $prevSemId ? $service->getRataRataNilaiSekolah($viewYearId, $prevSemId, $selectedGrade) : 0.0;
$prevAttRate = $prevSemId ? $service->getTingkatKehadiran($viewYearId, $prevSemId, $selectedGrade) : 0.0;
$prevSiswaBermasalahCount = $prevSemId ? $service->getSiswaDiBawahKKMCount($viewYearId, $prevSemId, $selectedGrade) : 0;

$deltaScore = $prevSemId ? ($avgScore - $prevAvgScore) : 0.0;
$deltaAtt = $prevSemId ? ($attRate - $prevAttRate) : 0.0;
$deltaSiswaBermasalah = $prevSemId ? ($siswaBermasalahCount - $prevSiswaBermasalahCount) : 0;

// 7. Get Progress per Tingkat
$progressTingkat = $service->getProgressPerTingkat($viewYearId, $viewSemId);

// 8. H-7 Deadline checking & alerts
$deadlineStr = SchoolSettings::get($pdo, 'raport_deadline', '2026-06-20');
$deadline = new DateTime($deadlineStr);
$today = new DateTime('2026-06-13'); // Fixed current system local time
$diff = $today->diff($deadline);
$daysLeft = $diff->days;
$isH7OrLess = ($diff->invert === 0 && $daysLeft <= 7);

$showDeadlineAlert = false;
$classesBelow80 = [];
if ($isH7OrLess) {
    // Check classes with progress < 80%
    $stmt = $pdo->prepare('
        SELECT c.name, COUNT(s.id) AS total,
               SUM(CASE WHEN rr.status IN ("approved", "published") THEN 1 ELSE 0 END) AS approved
        FROM kelas c
        LEFT JOIN siswa s ON s.class_id = c.id
        LEFT JOIN ringkasan_raport rr ON rr.student_id = s.id AND rr.academic_year_id = ? AND rr.semester_id = ?
        GROUP BY c.id, c.name
        HAVING total > 0
    ');
    $stmt->execute([$viewYearId, $viewSemId]);
    $classProgress = $stmt->fetchAll();
    
    foreach ($classProgress as $cp) {
        $pct = $cp['total'] > 0 ? ($cp['approved'] / $cp['total']) * 100 : 100;
        if ($pct < 80) {
            $classesBelow80[] = [
                'name' => $cp['name'],
                'pct' => round($pct)
            ];
        }
    }
    if (!empty($classesBelow80)) {
        $showDeadlineAlert = true;
    }
}

// 9. Fetch History Logs
$historyLogs = $service->getHistoryLogs(20);

// Get available months
$availableMonths = $service->getKehadiranMonths($viewYearId, $viewSemId);

$flash = consumeFlash();
if ($flash) {
    if ($flash['type'] === 'success') {
        $message = $flash['message'];
    } else {
        $error = $flash['message'];
    }
}

ob_start();
?>
<div class="flex flex-col gap-8 pb-12">
    <!-- Header Page & Global Filter -->
    <div class="bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/30 dark:border-slate-800/30 rounded-2xl p-6 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-6">
        <div>
            <h1 class="text-2xl font-black text-slate-800 dark:text-slate-100 flex items-center gap-2">
                <span>👑</span> Laporan Eksekutif
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 font-semibold tracking-wide uppercase">
                Panel Monitoring Kepala Sekolah
            </p>
        </div>

        <form method="get" class="flex flex-wrap items-center gap-3 w-full md:w-auto">
            <!-- Filter Tahun Ajaran -->
            <div>
                <?php $years = $pdo->query('SELECT id, name FROM tahun_akademik ORDER BY name DESC')->fetchAll(); ?>
                <select name="view_year" onchange="this.form.submit()" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-xl px-3 py-2 text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                    <?php foreach ($years as $y): ?>
                    <option value="<?php echo (int)$y['id']; ?>" <?php echo $viewYearId===(int)$y['id']?'selected':''; ?>><?php echo htmlspecialchars($y['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Filter Semester -->
            <div>
                <?php 
                $sems = [];
                if ($viewYearId) {
                    $semsStmt = $pdo->prepare('SELECT id, name FROM semester WHERE academic_year_id=?');
                    $semsStmt->execute([$viewYearId]);
                    $sems = $semsStmt->fetchAll();
                }
                ?>
                <select name="view_sem" onchange="this.form.submit()" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-xl px-3 py-2 text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                    <?php foreach ($sems as $sm): ?>
                    <option value="<?php echo (int)$sm['id']; ?>" <?php echo $viewSemId===(int)$sm['id']?'selected':''; ?>><?php echo htmlspecialchars($sm['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Filter Tingkat -->
            <div>
                <select name="grade" onchange="this.form.submit()" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-xl px-3 py-2 text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-500/20">
                    <option value="">Semua Tingkat</option>
                    <option value="VII" <?php echo $selectedGrade === 'VII' ? 'selected' : ''; ?>>Tingkat VII</option>
                    <option value="VIII" <?php echo $selectedGrade === 'VIII' ? 'selected' : ''; ?>>Tingkat VIII</option>
                    <option value="IX" <?php echo $selectedGrade === 'IX' ? 'selected' : ''; ?>>Tingkat IX</option>
                </select>
            </div>
        </form>
    </div>

    <!-- Feedback Message Banner -->
    <?php if ($error): ?>
    <div class="bg-rose-50 dark:bg-rose-950/20 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-350 px-5 py-4 rounded-2xl text-sm font-medium shadow-sm">
        ⚠️ <?php echo htmlspecialchars($error); ?>
    </div>
    <?php endif; ?>
    <?php if ($message): ?>
    <div class="bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-350 px-5 py-4 rounded-2xl text-sm font-medium shadow-sm">
        ✓ <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>

    <!-- Context Active Label -->
    <div class="bg-blue-50 dark:bg-blue-950/20 border border-blue-200 dark:border-blue-800 rounded-2xl px-5 py-3.5 flex items-center justify-between shadow-sm">
        <span class="text-sm font-semibold text-blue-800 dark:text-blue-300">
            ℹ️ <?php echo $contextLabel; ?>
        </span>
    </div>

    <!-- H-7 Batas Akhir Rapor Alert Banner -->
    <?php if ($showDeadlineAlert): ?>
    <div class="bg-gradient-to-r from-amber-50 to-orange-50 dark:from-amber-950/25 dark:to-orange-950/25 border-l-4 border-amber-500 p-5 rounded-2xl shadow-sm">
        <div class="flex items-start gap-4">
            <span class="text-2xl">🚨</span>
            <div>
                <h3 class="font-black text-amber-900 dark:text-amber-300 text-base">Peringatan Batas Akhir Pengisian Rapor!</h3>
                <p class="text-sm text-amber-700 dark:text-amber-400 mt-1">
                    Batas akhir pengisian rapor adalah <strong><?php echo date('d F Y', $deadline->getTimestamp()); ?></strong> (tinggal <strong><?php echo $daysLeft; ?> hari lagi</strong>).
                    Terdapat kelas dengan persentase rapor selesai <strong>di bawah 80%</strong>:
                </p>
                <div class="flex flex-wrap gap-2 mt-3">
                    <?php foreach ($classesBelow80 as $cb): ?>
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-250 dark:bg-amber-900/40 dark:text-amber-300">
                        <?php echo htmlspecialchars($cb['name']); ?> (<?php echo $cb['pct']; ?>% selesai)
                    </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Ringkasan Statistik (4 Kartu) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
        <!-- Kartu 1: Rata-rata Nilai Sekolah -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm hover:shadow-md hover:scale-[1.02] transition-all flex justify-between items-center group">
            <div>
                <h3 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Rata-rata Nilai Sekolah</h3>
                <div class="text-3xl font-black text-slate-800 dark:text-slate-100 mt-2"><?php echo $avgScore; ?></div>
                <div class="flex items-center gap-1.5 mt-2.5 text-xs font-bold">
                    <?php if ($deltaScore > 0): ?>
                        <span class="text-emerald-500">▲ +<?php echo number_format($deltaScore, 1); ?></span>
                    <?php elseif ($deltaScore < 0): ?>
                        <span class="text-rose-500">▼ <?php echo number_format($deltaScore, 1); ?></span>
                    <?php else: ?>
                        <span class="text-slate-400">● Tetap</span>
                    <?php endif; ?>
                    <span class="text-slate-400 font-normal">vs semester lalu</span>
                </div>
            </div>
            <div class="h-12 w-12 rounded-xl bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 flex items-center justify-center text-xl group-hover:bg-blue-600 group-hover:text-white transition-all select-none">
                📈
            </div>
        </div>

        <!-- Kartu 2: Tingkat Kehadiran -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm hover:shadow-md hover:scale-[1.02] transition-all flex justify-between items-center group">
            <div>
                <h3 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Tingkat Kehadiran</h3>
                <div class="text-3xl font-black text-slate-800 dark:text-slate-100 mt-2"><?php echo $attRate; ?>%</div>
                <div class="flex items-center gap-1.5 mt-2.5 text-xs font-bold">
                    <?php if ($deltaAtt > 0): ?>
                        <span class="text-emerald-500">▲ +<?php echo number_format($deltaAtt, 1); ?>%</span>
                    <?php elseif ($deltaAtt < 0): ?>
                        <span class="text-rose-500">▼ <?php echo number_format($deltaAtt, 1); ?>%</span>
                    <?php else: ?>
                        <span class="text-slate-400">● Tetap</span>
                    <?php endif; ?>
                    <span class="text-slate-400 font-normal">vs semester lalu</span>
                </div>
            </div>
            <div class="h-12 w-12 rounded-xl bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-xl group-hover:bg-emerald-600 group-hover:text-white transition-all select-none">
                👥
            </div>
        </div>

        <!-- Kartu 3: Siswa Di Bawah KKM -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm hover:shadow-md hover:scale-[1.02] transition-all flex justify-between items-center group">
            <div>
                <h3 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Siswa di Bawah KKM (≥3 mapel)</h3>
                <div class="text-3xl font-black text-slate-800 dark:text-slate-100 mt-2"><?php echo $siswaBermasalahCount; ?></div>
                <div class="flex items-center gap-1.5 mt-2.5 text-xs font-bold">
                    <?php if ($deltaSiswaBermasalah > 0): ?>
                        <span class="text-rose-500">▲ +<?php echo $deltaSiswaBermasalah; ?></span>
                    <?php elseif ($deltaSiswaBermasalah < 0): ?>
                        <span class="text-emerald-500">▼ <?php echo $deltaSiswaBermasalah; ?></span>
                    <?php else: ?>
                        <span class="text-slate-400">● Tetap</span>
                    <?php endif; ?>
                    <span class="text-slate-400 font-normal">vs semester lalu</span>
                </div>
            </div>
            <div class="h-12 w-12 rounded-xl bg-amber-50 dark:bg-amber-900/30 text-amber-600 dark:text-amber-400 flex items-center justify-center text-xl group-hover:bg-amber-600 group-hover:text-white transition-all select-none">
                ⚠️
            </div>
        </div>

        <!-- Kartu 4: Rapor Disetujui -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm hover:shadow-md hover:scale-[1.02] transition-all flex justify-between items-center group">
            <div>
                <h3 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Rapor Sudah Disetujui</h3>
                <div class="text-3xl font-black text-slate-800 dark:text-slate-100 mt-2"><?php echo $approvalStats['percentage']; ?>%</div>
                <div class="text-[11px] font-semibold text-slate-400 mt-2.5">
                    <strong><?php echo $approvalStats['pending']; ?></strong> dari <?php echo $approvalStats['total']; ?> siswa pending
                </div>
            </div>
            <div class="h-12 w-12 rounded-xl bg-purple-50 dark:bg-purple-900/30 text-purple-600 dark:text-purple-400 flex items-center justify-center text-xl group-hover:bg-purple-600 group-hover:text-white transition-all select-none">
                ✓
            </div>
        </div>
    </div>

    <!-- Pilih Template Laporan -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm">
        <h2 class="text-lg font-black text-slate-800 dark:text-slate-100 mb-6 flex items-center gap-2">
            <span>📋</span> Pilih Template Laporan
        </h2>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <!-- Template A -->
            <div class="border border-slate-200 dark:border-slate-800 rounded-xl p-5 bg-slate-50/20 hover:border-blue-500 transition-colors flex flex-col justify-between">
                <div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-600 border border-blue-100 dark:bg-blue-950/20 dark:text-blue-400">Terpopuler</span>
                    <h3 class="font-bold text-slate-800 dark:text-slate-100 text-sm mt-3">Rekap Nilai per Kelas</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                        Data statistik nilai rata-rata, tertinggi, terendah, kegagalan KKM, dan peringkat per kelas. Dilengkapi grafik batang.
                    </p>
                </div>
                <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">
                    <form method="post" class="flex items-center gap-1.5 w-full">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="generate"/>
                        <input type="hidden" name="template" value="A"/>
                        <select name="format" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-2.5 py-1.5 text-xs focus:outline-none">
                            <option value="pdf">PDF Resmi</option>
                            <option value="excel">Excel Sheet</option>
                        </select>
                        <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold px-3 py-1.5 rounded-lg transition-colors text-center">
                            Generate
                        </button>
                    </form>
                </div>
            </div>

            <!-- Template B -->
            <div class="border border-slate-200 dark:border-slate-800 rounded-xl p-5 bg-slate-50/20 hover:border-blue-500 transition-colors flex flex-col justify-between">
                <div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-600 border border-emerald-100 dark:bg-emerald-950/20 dark:text-emerald-400">Presensi</span>
                    <h3 class="font-bold text-slate-800 dark:text-slate-100 text-sm mt-3">Rekap Kehadiran Bulanan</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                        Rangkuman total hadir, izin, sakit, alfa, dan persentase kehadiran per kelas per bulan / satu semester.
                    </p>
                </div>
                <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800 flex flex-col gap-2">
                    <form method="post" class="flex items-center gap-1.5 w-full">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="generate"/>
                        <input type="hidden" name="template" value="B"/>
                        <select name="month" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-2.5 py-1.5 text-xs focus:outline-none max-w-[120px]">
                            <option value="all">Semester Ini</option>
                            <?php foreach ($availableMonths as $m): ?>
                            <option value="<?php echo htmlspecialchars($m['val']); ?>"><?php echo htmlspecialchars($m['label']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="format" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-2.5 py-1.5 text-xs focus:outline-none">
                            <option value="pdf">PDF</option>
                            <option value="excel">Excel</option>
                        </select>
                        <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold px-3 py-1.5 rounded-lg transition-colors text-center">
                            Generate
                        </button>
                    </form>
                </div>
            </div>

            <!-- Template C -->
            <div class="border border-slate-200 dark:border-slate-800 rounded-xl p-5 bg-slate-50/20 hover:border-blue-500 transition-colors flex flex-col justify-between">
                <div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-600 border border-rose-100 dark:bg-rose-950/20 dark:text-rose-400">Analisis BK</span>
                    <h3 class="font-bold text-slate-800 dark:text-slate-100 text-sm mt-3">Daftar Siswa Berisiko</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                        Mendeteksi siswa bermasalah nilai ≤ KKM di ≥3 mapel ATAU absensi >20%. Membantu penanganan BK & Wali Kelas.
                    </p>
                </div>
                <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">
                    <form method="post" class="flex items-center gap-1.5 w-full">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="generate"/>
                        <input type="hidden" name="template" value="C"/>
                        <select name="format" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-2.5 py-1.5 text-xs focus:outline-none">
                            <option value="pdf">PDF Resmi</option>
                            <option value="excel">Excel Sheet</option>
                        </select>
                        <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold px-3 py-1.5 rounded-lg transition-colors text-center">
                            Generate
                        </button>
                    </form>
                </div>
            </div>

            <!-- Template D -->
            <div class="border border-slate-200 dark:border-slate-800 rounded-xl p-5 bg-slate-50/20 hover:border-blue-500 transition-colors flex flex-col justify-between">
                <div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-violet-50 text-violet-600 border border-violet-100 dark:bg-violet-950/20 dark:text-violet-400">Guru</span>
                    <h3 class="font-bold text-slate-800 dark:text-slate-100 text-sm mt-3">Kinerja Guru per Mapel</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                        Menampilkan kelengkapan pengisian nilai rapor, tingkat mengajar guru, dan kelengkapan administrasi guru.
                    </p>
                </div>
                <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">
                    <form method="post" class="flex items-center gap-1.5 w-full">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="generate"/>
                        <input type="hidden" name="template" value="D"/>
                        <select name="format" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-2.5 py-1.5 text-xs focus:outline-none">
                            <option value="excel">Excel Only</option>
                        </select>
                        <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold px-3 py-1.5 rounded-lg transition-colors text-center">
                            Generate
                        </button>
                    </form>
                </div>
            </div>

            <!-- Template E -->
            <div class="border border-slate-200 dark:border-slate-800 rounded-xl p-5 bg-slate-50/20 hover:border-blue-500 transition-colors flex flex-col justify-between">
                <div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-600 border border-amber-100 dark:bg-amber-950/20 dark:text-amber-400">Tren</span>
                    <h3 class="font-bold text-slate-800 dark:text-slate-100 text-sm mt-3">Tren Akademik Semester</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                        Grafik garis tren perkembangan nilai rata-rata sekolah & tingkat kehadiran sekolah untuk 6 semester terakhir.
                    </p>
                </div>
                <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">
                    <form method="post" class="flex items-center gap-1.5 w-full">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="generate"/>
                        <input type="hidden" name="template" value="E"/>
                        <select name="format" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-2.5 py-1.5 text-xs focus:outline-none">
                            <option value="pdf">PDF Only</option>
                        </select>
                        <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold px-3 py-1.5 rounded-lg transition-colors text-center">
                            Generate
                        </button>
                    </form>
                </div>
            </div>

            <!-- Template F -->
            <div class="border border-slate-200 dark:border-slate-800 rounded-xl p-5 bg-slate-50/20 hover:border-blue-500 transition-colors flex flex-col justify-between">
                <div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-purple-50 text-purple-600 border border-purple-100 dark:bg-purple-950/20 dark:text-purple-400">Resmi</span>
                    <h3 class="font-bold text-slate-800 dark:text-slate-100 text-sm mt-3">Laporan Ke Dinas Pendidikan</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                        Laporan resmi berformat khusus dinas. Berisi kop sekolah, NPSN, nama kepala sekolah, ttd digital, data kelulusan.
                    </p>
                </div>
                <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">
                    <form method="post" class="flex items-center gap-1.5 w-full">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="generate"/>
                        <input type="hidden" name="template" value="F"/>
                        <select name="format" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-2.5 py-1.5 text-xs focus:outline-none">
                            <option value="pdf">PDF Dinas</option>
                        </select>
                        <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold px-3 py-1.5 rounded-lg transition-colors text-center">
                            Generate
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Progress Pengisian & Persetujuan Rapor -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm">
        <h2 class="text-lg font-black text-slate-800 dark:text-slate-100 mb-6 flex items-center gap-2">
            <span>📊</span> Progress Pengisian &amp; Persetujuan Rapor
        </h2>

        <div class="space-y-6">
            <?php foreach ($progressTingkat as $gName => $gStats): 
                $color = 'bg-blue-600';
                if ($gName === 'VII') $color = 'bg-emerald-500';
                if ($gName === 'VIII') $color = 'bg-blue-600';
                if ($gName === 'IX') $color = 'bg-amber-500';
            ?>
            <a href="<?php echo route('pages/kepsek/approval.php?grade=' . $gName); ?>" class="block group border border-slate-100 dark:border-slate-800 rounded-xl p-4 bg-slate-50/10 hover:bg-slate-50/50 dark:hover:bg-slate-800/20 transition-all">
                <div class="flex justify-between items-center text-sm mb-2 font-semibold">
                    <span class="text-slate-700 dark:text-slate-350 group-hover:text-blue-600 transition-colors">
                        Tingkat Kelas <?php echo $gName; ?> (<?php echo $gStats['rombel']; ?> rombel · <?php echo $gStats['siswa']; ?> siswa)
                    </span>
                    <span class="text-slate-800 dark:text-slate-200"><?php echo $gStats['percentage']; ?>% selesai</span>
                </div>
                <div class="w-full bg-slate-100 dark:bg-slate-800 h-2.5 rounded-full overflow-hidden">
                    <div class="<?php echo $color; ?> h-full rounded-full transition-all group-hover:opacity-90" style="width: <?php echo $gStats['percentage']; ?>%"></div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Riwayat Laporan Digenerate -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm">
        <h2 class="text-lg font-black text-slate-800 dark:text-slate-100 mb-6 flex items-center gap-2">
            <span>⏳</span> Riwayat Laporan Digenerate
        </h2>

        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 uppercase tracking-wider text-xs font-bold bg-slate-50/50 dark:bg-slate-850/20">
                        <th class="px-5 py-3">Nama Laporan</th>
                        <th class="px-5 py-3">Format</th>
                        <th class="px-5 py-3">Pembuat</th>
                        <th class="px-5 py-3">Waktu Generate</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <?php if (empty($historyLogs)): ?>
                    <tr>
                        <td colspan="5" class="px-5 py-8 text-center text-slate-450 dark:text-slate-500 font-medium">Belum ada riwayat laporan yang dibuat.</td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($historyLogs as $log): 
                        $tNames = [
                            'A' => 'Rekap Nilai per Kelas',
                            'B' => 'Rekap Kehadiran Bulanan',
                            'C' => 'Daftar Siswa Berisiko',
                            'D' => 'Kinerja Guru per Mapel',
                            'E' => 'Tren Akademik Semester',
                            'F' => 'Laporan Dinas Pendidikan'
                        ];
                        $typeName = $tNames[$log['tipe_laporan']] ?? 'Laporan Kustom';
                    ?>
                    <tr class="hover:bg-slate-50/40 dark:hover:bg-slate-800/10">
                        <td class="px-5 py-4 font-bold text-slate-800 dark:text-slate-250">
                            <?php echo $typeName; ?>
                        </td>
                        <td class="px-5 py-4">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold <?php echo $log['format'] === 'pdf' ? 'bg-rose-50 text-rose-600 dark:bg-rose-950/20 dark:text-rose-455' : 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/20 dark:text-emerald-455'; ?>">
                                <?php echo strtoupper($log['format']); ?>
                            </span>
                        </td>
                        <td class="px-5 py-4 text-slate-550 dark:text-slate-400 font-medium">
                            <?php echo htmlspecialchars($log['pembuat'] ?? '-'); ?>
                        </td>
                        <td class="px-5 py-4 text-slate-500 dark:text-slate-400 text-xs">
                            <?php echo date('d M Y H:i', strtotime($log['waktu_generate'])); ?>
                        </td>
                        <td class="px-5 py-4 text-right">
                            <?php if ($log['path_file'] === 'processing'): ?>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold bg-amber-50 text-amber-700 dark:bg-amber-950/20 dark:text-amber-400 animate-pulse">
                                    🔄 Memproses...
                                </span>
                            <?php else: ?>
                                <a href="<?php echo route('downloads/' . htmlspecialchars($log['path_file'])); ?>" class="inline-flex items-center gap-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-350 px-3 py-1.5 rounded-lg text-xs font-bold transition-all" download>
                                    📥 Unduh
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
