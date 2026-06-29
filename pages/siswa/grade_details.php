<?php
require __DIR__ . '/../../config/config.php';
requireRole(['siswa']);
require_once __DIR__ . '/../../config/academic.php';

$title = t('grade_details');

$activeYear = getActiveAcademicYear($pdo);
$activeSem = getActiveSemester($pdo);

// Get student information
$student = $pdo->prepare('SELECT s.id, s.name, c.name AS class_name FROM siswa s LEFT JOIN kelas c ON c.id = s.class_id WHERE s.user_id = ?');
$student->execute([$_SESSION['user']['id']]);
$student = $student->fetch();

if (!$student) {
    header('Location: ' . route('pages/logout.php'));
    exit;
}

// Get detailed grades
$grades = $pdo->prepare('
    SELECT 
        sub.name AS subject_name,
        sub.kkm,
        gc.uh,
        gc.pts,
        gc.pas,
        g.final_score,
        u.name AS teacher_name,
        sub.weight_uh,
        sub.weight_pts,
        sub.weight_pas
    FROM mata_pelajaran sub
    LEFT JOIN komponen_nilai gc ON gc.subject_id = sub.id AND gc.student_id = ? AND gc.academic_year_id = ? AND gc.semester_id = ?
    LEFT JOIN nilai g ON g.subject_id = sub.id AND g.student_id = ? AND g.academic_year_id = ? AND g.semester_id = ?
    LEFT JOIN pengguna u ON u.id = g.teacher_id
    ORDER BY sub.name
');
$grades->execute([(int)$student['id'], (int)$activeYear['id'], (int)$activeSem['id'], (int)$student['id'], (int)$activeYear['id'], (int)$activeSem['id']]);
$grades = $grades->fetchAll();

// Calculate overall statistics
$totalSubjects = count($grades);
$subjectsWithGrades = count(array_filter($grades, function($g) { return $g['final_score'] !== null; }));
$passingSubjects = count(array_filter($grades, function($g) { return $g['final_score'] !== null && $g['final_score'] >= $g['kkm']; }));
$averageScore = 0;
if ($subjectsWithGrades > 0) {
    $totalScore = array_sum(array_column(array_filter($grades, function($g) { return $g['final_score'] !== null; }), 'final_score'));
    $averageScore = $totalScore / $subjectsWithGrades;
}

ob_start();
?>
<h1 class="text-xl font-semibold mb-4"><?php echo t('grade_details'); ?> - <?php echo htmlspecialchars($activeYear['name'] ?? 'N/A'); ?> - <?php echo htmlspecialchars($activeSem['name'] ?? 'N/A'); ?></h1>

<!-- Student Info -->
<div class="bg-white border rounded-md p-4 mb-6">
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div>
            <div class="text-sm text-gray-600">Nama</div>
            <div class="font-semibold"><?php echo htmlspecialchars($student['name']); ?></div>
        </div>
        <div>
            <div class="text-sm text-gray-600">Kelas</div>
            <div class="font-semibold"><?php echo htmlspecialchars($student['class_name'] ?? '-'); ?></div>
        </div>
        <div>
            <div class="text-sm text-gray-600"><?php echo t('academic_year'); ?></div>
            <div class="font-semibold"><?php echo htmlspecialchars($activeYear['name'] ?? '-'); ?></div>
        </div>
        <div>
            <div class="text-sm text-gray-600"><?php echo t('semester_label'); ?></div>
            <div class="font-semibold"><?php echo htmlspecialchars($activeSem['name'] ?? '-'); ?></div>
        </div>
    </div>
</div>

<!-- Overall Statistics -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-blue-600"><?php echo $totalSubjects; ?></div>
        <div class="text-sm text-gray-600">Total Mata Pelajaran</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-green-600"><?php echo $subjectsWithGrades; ?></div>
        <div class="text-sm text-gray-600">Sudah Dinilai</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-purple-600"><?php echo $passingSubjects; ?></div>
        <div class="text-sm text-gray-600">Tuntas</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-orange-600"><?php echo number_format($averageScore, 2); ?></div>
        <div class="text-sm text-gray-600"><?php echo t('average_score_label'); ?></div>
    </div>
</div>

<!-- Detailed Grades -->
<div class="bg-white border rounded-md">
    <div class="px-4 py-3 border-b font-semibold">Detail Nilai Mata Pelajaran</div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left border-b">
                    <th class="px-3 py-2">Mata Pelajaran</th>
                    <th class="px-3 py-2">UH</th>
                    <th class="px-3 py-2">PTS</th>
                    <th class="px-3 py-2">PAS</th>
                    <th class="px-3 py-2">Nilai Akhir</th>
                    <th class="px-3 py-2">KKM</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Guru</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($grades as $grade): ?>
                <?php 
                $status = 'Belum Lengkap';
                $statusColor = 'text-gray-600';
                $statusBg = 'bg-gray-100';
                
                if ($grade['final_score'] !== null) {
                    if ($grade['final_score'] >= $grade['kkm']) {
                        $status = 'Tuntas';
                        $statusColor = 'text-green-600';
                        $statusBg = 'bg-green-100';
                    } else {
                        $status = 'Belum Tuntas';
                        $statusColor = 'text-red-600';
                        $statusBg = 'bg-red-100';
                    }
                }
                ?>
                <tr class="border-b">
                    <td class="px-3 py-2 font-medium"><?php echo htmlspecialchars($grade['subject_name']); ?></td>
                    <td class="px-3 py-2">
                        <?php if ($grade['uh'] !== null): ?>
                            <span class="<?php echo $grade['uh'] >= $grade['kkm'] ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo (int)$grade['uh']; ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2">
                        <?php if ($grade['pts'] !== null): ?>
                            <span class="<?php echo $grade['pts'] >= $grade['kkm'] ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo (int)$grade['pts']; ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2">
                        <?php if ($grade['pas'] !== null): ?>
                            <span class="<?php echo $grade['pas'] >= $grade['kkm'] ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo (int)$grade['pas']; ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2">
                        <?php if ($grade['final_score'] !== null): ?>
                            <span class="<?php echo $grade['final_score'] >= $grade['kkm'] ? 'text-green-600' : 'text-red-600'; ?> font-bold">
                                <?php echo (int)$grade['final_score']; ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2">
                        <span class="text-gray-600"><?php echo (int)$grade['kkm']; ?></span>
                    </td>
                    <td class="px-3 py-2">
                        <span class="inline-block px-2 py-1 rounded text-xs <?php echo $statusBg; ?> <?php echo $statusColor; ?>">
                            <?php echo $status; ?>
                        </span>
                    </td>
                    <td class="px-3 py-2">
                        <span class="text-gray-600"><?php echo htmlspecialchars($grade['teacher_name'] ?? '-'); ?></span>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Grade Calculation Info -->
<div class="mt-6 bg-blue-50 border border-blue-200 rounded-md p-4">
    <h3 class="font-semibold text-blue-800 mb-2">Perhitungan Nilai</h3>
    <div class="text-sm text-blue-700">
        <p><strong>Nilai Akhir = (UH × <?php echo $grades[0]['weight_uh'] ?? 30; ?>%) + (PTS × <?php echo $grades[0]['weight_pts'] ?? 30; ?>%) + (PAS × <?php echo $grades[0]['weight_pas'] ?? 40; ?>%)</strong></p>
        <p class="mt-2">Keterangan:</p>
        <ul class="list-disc list-inside mt-1">
            <li>UH = Ulangan Harian</li>
            <li><?php echo t('pts_full'); ?></li>
            <li><?php echo t('pas_full'); ?></li>
            <li>KKM = Kriteria Ketuntasan Minimal</li>
        </ul>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
