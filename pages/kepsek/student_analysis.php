<?php
require __DIR__ . '/../../config/config.php';
requireRole(['kepala_sekolah']);
require_once __DIR__ . '/../../config/academic.php';

$title = t('student_analysis');

$activeYear = getActiveAcademicYear($pdo);
$activeSem = getActiveSemester($pdo);

// Get detailed student analysis
$studentPerformanceStmt = $pdo->prepare('
    SELECT s.id, s.name AS student_name, c.name AS class_name,
           AVG(g.final_score) AS avg_score,
           COUNT(g.final_score) AS subject_count,
           SUM(CASE WHEN g.final_score >= 70 THEN 1 ELSE 0 END) AS pass_count
    FROM siswa s
    LEFT JOIN kelas c ON c.id = s.class_id
    LEFT JOIN nilai g ON g.student_id = s.id AND g.academic_year_id = ? AND g.semester_id = ?
    GROUP BY s.id, s.name, c.name
    ORDER BY avg_score DESC
');
$studentPerformanceStmt->execute([(int)$activeYear['id'], (int)$activeSem['id']]);
$studentPerformance = $studentPerformanceStmt->fetchAll();

$attendanceAnalysisStmt = $pdo->prepare('
    SELECT s.id, s.name AS student_name, c.name AS class_name,
           COUNT(*) AS total_days,
           SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) AS present_days,
           SUM(CASE WHEN a.status = "izin" THEN 1 ELSE 0 END) AS permission_days,
           SUM(CASE WHEN a.status = "sakit" THEN 1 ELSE 0 END) AS sick_days,
           SUM(CASE WHEN a.status = "alfa" THEN 1 ELSE 0 END) AS absent_days
    FROM siswa s
    LEFT JOIN kelas c ON c.id = s.class_id
    LEFT JOIN kehadiran a ON a.student_id = s.id AND a.academic_year_id = ? AND a.semester_id = ?
    GROUP BY s.id, s.name, c.name
    ORDER BY present_days DESC
');
$attendanceAnalysisStmt->execute([(int)$activeYear['id'], (int)$activeSem['id']]);
$attendanceAnalysis = $attendanceAnalysisStmt->fetchAll();

// Merge performance and attendance data
$studentAnalysis = [];
foreach ($studentPerformance as $perf) {
    $attendance = array_filter($attendanceAnalysis, function($att) use ($perf) {
        return $att['student_name'] == $perf['student_name'] && $att['class_name'] == $perf['class_name'];
    });
    $attendance = reset($attendance) ?: ['total_days' => 0, 'present_days' => 0, 'permission_days' => 0, 'sick_days' => 0, 'absent_days' => 0];
    
    $studentAnalysis[] = array_merge($perf, $attendance);
}

// Filter options
$selectedGrade = $_GET['grade'] ?? '';
$selectedClass = $_GET['class'] ?? '';
$performanceFilter = $_GET['performance'] ?? '';

// Load classes based on grade level
if (in_array($selectedGrade, ['VII', 'VIII', 'IX'], true)) {
    $classesStmt = $pdo->prepare('SELECT DISTINCT name FROM kelas WHERE name LIKE ? ORDER BY name');
    $classesStmt->execute([$selectedGrade . '%']);
    $classes = $classesStmt->fetchAll();
} else {
    $classes = $pdo->query('SELECT DISTINCT name FROM kelas ORDER BY name')->fetchAll();
}

// Ensure selected class is valid in filtered classes, otherwise reset
$validClass = false;
foreach ($classes as $class) {
    if ($class['name'] === $selectedClass) {
        $validClass = true;
        break;
    }
}
if (!$validClass) {
    $selectedClass = '';
}

// Apply grade level filter
if ($selectedGrade) {
    $studentAnalysis = array_filter($studentAnalysis, function($student) use ($selectedGrade) {
        return stripos($student['class_name'] ?? '', $selectedGrade) === 0;
    });
}

// Apply class filter
if ($selectedClass) {
    $studentAnalysis = array_filter($studentAnalysis, function($student) use ($selectedClass) {
        return ($student['class_name'] ?? '') === $selectedClass;
    });
}

if ($performanceFilter === 'excellent') {
    $studentAnalysis = array_filter($studentAnalysis, function($student) {
        return $student['avg_score'] >= 85;
    });
} elseif ($performanceFilter === 'good') {
    $studentAnalysis = array_filter($studentAnalysis, function($student) {
        return $student['avg_score'] >= 70 && $student['avg_score'] < 85;
    });
} elseif ($performanceFilter === 'needs_improvement') {
    $studentAnalysis = array_filter($studentAnalysis, function($student) {
        return $student['avg_score'] < 70;
    });
}

$studentAnalysis = array_values($studentAnalysis);
$totalStudents = count($studentAnalysis);
$perPage = 15;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$totalPages = max(1, (int) ceil($totalStudents / $perPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $perPage;
$pagedStudents = array_slice($studentAnalysis, $offset, $perPage);

$buildPageUrl = static function (int $page) use ($selectedGrade, $selectedClass, $performanceFilter): string {
    $params = [];
    if ($selectedGrade !== '') {
        $params['grade'] = $selectedGrade;
    }
    if ($selectedClass !== '') {
        $params['class'] = $selectedClass;
    }
    if ($performanceFilter !== '') {
        $params['performance'] = $performanceFilter;
    }
    if ($page > 1) {
        $params['page'] = $page;
    }
    $query = http_build_query($params);

    return route('pages/kepsek/student_analysis.php') . ($query !== '' ? '?' . $query : '');
};

ob_start();
?>
<h1 class="text-xl font-semibold mb-4"><?php echo t('student_analysis'); ?> - <?php echo htmlspecialchars($activeYear['name'] ?? 'N/A'); ?> - <?php echo htmlspecialchars($activeSem['name'] ?? 'N/A'); ?></h1>

<!-- Filters -->
<div class="bg-white border rounded-md p-4 mb-6">
    <form method="get" class="grid sm:grid-cols-4 gap-3">
        <div>
            <label class="text-sm">Tingkat Kelas</label>
            <select name="grade" class="border rounded-md px-3 py-1.5 w-full" onchange="this.form.submit()">
                <option value="">Semua Tingkat</option>
                <option value="VII" <?php echo $selectedGrade === 'VII' ? 'selected' : ''; ?>>Kelas VII</option>
                <option value="VIII" <?php echo $selectedGrade === 'VIII' ? 'selected' : ''; ?>>Kelas VIII</option>
                <option value="IX" <?php echo $selectedGrade === 'IX' ? 'selected' : ''; ?>>Kelas IX</option>
            </select>
        </div>
        <div>
            <label class="text-sm">Filter Kelas</label>
            <select name="class" class="border rounded-md px-3 py-1.5 w-full">
                <option value="">Semua Kelas</option>
                <?php foreach ($classes as $class): ?>
                <option value="<?php echo htmlspecialchars($class['name']); ?>" <?php echo $selectedClass === $class['name'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($class['name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="text-sm">Level Performa</label>
            <select name="performance" class="border rounded-md px-3 py-1.5 w-full">
                <option value="">Semua Level</option>
                <option value="excellent" <?php echo $performanceFilter === 'excellent' ? 'selected' : ''; ?>>Excellent (≥85)</option>
                <option value="good" <?php echo $performanceFilter === 'good' ? 'selected' : ''; ?>>Good (70-84)</option>
                <option value="needs_improvement" <?php echo $performanceFilter === 'needs_improvement' ? 'selected' : ''; ?>>Needs Improvement (<70)</option>
            </select>
        </div>
        <div class="flex items-end">
            <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white rounded w-full">Filter</button>
        </div>
    </form>
</div>

<!-- Student Analysis Table -->
<div class="bg-white border rounded-md">
    <div class="px-4 py-3 border-b font-semibold flex flex-wrap items-center justify-between gap-2">
        <span>Analisis Siswa (<?php echo $totalStudents; ?> siswa)</span>
        <?php if ($totalStudents > 0): ?>
        <span class="text-sm font-normal text-slate-500">
            Menampilkan <?php echo $offset + 1; ?>–<?php echo min($offset + $perPage, $totalStudents); ?> dari <?php echo $totalStudents; ?>
        </span>
        <?php endif; ?>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left border-b">
                    <th class="px-3 py-2">Siswa</th>
                    <th class="px-3 py-2">Kelas</th>
                    <th class="px-3 py-2">Rata-rata Nilai</th>
                    <th class="px-3 py-2">Persentase Tuntas</th>
                    <th class="px-3 py-2">Kehadiran</th>
                    <th class="px-3 py-2">Status</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($pagedStudents as $student): ?>
                <?php 
                $passRate = $student['subject_count'] > 0 ? ($student['pass_count'] / $student['subject_count']) * 100 : 0;
                $attendanceRate = $student['total_days'] > 0 ? (($student['present_days'] + $student['permission_days']) / $student['total_days']) * 100 : 0;
                
                // Determine overall status
                $status = 'Good';
                $statusColor = 'text-green-600';
                if ($student['avg_score'] < 70 || $attendanceRate < 80) {
                    $status = 'Needs Attention';
                    $statusColor = 'text-red-600';
                } elseif ($student['avg_score'] < 85 || $attendanceRate < 90) {
                    $status = 'Monitor';
                    $statusColor = 'text-yellow-600';
                }
                ?>
                <tr class="border-b">
                    <td class="px-3 py-2 font-medium"><?php echo htmlspecialchars($student['student_name']); ?></td>
                    <td class="px-3 py-2"><?php echo htmlspecialchars($student['class_name']); ?></td>
                    <td class="px-3 py-2">
                        <?php if ($student['avg_score']): ?>
                            <span class="<?php echo $student['avg_score'] >= 85 ? 'text-green-600' : ($student['avg_score'] >= 70 ? 'text-yellow-600' : 'text-red-600'); ?> font-medium">
                                <?php echo number_format((float)$student['avg_score'], 2); ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2">
                        <?php if ($student['subject_count'] > 0): ?>
                            <span class="<?php echo $passRate >= 80 ? 'text-green-600' : ($passRate >= 60 ? 'text-yellow-600' : 'text-red-600'); ?>">
                                <?php echo number_format($passRate, 1); ?>%
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2">
                        <?php if ($student['total_days'] > 0): ?>
                            <div class="text-xs">
                                <div>Present: <?php echo (int)$student['present_days']; ?></div>
                                <div>Absent: <?php echo (int)$student['absent_days']; ?></div>
                                <div class="<?php echo $attendanceRate >= 90 ? 'text-green-600' : ($attendanceRate >= 80 ? 'text-yellow-600' : 'text-red-600'); ?>">
                                    Rate: <?php echo number_format($attendanceRate, 1); ?>%
                                </div>
                            </div>
                        <?php else: ?>
                            <span class="text-gray-400">Tidak ada data</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2">
                        <span class="<?php echo $statusColor; ?> font-medium"><?php echo $status; ?></span>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="px-4 py-3 border-t flex flex-wrap items-center justify-between gap-3">
        <div class="text-sm text-slate-600">
            Halaman <?php echo $currentPage; ?> dari <?php echo $totalPages; ?>
        </div>
        <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
            <?php if ($currentPage > 1): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($currentPage - 1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 text-sm hover:bg-slate-50">← Sebelumnya</a>
            <?php else: ?>
            <span class="px-3 py-1.5 rounded border border-slate-200 text-sm text-slate-400 cursor-not-allowed">← Sebelumnya</span>
            <?php endif; ?>

            <?php
            $windowStart = max(1, $currentPage - 2);
            $windowEnd = min($totalPages, $currentPage + 2);
            if ($windowStart > 1): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl(1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 text-sm hover:bg-slate-50">1</a>
            <?php if ($windowStart > 2): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
            <?php endif; ?>

            <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
            <?php if ($p === $currentPage): ?>
            <span class="px-3 py-1.5 rounded bg-blue-600 text-white text-sm font-medium"><?php echo $p; ?></span>
            <?php else: ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($p)); ?>" class="px-3 py-1.5 rounded border border-slate-300 text-sm hover:bg-slate-50"><?php echo $p; ?></a>
            <?php endif; ?>
            <?php endfor; ?>

            <?php if ($windowEnd < $totalPages): ?>
            <?php if ($windowEnd < $totalPages - 1): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($totalPages)); ?>" class="px-3 py-1.5 rounded border border-slate-300 text-sm hover:bg-slate-50"><?php echo $totalPages; ?></a>
            <?php endif; ?>

            <?php if ($currentPage < $totalPages): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($currentPage + 1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 text-sm hover:bg-slate-50">Berikutnya →</a>
            <?php else: ?>
            <span class="px-3 py-1.5 rounded border border-slate-200 text-sm text-slate-400 cursor-not-allowed">Berikutnya →</span>
            <?php endif; ?>
        </nav>
    </div>
    <?php endif; ?>
</div>

<?php if ($totalStudents === 0): ?>
<div class="bg-white border rounded-md p-8 text-center">
    <div class="text-gray-500">No students found matching the selected criteria.</div>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
