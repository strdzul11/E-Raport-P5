<?php
require __DIR__ . '/../../config/config.php';
requireRole(['guru']);
require_once __DIR__ . '/../../config/academic.php';

$title = t('student_reports');

$activeYear = getActiveAcademicYear($pdo);
$activeSem = getActiveSemester($pdo);

// Get classes where teacher has assignments
$classes = $pdo->prepare('SELECT DISTINCT c.id, c.name FROM penugasan_guru ta JOIN kelas c ON c.id = ta.class_id WHERE ta.teacher_id = ? ORDER BY c.name');
$classes->execute([$_SESSION['user']['id']]);
$classes = $classes->fetchAll();

$selectedClass = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$selectedSubject = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;

// Validate class access
$allowedClassIds = array_map('intval', array_column($classes, 'id'));
if ($selectedClass && !in_array($selectedClass, $allowedClassIds, true)) {
    $_SESSION['flash_error'] = 'Akses ditolak: Anda tidak mengampu kelas ini.';
    header('Location: ' . route('pages/guru/student_reports.php'));
    exit;
}

// Get subjects for selected class
$subjects = [];
if ($selectedClass) {
    $subjects = $pdo->prepare('SELECT DISTINCT s.id, s.name FROM penugasan_guru ta JOIN mata_pelajaran s ON s.id = ta.subject_id WHERE ta.teacher_id = ? AND ta.class_id = ? ORDER BY s.name');
    $subjects->execute([$_SESSION['user']['id'], $selectedClass]);
    $subjects = $subjects->fetchAll();

    // Validate subject access for this class
    $allowedSubjectIds = array_map('intval', array_column($subjects, 'id'));
    if ($selectedSubject && !in_array($selectedSubject, $allowedSubjectIds, true)) {
        $_SESSION['flash_error'] = 'Akses ditolak: Anda tidak mengampu mata pelajaran ini di kelas tersebut.';
        header('Location: ' . route('pages/guru/student_reports.php?class_id=' . $selectedClass));
        exit;
    }
}

// Get student performance data
$studentReports = [];
if ($selectedClass && $selectedSubject) {
    $studentReports = $pdo->prepare('
        SELECT s.id, s.name AS student_name,
               gc.uh, gc.pts, gc.pas,
               g.final_score,
               sub.kkm,
               COUNT(*) AS total_attendance,
               SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) AS present_count,
               SUM(CASE WHEN a.status = "izin" THEN 1 ELSE 0 END) AS permission_count,
               SUM(CASE WHEN a.status = "sakit" THEN 1 ELSE 0 END) AS sick_count,
               SUM(CASE WHEN a.status = "alfa" THEN 1 ELSE 0 END) AS absent_count
        FROM siswa s
        LEFT JOIN komponen_nilai gc ON gc.student_id = s.id AND gc.subject_id = ? AND gc.academic_year_id = ? AND gc.semester_id = ?
        LEFT JOIN nilai g ON g.student_id = s.id AND g.subject_id = ? AND g.academic_year_id = ? AND g.semester_id = ?
        LEFT JOIN mata_pelajaran sub ON sub.id = ?
        LEFT JOIN kehadiran a ON a.student_id = s.id AND a.academic_year_id = ? AND a.semester_id = ?
        WHERE s.class_id = ?
        GROUP BY s.id, s.name
        ORDER BY s.name
    ');
    $studentReports->execute([$selectedSubject, (int)$activeYear['id'], (int)$activeSem['id'], $selectedSubject, (int)$activeYear['id'], (int)$activeSem['id'], $selectedSubject, (int)$activeYear['id'], (int)$activeSem['id'], $selectedClass]);
    $studentReports = $studentReports->fetchAll();
}

// Pagination setup
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit = 10; // Number of students per page
$totalItems = count($studentReports);
$totalPages = ceil($totalItems / $limit);
$page = min($page, max(1, $totalPages));
$offset = ($page - 1) * $limit;
$paginatedReports = array_slice($studentReports, $offset, $limit);

