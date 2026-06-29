<?php
require __DIR__ . '/../../config/config.php';
requireRole(['siswa']);
require_once __DIR__ . '/../../config/school_settings.php';

$title = t('siswa_dashboard');

$schoolBranding = SchoolSettings::getBranding($pdo);
$schoolName = $schoolBranding['name'] ?? 'SMP Negeri 1 Contoh';

$student = $pdo->prepare('
    SELECT s.id, s.name, c.name AS class_name 
    FROM siswa s 
    LEFT JOIN kelas c ON c.id = s.class_id 
    WHERE s.user_id = ?
    LIMIT 1
');
$student->execute([$_SESSION['user']['id']]);
$student = $student->fetch();

$academicPeriod = $pdo->query('
    SELECT ay.name AS year_name, sem.name AS sem_name
    FROM tahun_akademik ay
    JOIN semester sem ON sem.academic_year_id = ay.id
    WHERE ay.is_active = 1 AND sem.is_active = 1
    LIMIT 1
')->fetch();

$grades = [];
if ($student) {
    $stmt = $pdo->prepare('
        SELECT sub.name AS subject, g.final_score, sub.kkm 
        FROM nilai g 
        JOIN mata_pelajaran sub ON sub.id = g.subject_id 
        WHERE g.student_id = ? 
        ORDER BY g.final_score ASC
    ');
    $stmt->execute([$student['id']]);
    $grades = $stmt->fetchAll();
}

$attendance = [];
if ($student) {
    $stmt = $pdo->prepare('
        SELECT date, status 
        FROM kehadiran 
        WHERE student_id = ? 
        ORDER BY date DESC 
        LIMIT 30
    ');
    $stmt->execute([$student['id']]);
    $attendance = $stmt->fetchAll();
}

// Calculate summary stats
$totalScore = 0;
$subjectCount = count($grades);
$highestScore = 0;
$highestSubject = '';
$belowKkmCount = 0;
$belowKkmAlerts = [];

foreach ($grades as $g) {
    $score = (int)$g['final_score'];
    $kkm = (int)($g['kkm'] ?? 70);
    $totalScore += $score;
    
    if ($score > $highestScore) {
        $highestScore = $score;
        $highestSubject = $g['subject'];
    }
    
    if ($score < $kkm) {
        $belowKkmCount++;
        $belowKkmAlerts[] = "Nilai " . htmlspecialchars($g['subject']) . " kamu di bawah KKM ($kkm). Segera temui guru untuk bimbingan.";
    }
}

$averageScore = $subjectCount > 0 ? round($totalScore / $subjectCount, 1) : 0.0;

$totalAttendance = count($attendance);
$presentCount = 0;
foreach ($attendance as $a) {
    if ($a['status'] === 'hadir') {
        $presentCount++;
    }
}
$attendanceRate = $totalAttendance > 0 ? round(($presentCount / $totalAttendance) * 100) : 0;

if (!function_exists('indonesianDate')) {
    function indonesianDate($dateStr) {
        $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $months = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $time = strtotime($dateStr);
        $day = $days[date('w', $time)];
        $d = date('j', $time);
        $m = $months[date('n', $time)];
        $y = date('Y', $time);
        return "$day, $d $m $y";
    }
}

ob_start();
?>

<?php if ($student): ?>
<!-- Profile & School Branding Bar -->
<div class="flex flex-col sm:flex-row items-center justify-between gap-4 mb-6 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-4 shadow-sm">
    <span class="font-display font-bold text-slate-800 dark:text-white tracking-wide text-lg text-center sm:text-left"><?php echo htmlspecialchars($schoolName); ?></span>
    <div class="flex items-center gap-3 bg-slate-100/50 dark:bg-slate-700/50 border border-slate-200/20 dark:border-slate-700/20 rounded-full py-1.5 pl-2 pr-4 shadow-inner">
        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-emerald-800 text-white text-xs font-bold select-none font-display shrink-0">
            <?php 
            $names = explode(' ', $student['name']);
            $initials = '';
            foreach ($names as $n) {
                $initials .= mb_substr($n, 0, 1);
            }
            echo htmlspecialchars(mb_strtoupper(mb_substr($initials, 0, 2)));
            ?>
        </span>
        <span class="text-sm font-semibold text-slate-800 dark:text-slate-250 truncate max-w-[200px]">
            <?php echo htmlspecialchars($student['name']); ?> · <span class="text-slate-500 font-normal"><?php echo htmlspecialchars($student['class_name'] ?? '-'); ?></span>
        </span>
    </div>
</div>

<!-- Auto Alerts Box -->
<?php if (!empty($belowKkmAlerts)): ?>
<div class="space-y-3 mb-6">
    <?php foreach ($belowKkmAlerts as $alert): ?>
    <div class="flex items-start gap-3 p-4 rounded-xl border border-amber-200/50 bg-amber-50 dark:bg-amber-950/20 dark:border-amber-900/30 text-amber-800 dark:text-amber-200 shadow-sm transition-all duration-300">
        <span class="text-lg leading-none shrink-0">⚠️</span>
        <span class="text-sm font-medium leading-normal"><?php echo $alert; ?></span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Welcome Greeting -->
<div class="mb-6">
    <h1 class="text-3xl font-extrabold text-slate-900 dark:text-white font-display">
        Halo, <?php echo htmlspecialchars(explode(' ', $student['name'])[0]); ?>! 👋
    </h1>
    <p class="text-sm text-slate-500 dark:text-slate-400 mt-1.5 font-medium">
        Semester <?php echo htmlspecialchars($academicPeriod['sem_name'] ?? '-'); ?> <?php echo htmlspecialchars($academicPeriod['year_name'] ?? '-'); ?> · <?php echo indonesianDate(date('Y-m-d')); ?>
    </p>
</div>

<!-- Summary Cards Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
    <!-- Rata-rata nilai -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm hover:shadow-md hover:scale-[1.02] active:scale-100 transition-all duration-200 flex items-center justify-between group">
        <div>
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Rata-rata nilai</div>
            <div class="text-3xl font-extrabold text-slate-800 dark:text-slate-100"><?php echo number_format($averageScore, 1); ?></div>
        </div>
        <div class="h-12 w-12 rounded-xl bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 flex items-center justify-center text-2xl select-none group-hover:bg-blue-600 group-hover:text-white transition-all duration-200">
            📊
        </div>
    </div>

    <!-- Kehadiran -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm hover:shadow-md hover:scale-[1.02] active:scale-100 transition-all duration-200 flex items-center justify-between group">
        <div>
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Kehadiran</div>
            <div class="text-3xl font-extrabold text-slate-800 dark:text-slate-100"><?php echo $attendanceRate; ?>%</div>
        </div>
        <div class="h-12 w-12 rounded-xl bg-violet-50 dark:bg-violet-900/30 text-violet-600 dark:text-violet-400 flex items-center justify-center text-2xl select-none group-hover:bg-violet-600 group-hover:text-white transition-all duration-200">
            📅
        </div>
    </div>

    <!-- Nilai tertinggi -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm hover:shadow-md hover:scale-[1.02] active:scale-100 transition-all duration-200 flex items-center justify-between group">
        <div>
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Nilai tertinggi</div>
            <div class="text-3xl font-extrabold text-slate-800 dark:text-slate-100">
                <?php echo $highestScore; ?> 
                <span class="text-sm font-semibold text-slate-500 block sm:inline mt-0.5 sm:mt-0"><?php echo htmlspecialchars($highestSubject); ?></span>
            </div>
        </div>
        <div class="h-12 w-12 rounded-xl bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-2xl select-none group-hover:bg-emerald-600 group-hover:text-white transition-all duration-200">
            🏆
        </div>
    </div>

    <!-- Di bawah KKM -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm hover:shadow-md hover:scale-[1.02] active:scale-100 transition-all duration-200 flex items-center justify-between group">
        <div>
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Di bawah KKM</div>
            <div class="text-3xl font-extrabold <?php echo $belowKkmCount > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-800 dark:text-slate-100'; ?>">
                <?php echo $belowKkmCount; ?> 
                <span class="text-sm font-semibold text-slate-500">mapel</span>
            </div>
        </div>
        <div class="h-12 w-12 rounded-xl <?php echo $belowKkmCount > 0 ? 'bg-rose-50 dark:bg-rose-900/30 text-rose-600 dark:text-rose-400' : 'bg-slate-50 dark:bg-slate-900/10 text-slate-400'; ?> flex items-center justify-center text-2xl select-none group-hover:bg-rose-600 group-hover:text-white transition-all duration-200">
            ⚠️
        </div>
    </div>
</div>

<!-- Two Columns Layout -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
    
    <!-- LEFT PANEL: Nilai (2 Columns Width) -->
    <div class="lg:col-span-2 space-y-6">
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/20 flex items-center justify-between">
                <h3 class="font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                    <span>📖</span> Nilai per mata pelajaran
                </h3>
                <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Urutan Terendah ke Tertinggi</span>
            </div>
            <div class="p-5">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-slate-400 dark:text-slate-500 border-b border-slate-100 dark:border-slate-700">
                                <th class="pb-3 font-semibold">Mata Pelajaran</th>
                                <th class="pb-3 font-semibold text-right">Nilai Akhir</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                            <?php if (empty($grades)): ?>
                            <tr>
                                <td colspan="2" class="py-6 text-center text-slate-500"><?php echo t('no_data'); ?></td>
                            </tr>
                            <?php endif; ?>
                            <?php foreach ($grades as $g): 
                                $score = (int)$g['final_score'];
                                $kkm = (int)($g['kkm'] ?? 70);
                                
                                // Color category
                                if ($score >= $kkm) {
                                    $pillClass = 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-400 border border-emerald-100/30 dark:border-emerald-800/20';
                                } elseif ($score >= $kkm - 5) {
                                    $pillClass = 'bg-amber-50 text-amber-700 dark:bg-amber-950/30 dark:text-amber-400 border border-amber-100/30 dark:border-amber-800/20';
                                } else {
                                    $pillClass = 'bg-rose-50 text-rose-700 dark:bg-rose-950/30 dark:text-rose-400 border border-rose-100/30 dark:border-rose-800/20';
                                }
                            ?>
                            <tr class="hover:bg-slate-50/40 dark:hover:bg-slate-750/30 transition-colors">
                                <td class="py-3.5 font-medium text-slate-700 dark:text-slate-200">
                                    <?php echo htmlspecialchars($g['subject']); ?>
                                    <?php if ($score < $kkm): ?>
                                        <span class="inline-block ml-1 text-xs text-rose-500" title="Di bawah KKM">⚠️</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3.5 text-right">
                                    <span class="inline-block px-3 py-1 rounded-full text-xs font-black <?php echo $pillClass; ?>">
                                        <?php echo $score; ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- RIGHT PANEL: Kehadiran & Fitur Baru (1 Column Width) -->
    <div class="space-y-6">
        <!-- Kehadiran Terbaru Card -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/20">
                <h3 class="font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                    <span>📅</span> Kehadiran terbaru
                </h3>
            </div>
            <div class="p-5">
                <div class="space-y-3.5">
                    <?php if (empty($attendance)): ?>
                        <p class="text-sm text-slate-500 text-center py-6">Belum ada data kehadiran.</p>
                    <?php endif; ?>
                    <?php 
                    $recentAttendance = array_slice($attendance, 0, 7);
                    foreach ($recentAttendance as $a): 
                        $status = $a['status'];
                        
                        if ($status === 'hadir') {
                            $badgeClass = 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-400 border border-emerald-100 dark:border-emerald-900/30';
                            $statusLabel = 'Hadir';
                        } elseif ($status === 'izin') {
                            $badgeClass = 'bg-amber-50 text-amber-700 dark:bg-amber-950/30 dark:text-amber-400 border border-amber-100 dark:border-amber-900/30';
                            $statusLabel = 'Izin';
                        } elseif ($status === 'sakit') {
                            $badgeClass = 'bg-blue-50 text-blue-700 dark:bg-blue-950/30 dark:text-blue-400 border border-blue-100 dark:border-blue-900/30';
                            $statusLabel = 'Sakit';
                        } else {
                            $badgeClass = 'bg-rose-50 text-rose-700 dark:bg-rose-950/30 dark:text-rose-400 border border-rose-100 dark:border-rose-900/30';
                            $statusLabel = 'Alfa';
                        }
                        
                        $formattedDate = date('d M', strtotime($a['date']));
                    ?>
                    <div class="flex items-center justify-between text-sm">
                        <span class="font-medium text-slate-655 dark:text-slate-400"><?php echo $formattedDate; ?></span>
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?php echo $badgeClass; ?>"><?php echo $statusLabel; ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Tugas Mendatang Card -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/20">
                <h3 class="font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                    <span>📋</span> Tugas mendatang
                </h3>
            </div>
            <div class="p-5">
                <div class="space-y-4.5">
                    <?php 
                    $upcomingTasks = [
                        ['title' => 'UTS IPA', 'date' => 'Senin, 16 Jun', 'color' => 'bg-emerald-500'],
                        ['title' => 'Tugas B. Inggris', 'date' => 'Rabu, 18 Jun', 'color' => 'bg-blue-500'],
                        ['title' => 'Presentasi IPS', 'date' => 'Jum, 20 Jun', 'color' => 'bg-amber-500'],
                    ];
                    foreach ($upcomingTasks as $task):
                    ?>
                    <div class="flex items-center justify-between text-sm group">
                        <div class="flex items-center gap-3">
                            <span class="h-2.5 w-2.5 rounded-full <?php echo $task['color']; ?> ring-4 ring-slate-100 dark:ring-slate-800 group-hover:scale-125 transition-transform duration-200"></span>
                            <span class="font-semibold text-slate-700 dark:text-slate-300"><?php echo htmlspecialchars($task['title']); ?></span>
                        </div>
                        <span class="text-xs text-slate-500 dark:text-slate-450"><?php echo htmlspecialchars($task['date']); ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bottom Section: Progress KKM per mapel -->
<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/20">
        <h3 class="font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
            <span>📊</span> Progress KKM per mapel
        </h3>
    </div>
    <div class="p-5 space-y-5">
        <?php foreach ($grades as $g): 
            $score = (int)$g['final_score'];
            $kkm = (int)($g['kkm'] ?? 70);
            $progressWidth = min(100, max(0, $score));
            
            if ($score < $kkm) {
                $barColor = 'bg-rose-500';
                $warningIcon = '<span class="text-xs text-rose-500 ml-1">⚠️</span>';
            } elseif ($score >= 80) {
                $barColor = 'bg-emerald-500';
                $warningIcon = '';
            } else {
                $barColor = 'bg-blue-500';
                $warningIcon = '';
            }
        ?>
        <div class="space-y-2">
            <div class="flex justify-between items-center text-sm font-medium">
                <span class="text-slate-700 dark:text-slate-300">
                    <?php echo htmlspecialchars($g['subject']); ?>
                    <?php echo $warningIcon; ?>
                </span>
                <span class="text-slate-600 dark:text-slate-400 font-bold"><?php echo $score; ?>/<?php echo $kkm; ?></span>
            </div>
            <div class="w-full bg-slate-100 dark:bg-slate-700 h-2.5 rounded-full overflow-hidden shadow-inner">
                <div class="h-full rounded-full transition-all duration-500 <?php echo $barColor; ?>" style="width: <?php echo $progressWidth; ?>%"></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php else: ?>
<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-6 text-center text-slate-500">
    <?php echo t('student_data_not_found'); ?>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
