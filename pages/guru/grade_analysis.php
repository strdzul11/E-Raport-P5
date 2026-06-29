<?php
require __DIR__ . '/../../config/config.php';
requireRole(['guru']);
require_once __DIR__ . '/../../config/academic.php';

$title = t('grade_analysis');

$activeYear = getActiveAcademicYear($pdo);
$activeSem = getActiveSemester($pdo);

// Get teacher's assignments
$assignments = $pdo->prepare('
    SELECT ta.class_id, ta.subject_id, c.name AS class_name, s.name AS subject_name
    FROM teacher_assignments ta
    JOIN classes c ON c.id = ta.class_id
    JOIN subjects s ON s.id = ta.subject_id
    WHERE ta.teacher_id = ?
    ORDER BY c.name, s.name
');
$assignments->execute([$_SESSION['user']['id']]);
$assignments = $assignments->fetchAll();

$selectedClass = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$selectedSubject = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;

// Get grade analysis data
$gradeAnalysis = [];
$gradeDistribution = [];
$componentAnalysis = [];

if ($selectedClass && $selectedSubject) {
    // Overall grade analysis
    $gradeAnalysis = $pdo->prepare('
        SELECT 
            COUNT(DISTINCT g.student_id) AS total_students,
            AVG(g.final_score) AS avg_score,
            MIN(g.final_score) AS min_score,
            MAX(g.final_score) AS max_score,
            SUM(CASE WHEN g.final_score >= sub.kkm THEN 1 ELSE 0 END) AS pass_count,
            sub.kkm
        FROM grades g
        JOIN subjects sub ON sub.id = g.subject_id
        JOIN students s ON s.id = g.student_id
        WHERE g.subject_id = ? AND g.academic_year_id = ? AND g.semester_id = ? AND s.class_id = ?
    ');
    $gradeAnalysis->execute([$selectedSubject, (int)$activeYear['id'], (int)$activeSem['id'], $selectedClass]);
    $gradeAnalysis = $gradeAnalysis->fetch();
    
    // Grade distribution
    $gradeDistribution = $pdo->prepare('
        SELECT 
            CASE 
                WHEN g.final_score >= 90 THEN "A (90-100)"
                WHEN g.final_score >= 80 THEN "B (80-89)"
                WHEN g.final_score >= 70 THEN "C (70-79)"
                WHEN g.final_score >= 60 THEN "D (60-69)"
                ELSE "E (<60)"
            END AS grade_range,
            COUNT(*) AS count
        FROM grades g
        JOIN students s ON s.id = g.student_id
        WHERE g.subject_id = ? AND g.academic_year_id = ? AND g.semester_id = ? AND s.class_id = ?
        GROUP BY grade_range
        ORDER BY MIN(g.final_score) DESC
    ');
    $gradeDistribution->execute([$selectedSubject, (int)$activeYear['id'], (int)$activeSem['id'], $selectedClass]);
    $gradeDistribution = $gradeDistribution->fetchAll();
    
    // Component analysis
    $componentAnalysis = $pdo->prepare('
        SELECT 
            AVG(gc.uh) AS avg_uh,
            AVG(gc.pts) AS avg_pts,
            AVG(gc.pas) AS avg_pas,
            sub.weight_uh,
            sub.weight_pts,
            sub.weight_pas
        FROM grade_components gc
        JOIN subjects sub ON sub.id = gc.subject_id
        JOIN students s ON s.id = gc.student_id
        WHERE gc.subject_id = ? AND gc.academic_year_id = ? AND gc.semester_id = ? AND s.class_id = ?
    ');
    $componentAnalysis->execute([$selectedSubject, (int)$activeYear['id'], (int)$activeSem['id'], $selectedClass]);
    $componentAnalysis = $componentAnalysis->fetch();
}

ob_start();
?>
<h1 class="text-xl font-semibold mb-4"><?php echo t('grade_analysis'); ?> - <?php echo htmlspecialchars($activeYear['name'] ?? 'N/A'); ?> - <?php echo htmlspecialchars($activeSem['name'] ?? 'N/A'); ?></h1>

<!-- Selection Form -->
<div class="bg-white border rounded-md p-4 mb-6">
    <form method="get" class="grid sm:grid-cols-3 gap-3">
        <div>
            <label class="text-sm">Kelas</label>
            <select name="class_id" class="border rounded-md px-3 py-1.5 w-full" onchange="this.form.submit()">
                <option value="">Pilih Kelas</option>
                <?php 
                $kelas = array_unique(array_column($assignments, 'class_id'));
                foreach ($classes as $classId): 
                    $class = array_filter($assignments, function($a) use ($classId) { return $a['class_id'] == $classId; });
                    $class = reset($class);
                ?>
                <option value="<?php echo (int)$classId; ?>" <?php echo $selectedClass === (int)$classId ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($class['class_name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="text-sm">Mata Pelajaran</label>
            <select name="subject_id" class="border rounded-md px-3 py-1.5 w-full" onchange="this.form.submit()">
                <option value="">Pilih Mata Pelajaran</option>
                <?php 
                $mata_pelajaran = array_filter($assignments, function($a) use ($selectedClass) { return $a['class_id'] == $selectedClass; });
                foreach ($subjects as $subject): 
                ?>
                <option value="<?php echo (int)$subject['subject_id']; ?>" <?php echo $selectedSubject === (int)$subject['subject_id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($subject['subject_name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex items-end">
            <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white rounded w-full">Analisis</button>
        </div>
    </form>
</div>

<?php if ($selectedClass && $selectedSubject && $gradeAnalysis): ?>
<!-- Analysis Summary -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-blue-600"><?php echo (int)$gradeAnalysis['total_students']; ?></div>
        <div class="text-sm text-gray-600"><?php echo t('total_students_label'); ?></div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-green-600"><?php echo number_format((float)$gradeAnalysis['avg_score'], 2); ?></div>
        <div class="text-sm text-gray-600"><?php echo t('average_score_label'); ?></div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-purple-600"><?php echo (int)$gradeAnalysis['pass_count']; ?></div>
        <div class="text-sm text-gray-600">Siswa Tuntas</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-orange-600"><?php echo number_format(($gradeAnalysis['pass_count'] / max(1, $gradeAnalysis['total_students'])) * 100, 1); ?>%</div>
        <div class="text-sm text-gray-600">Persentase Tuntas</div>
    </div>
</div>

<div class="grid lg:grid-cols-2 gap-6">
    <!-- Grade Distribution -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Distribusi Nilai</div>
        <div class="p-4">
            <?php if (!empty($gradeDistribution)): ?>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left border-b">
                            <th class="px-3 py-2">Rentang Nilai</th>
                            <th class="px-3 py-2">Jumlah</th>
                            <th class="px-3 py-2">Persentase</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($gradeDistribution as $dist): ?>
                        <?php $percentage = ($dist['count'] / $gradeAnalysis['total_students']) * 100; ?>
                        <tr class="border-b">
                            <td class="px-3 py-2"><?php echo htmlspecialchars($dist['grade_range']); ?></td>
                            <td class="px-3 py-2"><?php echo (int)$dist['count']; ?></td>
                            <td class="px-3 py-2">
                                <div class="flex items-center">
                                    <div class="w-16 bg-gray-200 rounded-full h-2 mr-2">
                                        <div class="bg-blue-600 h-2 rounded-full" style="width: <?php echo $percentage; ?>%"></div>
                                    </div>
                                    <span><?php echo number_format($percentage, 1); ?>%</span>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="text-gray-500 text-center py-4">Belum ada data nilai</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Component Analysis -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Analisis Komponen</div>
        <div class="p-4">
            <?php if ($componentAnalysis && ($componentAnalysis['avg_uh'] || $componentAnalysis['avg_pts'] || $componentAnalysis['avg_pas'])): ?>
                <div class="space-y-4">
                    <div>
                        <div class="flex justify-between text-sm">
                            <span>UH (Ulangan Harian)</span>
                            <span><?php echo number_format((float)$componentAnalysis['avg_uh'], 2); ?></span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2 mt-1">
                            <div class="bg-blue-600 h-2 rounded-full" style="width: <?php echo $componentAnalysis['avg_uh']; ?>%"></div>
                        </div>
                        <div class="text-xs text-gray-500">Bobot: <?php echo (int)$componentAnalysis['weight_uh']; ?>%</div>
                    </div>
                    
                    <div>
                        <div class="flex justify-between text-sm">
                            <span><?php echo t('pts_full'); ?></span>
                            <span><?php echo number_format((float)$componentAnalysis['avg_pts'], 2); ?></span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2 mt-1">
                            <div class="bg-green-600 h-2 rounded-full" style="width: <?php echo $componentAnalysis['avg_pts']; ?>%"></div>
                        </div>
                        <div class="text-xs text-gray-500">Bobot: <?php echo (int)$componentAnalysis['weight_pts']; ?>%</div>
                    </div>
                    
                    <div>
                        <div class="flex justify-between text-sm">
                            <span><?php echo t('pas_full'); ?></span>
                            <span><?php echo number_format((float)$componentAnalysis['avg_pas'], 2); ?></span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2 mt-1">
                            <div class="bg-purple-600 h-2 rounded-full" style="width: <?php echo $componentAnalysis['avg_pas']; ?>%"></div>
                        </div>
                        <div class="text-xs text-gray-500">Bobot: <?php echo (int)$componentAnalysis['weight_pas']; ?>%</div>
                    </div>
                </div>
            <?php else: ?>
                <div class="text-gray-500 text-center py-4">Belum ada data komponen</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Score Range Analysis -->
<div class="mt-6 bg-white border rounded-md">
    <div class="px-4 py-3 border-b font-semibold">Analisis Rentang Nilai</div>
    <div class="p-4">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 text-center">
            <div>
                <div class="text-lg font-bold text-green-600"><?php echo (int)$gradeAnalysis['max_score']; ?></div>
                <div class="text-sm text-gray-600">Nilai Tertinggi</div>
            </div>
            <div>
                <div class="text-lg font-bold text-red-600"><?php echo (int)$gradeAnalysis['min_score']; ?></div>
                <div class="text-sm text-gray-600">Nilai Terendah</div>
            </div>
            <div>
                <div class="text-lg font-bold text-blue-600"><?php echo (int)$gradeAnalysis['kkm']; ?></div>
                <div class="text-sm text-gray-600">KKM</div>
            </div>
            <div>
                <div class="text-lg font-bold text-purple-600"><?php echo (int)($gradeAnalysis['max_score'] - $gradeAnalysis['min_score']); ?></div>
                <div class="text-sm text-gray-600">Rentang Nilai</div>
            </div>
        </div>
    </div>
</div>

<?php elseif ($selectedClass && $selectedSubject): ?>
<div class="bg-white border rounded-md p-8 text-center">
    <div class="text-gray-500">No grade data available for the selected class and subject.</div>
</div>
<?php else: ?>
<div class="bg-white border rounded-md p-8 text-center">
    <div class="text-gray-500">Silakan pilih kelas dan mata pelajaran untuk menganalisis nilai.</div>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