ob_start();
?>
<div class="mb-6">
    <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white"><?php echo t('student_reports'); ?></h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Periode Akademik: <span class="font-medium text-slate-700 dark:text-slate-300"><?php echo htmlspecialchars($activeYear['name'] ?? 'N/A'); ?> — <?php echo htmlspecialchars($activeSem['name'] ?? 'N/A'); ?></span></p>
</div>

<!-- Filters -->
<form method="get" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm grid gap-4 sm:grid-cols-3 items-end mb-6">
    <div>
        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-2">Kelas</label>
        <select name="class_id" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500" onchange="this.form.submit()">
            <option value="">Pilih Kelas</option>
            <?php foreach ($classes as $class): ?>
            <option value="<?php echo (int)$class['id']; ?>" <?php echo $selectedClass === (int)$class['id'] ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($class['name']); ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-2">Mata Pelajaran</label>
        <select name="subject_id" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500" onchange="this.form.submit()">
            <option value="">Pilih Mata Pelajaran</option>
            <?php foreach ($subjects as $subject): ?>
            <option value="<?php echo (int)$subject['id']; ?>" <?php echo $selectedSubject === (int)$subject['id'] ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($subject['name']); ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <button type="submit" class="rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-medium px-4 py-2 text-sm w-full transition-colors shadow-sm">Tampilkan Laporan</button>
    </div>
</form>

<?php if ($selectedClass && $selectedSubject && !empty($studentReports)): ?>
<!-- Report Summary -->
<div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-sm mb-6">
    <h3 class="font-bold text-slate-800 dark:text-white text-base mb-4">Ringkasan Laporan</h3>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 text-center">
        <?php 
        $totalStudents = count($studentReports);
        $studentsWithGrades = count(array_filter($studentReports, function($s) { return $s['final_score'] !== null; }));
        $passingStudents = count(array_filter($studentReports, function($s) { return $s['final_score'] >= $s['kkm']; }));
        $avgScore = $studentsWithGrades > 0 ? array_sum(array_column(array_filter($studentReports, function($s) { return $s['final_score'] !== null; }), 'final_score')) / $studentsWithGrades : 0;
        ?>
        <div class="p-3 bg-slate-50 dark:bg-slate-950/40 rounded-lg border border-slate-100 dark:border-slate-800/60">
            <div class="text-2xl font-bold text-blue-600 dark:text-blue-400"><?php echo $totalStudents; ?></div>
            <div class="text-xs font-medium text-slate-500 dark:text-slate-400 mt-1"><?php echo t('total_students_label'); ?></div>
        </div>
        <div class="p-3 bg-slate-50 dark:bg-slate-950/40 rounded-lg border border-slate-100 dark:border-slate-800/60">
            <div class="text-2xl font-bold text-green-600 dark:text-green-400"><?php echo $studentsWithGrades; ?></div>
            <div class="text-xs font-medium text-slate-500 dark:text-slate-400 mt-1">Sudah Dinilai</div>
        </div>
        <div class="p-3 bg-slate-50 dark:bg-slate-950/40 rounded-lg border border-slate-100 dark:border-slate-800/60">
            <div class="text-2xl font-bold text-purple-600 dark:text-purple-400"><?php echo $passingStudents; ?></div>
            <div class="text-xs font-medium text-slate-500 dark:text-slate-400 mt-1">Tuntas</div>
        </div>
        <div class="p-3 bg-slate-50 dark:bg-slate-950/40 rounded-lg border border-slate-100 dark:border-slate-800/60">
            <div class="text-2xl font-bold text-orange-600 dark:text-orange-400"><?php echo number_format($avgScore, 2); ?></div>
            <div class="text-xs font-medium text-slate-500 dark:text-slate-400 mt-1">Rata-rata Nilai</div>
        </div>
    </div>
</div>

