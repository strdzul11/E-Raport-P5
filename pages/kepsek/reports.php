<?php
require __DIR__ . '/../../config/config.php';
requireRole(['kepala_sekolah']);
require_once __DIR__ . '/../../config/academic.php';

$title = t('reports');

$activeYear = getActiveAcademicYear($pdo);
$activeSem = getActiveSemester($pdo);

$selectedGrade = $_GET['grade'] ?? '';
$gradeLike = in_array($selectedGrade, ['VII', 'VIII', 'IX'], true) ? ($selectedGrade . ' %') : null;

// Get comprehensive report data
if ($gradeLike) {
    $totalStudents = (int) $pdo->query("SELECT COUNT(*) FROM siswa s JOIN kelas c ON c.id = s.class_id WHERE c.name LIKE '" . $selectedGrade . " %'")->fetchColumn();
    $totalTeachers = (int) $pdo->query("SELECT COUNT(DISTINCT teacher_id) FROM penugasan_guru ta JOIN kelas c ON c.id = ta.class_id WHERE c.name LIKE '" . $selectedGrade . " %'")->fetchColumn();
    $totalClasses = (int) $pdo->query("SELECT COUNT(*) FROM kelas WHERE name LIKE '" . $selectedGrade . " %'")->fetchColumn();
    $totalSubjects = (int) $pdo->query("SELECT COUNT(DISTINCT subject_id) FROM penugasan_guru ta JOIN kelas c ON c.id = ta.class_id WHERE c.name LIKE '" . $selectedGrade . " %'")->fetchColumn();
    
    $overviewStats = [
        'total_students' => $totalStudents,
        'total_teachers' => $totalTeachers,
        'total_classes' => $totalClasses,
        'total_subjects' => $totalSubjects,
    ];
} else {
    $overviewStats = $pdo->query('
        SELECT 
            (SELECT COUNT(*) FROM siswa) AS total_students,
            (SELECT COUNT(*) FROM pengguna WHERE role="guru") AS total_teachers,
            (SELECT COUNT(*) FROM kelas) AS total_classes,
            (SELECT COUNT(*) FROM mata_pelajaran) AS total_subjects
    ')->fetch();
}

if ($gradeLike) {
    $classPerformanceStmt = $pdo->prepare('
        SELECT c.name AS class_name, 
               COUNT(s.id) AS student_count,
               AVG(g.final_score) AS avg_score,
               SUM(CASE WHEN g.final_score >= 70 THEN 1 ELSE 0 END) AS pass_count
        FROM kelas c
        LEFT JOIN siswa s ON s.class_id = c.id
        LEFT JOIN nilai g ON g.student_id = s.id AND g.academic_year_id = ? AND g.semester_id = ?
        WHERE c.name LIKE ?
        GROUP BY c.id, c.name
        ORDER BY avg_score DESC
    ');
    $classPerformanceStmt->execute([(int)$activeYear['id'], (int)$activeSem['id'], $gradeLike]);
} else {
    $classPerformanceStmt = $pdo->prepare('
        SELECT c.name AS class_name, 
               COUNT(s.id) AS student_count,
               AVG(g.final_score) AS avg_score,
               SUM(CASE WHEN g.final_score >= 70 THEN 1 ELSE 0 END) AS pass_count
        FROM kelas c
        LEFT JOIN siswa s ON s.class_id = c.id
        LEFT JOIN nilai g ON g.student_id = s.id AND g.academic_year_id = ? AND g.semester_id = ?
        GROUP BY c.id, c.name
        ORDER BY avg_score DESC
    ');
    $classPerformanceStmt->execute([(int)$activeYear['id'], (int)$activeSem['id']]);
}
$classPerformance = $classPerformanceStmt->fetchAll();

if ($gradeLike) {
    $attendanceOverviewStmt = $pdo->prepare('
        SELECT 
            SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) AS total_present,
            SUM(CASE WHEN a.status = "izin" THEN 1 ELSE 0 END) AS total_permission,
            SUM(CASE WHEN a.status = "sakit" THEN 1 ELSE 0 END) AS total_sick,
            SUM(CASE WHEN a.status = "alfa" THEN 1 ELSE 0 END) AS total_absent,
            COUNT(*) AS total_records
        FROM kehadiran a
        JOIN siswa s ON s.id = a.student_id
        JOIN kelas c ON c.id = s.class_id
        WHERE a.academic_year_id = ? AND a.semester_id = ? AND c.name LIKE ?
    ');
    $attendanceOverviewStmt->execute([(int)$activeYear['id'], (int)$activeSem['id'], $gradeLike]);
} else {
    $attendanceOverviewStmt = $pdo->prepare('
        SELECT 
            SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) AS total_present,
            SUM(CASE WHEN a.status = "izin" THEN 1 ELSE 0 END) AS total_permission,
            SUM(CASE WHEN a.status = "sakit" THEN 1 ELSE 0 END) AS total_sick,
            SUM(CASE WHEN a.status = "alfa" THEN 1 ELSE 0 END) AS total_absent,
            COUNT(*) AS total_records
        FROM kehadiran a
        WHERE a.academic_year_id = ? AND a.semester_id = ?
    ');
    $attendanceOverviewStmt->execute([(int)$activeYear['id'], (int)$activeSem['id']]);
}
$attendanceOverview = $attendanceOverviewStmt->fetch();

if ($gradeLike) {
    $teacherPerformanceStmt = $pdo->prepare('
        SELECT u.name AS teacher_name,
               COUNT(DISTINCT ta.class_id) AS classes_taught,
               COUNT(DISTINCT ta.subject_id) AS subjects_taught,
               AVG(g.final_score) AS avg_student_score
        FROM pengguna u
        LEFT JOIN penugasan_guru ta ON ta.teacher_id = u.id
        LEFT JOIN kelas c ON c.id = ta.class_id
        LEFT JOIN nilai g ON g.teacher_id = u.id AND g.academic_year_id = ? AND g.semester_id = ?
            AND g.student_id IN (
                SELECT s2.id 
                FROM siswa s2 
                JOIN kelas c2 ON c2.id = s2.class_id 
                WHERE c2.name LIKE ?
            )
        WHERE u.role = "guru" AND (c.name LIKE ? OR c.id IS NULL)
        GROUP BY u.id, u.name
        HAVING classes_taught > 0
        ORDER BY avg_student_score DESC
    ');
    $teacherPerformanceStmt->execute([(int)$activeYear['id'], (int)$activeSem['id'], $gradeLike, $gradeLike]);
} else {
    $teacherPerformanceStmt = $pdo->prepare('
        SELECT u.name AS teacher_name,
               COUNT(DISTINCT ta.class_id) AS classes_taught,
               COUNT(DISTINCT ta.subject_id) AS subjects_taught,
               AVG(g.final_score) AS avg_student_score
        FROM pengguna u
        LEFT JOIN penugasan_guru ta ON ta.teacher_id = u.id
        LEFT JOIN nilai g ON g.teacher_id = u.id AND g.academic_year_id = ? AND g.semester_id = ?
        WHERE u.role = "guru"
        GROUP BY u.id, u.name
        ORDER BY avg_student_score DESC
    ');
    $teacherPerformanceStmt->execute([(int)$activeYear['id'], (int)$activeSem['id']]);
}
$teacherPerformance = $teacherPerformanceStmt->fetchAll();

if ($gradeLike) {
    $subjectAnalysisStmt = $pdo->prepare('
        SELECT sub.name AS subject_name,
               COUNT(DISTINCT g.student_id) AS students_taking,
               AVG(g.final_score) AS avg_score,
               SUM(CASE WHEN g.final_score >= sub.kkm THEN 1 ELSE 0 END) AS pass_count,
               sub.kkm
        FROM mata_pelajaran sub
        LEFT JOIN nilai g ON g.subject_id = sub.id 
            AND g.academic_year_id = ? 
            AND g.semester_id = ?
            AND g.student_id IN (
                SELECT s2.id 
                FROM siswa s2 
                JOIN kelas c2 ON c2.id = s2.class_id 
                WHERE c2.name LIKE ?
            )
        GROUP BY sub.id, sub.name, sub.kkm
        ORDER BY avg_score DESC
    ');
    $subjectAnalysisStmt->execute([(int)$activeYear['id'], (int)$activeSem['id'], $gradeLike]);
} else {
    $subjectAnalysisStmt = $pdo->prepare('
        SELECT sub.name AS subject_name,
               COUNT(DISTINCT g.student_id) AS students_taking,
               AVG(g.final_score) AS avg_score,
               SUM(CASE WHEN g.final_score >= sub.kkm THEN 1 ELSE 0 END) AS pass_count,
               sub.kkm
        FROM mata_pelajaran sub
        LEFT JOIN nilai g ON g.subject_id = sub.id AND g.academic_year_id = ? AND g.semester_id = ?
        GROUP BY sub.id, sub.name, sub.kkm
        ORDER BY avg_score DESC
    ');
    $subjectAnalysisStmt->execute([(int)$activeYear['id'], (int)$activeSem['id']]);
}
$subjectAnalysis = $subjectAnalysisStmt->fetchAll();

ob_start();
?>
<div class="flex flex-wrap items-center justify-between gap-4 mb-4">
    <h1 class="text-xl font-semibold"><?php echo t('school_reports'); ?> - <?php echo htmlspecialchars($activeYear['name'] ?? 'N/A'); ?> - <?php echo htmlspecialchars($activeSem['name'] ?? 'N/A'); ?></h1>
    <form method="get" class="flex items-center gap-2">
        <label class="text-sm text-slate-600 dark:text-slate-400">Filter Tingkat:</label>
        <select name="grade" onchange="this.form.submit()" class="border border-slate-300 dark:border-slate-600 rounded-md px-2.5 py-1.5 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-sm focus:ring-1 focus:ring-blue-500 outline-none">
            <option value="">Semua Tingkat</option>
            <option value="VII" <?php echo ($selectedGrade === 'VII') ? 'selected' : ''; ?>>Kelas VII</option>
            <option value="VIII" <?php echo ($selectedGrade === 'VIII') ? 'selected' : ''; ?>>Kelas VIII</option>
            <option value="IX" <?php echo ($selectedGrade === 'IX') ? 'selected' : ''; ?>>Kelas IX</option>
        </select>
    </form>
</div>

<!-- Overview Statistics -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-blue-600"><?php echo (int)$overviewStats['total_students']; ?></div>
        <div class="text-sm text-gray-600"><?php echo t('total_students_label'); ?></div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-green-600"><?php echo (int)$overviewStats['total_teachers']; ?></div>
        <div class="text-sm text-gray-600">Total Guru</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-purple-600"><?php echo (int)$overviewStats['total_classes']; ?></div>
        <div class="text-sm text-gray-600">Total Kelas</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-orange-600"><?php echo (int)$overviewStats['total_subjects']; ?></div>
        <div class="text-sm text-gray-600">Total Mata Pelajaran</div>
    </div>
</div>

<div class="grid lg:grid-cols-2 gap-6">
    <!-- Class Performance -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Performa Kelas</div>
        <div class="p-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left border-b">
                        <th class="px-3 py-2">Kelas</th>
                        <th class="px-3 py-2">Siswa</th>
                        <th class="px-3 py-2">Rata-rata Nilai</th>
                        <th class="px-3 py-2">Persentase Tuntas</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($classPerformance as $class): ?>
                    <tr class="border-b">
                        <td class="px-3 py-2"><?php echo htmlspecialchars($class['class_name']); ?></td>
                        <td class="px-3 py-2"><?php echo (int)$class['student_count']; ?></td>
                        <td class="px-3 py-2"><?php echo $class['avg_score'] ? number_format((float)$class['avg_score'], 2) : '-'; ?></td>
                        <td class="px-3 py-2">
                            <?php 
                            $passRate = $class['student_count'] > 0 ? ($class['pass_count'] / $class['student_count']) * 100 : 0;
                            $colorClass = $passRate >= 80 ? 'text-green-600' : ($passRate >= 60 ? 'text-yellow-600' : 'text-red-600');
                            ?>
                            <span class="<?php echo $colorClass; ?>"><?php echo number_format($passRate, 1); ?>%</span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Attendance Overview -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Ringkasan Kehadiran</div>
        <div class="p-4">
            <?php if ($attendanceOverview['total_records'] > 0): ?>
            <div class="space-y-3">
                <div class="flex justify-between">
                    <span class="text-green-600">Hadir:</span>
                    <span class="font-medium"><?php echo (int)$attendanceOverview['total_present']; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-yellow-600">Izin:</span>
                    <span class="font-medium"><?php echo (int)$attendanceOverview['total_permission']; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-orange-600">Sakit:</span>
                    <span class="font-medium"><?php echo (int)$attendanceOverview['total_sick']; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-red-600">Alfa:</span>
                    <span class="font-medium"><?php echo (int)$attendanceOverview['total_absent']; ?></span>
                </div>
                <hr class="my-2">
                <div class="flex justify-between font-semibold">
                    <span>Total Data:</span>
                    <span><?php echo (int)$attendanceOverview['total_records']; ?></span>
                </div>
                <?php 
                $attendanceRate = $attendanceOverview['total_records'] > 0 ? 
                    (($attendanceOverview['total_present'] + $attendanceOverview['total_permission']) / $attendanceOverview['total_records']) * 100 : 0;
                ?>
                <div class="flex justify-between font-semibold">
                    <span><?php echo t('attendance_rate_label'); ?>:</span>
                    <span class="<?php echo $attendanceRate >= 90 ? 'text-green-600' : ($attendanceRate >= 80 ? 'text-yellow-600' : 'text-red-600'); ?>">
                        <?php echo number_format($attendanceRate, 1); ?>%
                    </span>
                </div>
            </div>
            <?php else: ?>
            <div class="text-gray-500 text-center py-4">Belum ada data kehadiran</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="mt-6 grid lg:grid-cols-2 gap-6">
    <!-- Teacher Performance -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Performa Guru</div>
        <div class="p-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left border-b">
                        <th class="px-3 py-2">Guru</th>
                        <th class="px-3 py-2">Kelas</th>
                        <th class="px-3 py-2">Mapel</th>
                        <th class="px-3 py-2">Rata-rata Nilai</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($teacherPerformance as $teacher): ?>
                    <tr class="border-b">
                        <td class="px-3 py-2"><?php echo htmlspecialchars($teacher['teacher_name']); ?></td>
                        <td class="px-3 py-2"><?php echo (int)$teacher['classes_taught']; ?></td>
                        <td class="px-3 py-2"><?php echo (int)$teacher['subjects_taught']; ?></td>
                        <td class="px-3 py-2"><?php echo $teacher['avg_student_score'] ? number_format((float)$teacher['avg_student_score'], 2) : '-'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Subject Analysis -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Analisis Mata Pelajaran</div>
        <div class="p-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left border-b">
                        <th class="px-3 py-2">Mata Pelajaran</th>
                        <th class="px-3 py-2">Siswa</th>
                        <th class="px-3 py-2">Rata-rata Nilai</th>
                        <th class="px-3 py-2">Persentase Tuntas</th>
                        <th class="px-3 py-2">KKM</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($subjectAnalysis as $subject): ?>
                    <tr class="border-b">
                        <td class="px-3 py-2"><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                        <td class="px-3 py-2"><?php echo (int)$subject['students_taking']; ?></td>
                        <td class="px-3 py-2"><?php echo $subject['avg_score'] ? number_format((float)$subject['avg_score'], 2) : '-'; ?></td>
                        <td class="px-3 py-2">
                            <?php 
                            $passRate = $subject['students_taking'] > 0 ? ($subject['pass_count'] / $subject['students_taking']) * 100 : 0;
                            $colorClass = $passRate >= 80 ? 'text-green-600' : ($passRate >= 60 ? 'text-yellow-600' : 'text-red-600');
                            ?>
                            <span class="<?php echo $colorClass; ?>"><?php echo number_format($passRate, 1); ?>%</span>
                        </td>
                        <td class="px-3 py-2"><?php echo (int)$subject['kkm']; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
