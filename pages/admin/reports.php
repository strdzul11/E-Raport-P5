<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin']);
require_once __DIR__ . '/../../config/academic.php';

$title = t('reports');

$activeYear = getActiveAcademicYear($pdo);
$activeSem = getActiveSemester($pdo);

$selectedGrade = $_GET['grade'] ?? '';
$gradeLike = in_array($selectedGrade, ['VII', 'VIII', 'IX'], true) ? ($selectedGrade . ' %') : null;

// Get report data
if ($gradeLike) {
    $classStatsStmt = $pdo->prepare('
        SELECT c.name AS class_name, 
               COUNT(s.id) AS student_count,
               AVG(g.final_score) AS avg_score
        FROM kelas c
        LEFT JOIN siswa s ON s.class_id = c.id
        LEFT JOIN nilai g ON g.student_id = s.id AND g.academic_year_id = ? AND g.semester_id = ?
        WHERE c.name LIKE ?
        GROUP BY c.id, c.name
        ORDER BY c.name
    ');
    $classStatsStmt->execute([(int)$activeYear['id'], (int)$activeSem['id'], $gradeLike]);
} else {
    $classStatsStmt = $pdo->prepare('
        SELECT c.name AS class_name, 
               COUNT(s.id) AS student_count,
               AVG(g.final_score) AS avg_score
        FROM kelas c
        LEFT JOIN siswa s ON s.class_id = c.id
        LEFT JOIN nilai g ON g.student_id = s.id AND g.academic_year_id = ? AND g.semester_id = ?
        GROUP BY c.id, c.name
        ORDER BY c.name
    ');
    $classStatsStmt->execute([(int)$activeYear['id'], (int)$activeSem['id']]);
}
$classStats = $classStatsStmt->fetchAll();

if ($gradeLike) {
    $attendanceStatsStmt = $pdo->prepare('
        SELECT c.name AS class_name,
               COUNT(DISTINCT a.student_id) AS total_students,
               SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) AS present_count,
               SUM(CASE WHEN a.status = "izin" THEN 1 ELSE 0 END) AS permission_count,
               SUM(CASE WHEN a.status = "sakit" THEN 1 ELSE 0 END) AS sick_count,
               SUM(CASE WHEN a.status = "alfa" THEN 1 ELSE 0 END) AS absent_count
        FROM kelas c
        LEFT JOIN siswa s ON s.class_id = c.id
        LEFT JOIN kehadiran a ON a.student_id = s.id AND a.academic_year_id = ? AND a.semester_id = ?
        WHERE c.name LIKE ?
        GROUP BY c.id, c.name
        ORDER BY c.name
    ');
    $attendanceStatsStmt->execute([(int)$activeYear['id'], (int)$activeSem['id'], $gradeLike]);
} else {
    $attendanceStatsStmt = $pdo->prepare('
        SELECT c.name AS class_name,
               COUNT(DISTINCT a.student_id) AS total_students,
               SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) AS present_count,
               SUM(CASE WHEN a.status = "izin" THEN 1 ELSE 0 END) AS permission_count,
               SUM(CASE WHEN a.status = "sakit" THEN 1 ELSE 0 END) AS sick_count,
               SUM(CASE WHEN a.status = "alfa" THEN 1 ELSE 0 END) AS absent_count
        FROM kelas c
        LEFT JOIN siswa s ON s.class_id = c.id
        LEFT JOIN kehadiran a ON a.student_id = s.id AND a.academic_year_id = ? AND a.semester_id = ?
        GROUP BY c.id, c.name
        ORDER BY c.name
    ');
    $attendanceStatsStmt->execute([(int)$activeYear['id'], (int)$activeSem['id']]);
}
$attendanceStats = $attendanceStatsStmt->fetchAll();

if ($gradeLike) {
    $topStudentsStmt = $pdo->prepare('
        SELECT s.name AS student_name, c.name AS class_name, AVG(g.final_score) AS avg_score
        FROM siswa s
        LEFT JOIN kelas c ON c.id = s.class_id
        LEFT JOIN nilai g ON g.student_id = s.id AND g.academic_year_id = ? AND g.semester_id = ?
        WHERE c.name LIKE ?
        GROUP BY s.id, s.name, c.name
        HAVING avg_score IS NOT NULL
        ORDER BY avg_score DESC
        LIMIT 10
    ');
    $topStudentsStmt->execute([(int)$activeYear['id'], (int)$activeSem['id'], $gradeLike]);
} else {
    $topStudentsStmt = $pdo->prepare('
        SELECT s.name AS student_name, c.name AS class_name, AVG(g.final_score) AS avg_score
        FROM siswa s
        LEFT JOIN kelas c ON c.id = s.class_id
        LEFT JOIN nilai g ON g.student_id = s.id AND g.academic_year_id = ? AND g.semester_id = ?
        GROUP BY s.id, s.name, c.name
        HAVING avg_score IS NOT NULL
        ORDER BY avg_score DESC
        LIMIT 10
    ');
    $topStudentsStmt->execute([(int)$activeYear['id'], (int)$activeSem['id']]);
}
$topStudents = $topStudentsStmt->fetchAll();

if ($gradeLike) {
    $subjectStatsStmt = $pdo->prepare('
        SELECT sub.name AS subject_name,
               COUNT(DISTINCT g.student_id) AS student_count,
               AVG(g.final_score) AS avg_score,
               SUM(CASE WHEN g.final_score >= sub.kkm THEN 1 ELSE 0 END) AS pass_count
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
        GROUP BY sub.id, sub.name
        ORDER BY sub.name
    ');
    $subjectStatsStmt->execute([(int)$activeYear['id'], (int)$activeSem['id'], $gradeLike]);
} else {
    $subjectStatsStmt = $pdo->prepare('
        SELECT sub.name AS subject_name,
               COUNT(DISTINCT g.student_id) AS student_count,
               AVG(g.final_score) AS avg_score,
               SUM(CASE WHEN g.final_score >= sub.kkm THEN 1 ELSE 0 END) AS pass_count
        FROM mata_pelajaran sub
        LEFT JOIN nilai g ON g.subject_id = sub.id AND g.academic_year_id = ? AND g.semester_id = ?
        GROUP BY sub.id, sub.name
        ORDER BY sub.name
    ');
    $subjectStatsStmt->execute([(int)$activeYear['id'], (int)$activeSem['id']]);
}
$subjectStats = $subjectStatsStmt->fetchAll();

ob_start();
?>
<div class="flex flex-wrap items-center justify-between gap-4 mb-4">
    <h1 class="text-xl font-semibold"><?php echo t('reports'); ?> - <?php echo htmlspecialchars($activeYear['name'] ?? 'N/A'); ?> - <?php echo t($activeSem['name'] ?? 'N/A'); ?></h1>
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

<div class="grid lg:grid-cols-2 gap-6">
    <!-- Class Statistics -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold"><?php echo t('class_statistics'); ?></div>
        <div class="p-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left border-b">
                        <th class="px-3 py-2"><?php echo t('class'); ?></th>
                        <th class="px-3 py-2"><?php echo t('students'); ?></th>
                        <th class="px-3 py-2"><?php echo t('avg_score'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($classStats as $stat): ?>
                    <tr class="border-b">
                        <td class="px-3 py-2"><?php echo htmlspecialchars($stat['class_name']); ?></td>
                        <td class="px-3 py-2"><?php echo (int)$stat['student_count']; ?></td>
                        <td class="px-3 py-2"><?php echo $stat['avg_score'] ? number_format((float)$stat['avg_score'], 2) : '-'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Attendance Statistics -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold"><?php echo t('attendance_statistics'); ?></div>
        <div class="p-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left border-b">
                        <th class="px-3 py-2"><?php echo t('class'); ?></th>
                        <th class="px-3 py-2"><?php echo t('present'); ?></th>
                        <th class="px-3 py-2"><?php echo t('permission'); ?></th>
                        <th class="px-3 py-2"><?php echo t('sick'); ?></th>
                        <th class="px-3 py-2"><?php echo t('absent'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($attendanceStats as $stat): ?>
                    <tr class="border-b">
                        <td class="px-3 py-2"><?php echo htmlspecialchars($stat['class_name']); ?></td>
                        <td class="px-3 py-2 text-green-600"><?php echo (int)$stat['present_count']; ?></td>
                        <td class="px-3 py-2 text-yellow-600"><?php echo (int)$stat['permission_count']; ?></td>
                        <td class="px-3 py-2 text-orange-600"><?php echo (int)$stat['sick_count']; ?></td>
                        <td class="px-3 py-2 text-red-600"><?php echo (int)$stat['absent_count']; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="mt-6 grid lg:grid-cols-2 gap-6">
    <!-- Top Students -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold"><?php echo t('top_students'); ?></div>
        <div class="p-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left border-b">
                        <th class="px-3 py-2"><?php echo t('student'); ?></th>
                        <th class="px-3 py-2"><?php echo t('class'); ?></th>
                        <th class="px-3 py-2"><?php echo t('avg_score'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($topStudents as $student): ?>
                    <tr class="border-b">
                        <td class="px-3 py-2"><?php echo htmlspecialchars($student['student_name']); ?></td>
                        <td class="px-3 py-2"><?php echo htmlspecialchars($student['class_name']); ?></td>
                        <td class="px-3 py-2 font-medium"><?php echo number_format((float)$student['avg_score'], 2); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Subject Statistics -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold"><?php echo t('subject_statistics'); ?></div>
        <div class="p-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left border-b">
                        <th class="px-3 py-2"><?php echo t('subject'); ?></th>
                        <th class="px-3 py-2"><?php echo t('students'); ?></th>
                        <th class="px-3 py-2"><?php echo t('avg_score'); ?></th>
                        <th class="px-3 py-2"><?php echo t('pass_rate'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($subjectStats as $stat): ?>
                    <tr class="border-b">
                        <td class="px-3 py-2"><?php echo htmlspecialchars($stat['subject_name']); ?></td>
                        <td class="px-3 py-2"><?php echo (int)$stat['student_count']; ?></td>
                        <td class="px-3 py-2"><?php echo $stat['avg_score'] ? number_format((float)$stat['avg_score'], 2) : '-'; ?></td>
                        <td class="px-3 py-2">
                            <?php 
                            $passRate = $stat['student_count'] > 0 ? ($stat['pass_count'] / $stat['student_count']) * 100 : 0;
                            echo number_format($passRate, 1) . '%';
                            ?>
                        </td>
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