<!-- Student Details -->
<div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden">
    <div class="px-4 py-3.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-850/50 font-bold text-slate-800 dark:text-white">Detail Performa Siswa</div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left border-collapse">
            <thead>
                <tr class="border-b border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 uppercase tracking-wider text-xs font-semibold bg-slate-50/50 dark:bg-slate-850/20">
                    <th class="px-4 py-3">Siswa</th>
                    <th class="px-4 py-3 text-center">UH</th>
                    <th class="px-4 py-3 text-center">PTS</th>
                    <th class="px-4 py-3 text-center">PAS</th>
                    <th class="px-4 py-3 text-center">Nilai Akhir</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3">Kehadiran</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-850">
            <?php foreach ($paginatedReports as $student): ?>
                <?php 
                $status = 'Belum Lengkap';
                $statusColor = 'bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-200 border-slate-200 dark:border-slate-700';
                if ($student['final_score'] !== null) {
                    if ($student['final_score'] >= $student['kkm']) {
                        $status = 'Tuntas';
                        $statusColor = 'bg-green-50 dark:bg-green-900/30 text-green-800 dark:text-green-300 border-green-200 dark:border-green-800';
                    } else {
                        $status = 'Belum Tuntas';
                        $statusColor = 'bg-red-50 dark:bg-red-900/30 text-red-800 dark:text-red-300 border-red-200 dark:border-red-800';
                    }
                }
                
                $attendanceRate = $student['total_attendance'] > 0 ? 
                    (($student['present_count'] + $student['permission_count']) / $student['total_attendance']) * 100 : 0;
                ?>
                <tr class="hover:bg-slate-50 dark:hover:bg-slate-850/50">
                    <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white"><?php echo htmlspecialchars($student['student_name']); ?></td>
                    <td class="px-4 py-3 text-center text-slate-750 dark:text-slate-300"><?php echo $student['uh'] ?: '-'; ?></td>
                    <td class="px-4 py-3 text-center text-slate-750 dark:text-slate-300"><?php echo $student['pts'] ?: '-'; ?></td>
                    <td class="px-4 py-3 text-center text-slate-750 dark:text-slate-300"><?php echo $student['pas'] ?: '-'; ?></td>
                    <td class="px-4 py-3 text-center">
                        <?php if ($student['final_score'] !== null): ?>
                            <span class="<?php echo $student['final_score'] >= $student['kkm'] ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400'; ?> font-bold text-base">
                                <?php echo (int)$student['final_score']; ?>
                            </span>
                        <?php else: ?>
                            <span class="text-slate-400 dark:text-slate-600">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-center">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border <?php echo $statusColor; ?>">
                            <?php echo $status; ?>
                        </span>
                    </td>
                    <td class="px-4 py-3">
                        <?php if ($student['total_attendance'] > 0): ?>
                            <div class="text-xs space-y-0.5 text-slate-600 dark:text-slate-400">
                                <div>Hadir: <span class="font-medium text-slate-800 dark:text-slate-200"><?php echo (int)$student['present_count']; ?></span> | Alfa: <span class="font-medium text-slate-800 dark:text-slate-200"><?php echo (int)$student['absent_count']; ?></span></div>
                                <div class="<?php echo $attendanceRate >= 90 ? 'text-green-600 dark:text-green-400' : ($attendanceRate >= 80 ? 'text-yellow-600 dark:text-yellow-405' : 'text-red-600 dark:text-red-400'); ?> font-semibold">
                                    Persentase: <?php echo number_format($attendanceRate, 1); ?>%
                                </div>
                            </div>
                        <?php else: ?>
                            <span class="text-slate-400 dark:text-slate-600 text-xs">Tidak ada data</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- PAGINATION CONTROLS -->
    <?php if ($totalPages > 1): ?>
    <div class="flex items-center justify-between border-t border-slate-200 dark:border-slate-800 px-4 py-3 bg-slate-50/50 dark:bg-slate-900/50">
        <div class="flex flex-1 justify-between sm:hidden">
            <?php if ($page > 1): ?>
                <a href="?class_id=<?php echo $selectedClass; ?>&subject_id=<?php echo $selectedSubject; ?>&page=<?php echo $page - 1; ?>" class="relative inline-flex items-center rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-4 py-2 text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-750 transition-colors">Sebelumnya</a>
            <?php else: ?>
                <span class="relative inline-flex items-center rounded-lg border border-slate-100 dark:border-slate-850 bg-slate-100/60 dark:bg-slate-900/40 px-4 py-2 text-sm font-semibold text-slate-400 dark:text-slate-600 cursor-not-allowed">Sebelumnya</span>
            <?php endif; ?>
            
            <?php if ($page < $totalPages): ?>
                <a href="?class_id=<?php echo $selectedClass; ?>&subject_id=<?php echo $selectedSubject; ?>&page=<?php echo $page + 1; ?>" class="relative ml-3 inline-flex items-center rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-4 py-2 text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-750 transition-colors">Berikutnya</a>
            <?php else: ?>
                <span class="relative ml-3 inline-flex items-center rounded-lg border border-slate-100 dark:border-slate-850 bg-slate-100/60 dark:bg-slate-900/40 px-4 py-2 text-sm font-semibold text-slate-400 dark:text-slate-600 cursor-not-allowed">Berikutnya</span>
            <?php endif; ?>
        </div>
        <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">
            <div>
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    Menampilkan
                    <span class="font-semibold text-slate-900 dark:text-white"><?php echo $offset + 1; ?></span>
                    sampai
                    <span class="font-semibold text-slate-900 dark:text-white"><?php echo min($offset + $limit, $totalItems); ?></span>
                    dari
                    <span class="font-semibold text-slate-900 dark:text-white"><?php echo $totalItems; ?></span>
                    siswa
                </p>
            </div>
            <div>
                <nav class="isolate inline-flex -space-x-px rounded-lg shadow-sm bg-white dark:bg-slate-800 ring-1 ring-slate-200 dark:ring-slate-700" aria-label="Pagination">
                    <!-- Previous button -->
                    <?php if ($page > 1): ?>
                        <a href="?class_id=<?php echo $selectedClass; ?>&subject_id=<?php echo $selectedSubject; ?>&page=<?php echo $page - 1; ?>" class="relative inline-flex items-center rounded-l-lg px-3 py-2 text-slate-500 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors focus:z-20">
                            <span class="sr-only">Sebelumnya</span>
                            &larr;
                        </a>
                    <?php else: ?>
                        <span class="relative inline-flex items-center rounded-l-lg px-3 py-2 text-slate-300 dark:text-slate-600 cursor-not-allowed bg-slate-50/50 dark:bg-slate-900/30">&larr;</span>
                    <?php endif; ?>

                    <!-- Page numbers -->
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <?php if ($i === $page): ?>
                            <span aria-current="page" class="relative z-10 inline-flex items-center bg-blue-600 px-4 py-2 text-sm font-bold text-white focus:z-20"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="?class_id=<?php echo $selectedClass; ?>&subject_id=<?php echo $selectedSubject; ?>&page=<?php echo $i; ?>" class="relative inline-flex items-center px-4 py-2 text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors border-l border-slate-200 dark:border-slate-700 first:border-0 focus:z-20"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <!-- Next button -->
                    <?php if ($page < $totalPages): ?>
                        <a href="?class_id=<?php echo $selectedClass; ?>&subject_id=<?php echo $selectedSubject; ?>&page=<?php echo $page + 1; ?>" class="relative inline-flex items-center rounded-r-lg px-3 py-2 text-slate-500 dark:text-slate-400 border-l border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors focus:z-20">
                            <span class="sr-only">Berikutnya</span>
                            &rarr;
                        </a>
                    <?php else: ?>
                        <span class="relative inline-flex items-center rounded-r-lg px-3 py-2 text-slate-300 dark:text-slate-600 cursor-not-allowed bg-slate-50/50 dark:bg-slate-900/30 border-l border-slate-200 dark:border-slate-700">&rarr;</span>
                    <?php endif; ?>
                </nav>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php elseif ($selectedClass && $selectedSubject): ?>
<div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-8 text-center shadow-sm">
    <div class="text-slate-500 dark:text-slate-400">Tidak ada siswa untuk kelas dan mata pelajaran yang dipilih.</div>
</div>
<?php else: ?>
<div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-8 text-center shadow-sm">
    <div class="text-slate-500 dark:text-slate-400">Silakan pilih kelas dan mata pelajaran untuk menampilkan laporan.</div>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
