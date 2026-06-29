<?php
require __DIR__ . '/../../config/config.php';
requireRole(['siswa']);
require_once __DIR__ . '/../../config/academic.php';

$title = t('academic_progress');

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

// Get academic progress data
$progressData = $pdo->prepare('
    SELECT 
        sub.name AS subject_name,
        sub.kkm,
        gc.uh,
        gc.pts,
        gc.pas,
        g.final_score,
        sub.weight_uh,
        sub.weight_pts,
        sub.weight_pas
    FROM mata_pelajaran sub
    LEFT JOIN komponen_nilai gc ON gc.subject_id = sub.id AND gc.student_id = ? AND gc.academic_year_id = ? AND gc.semester_id = ?
    LEFT JOIN nilai g ON g.subject_id = sub.id AND g.student_id = ? AND g.academic_year_id = ? AND g.semester_id = ?
    ORDER BY sub.name
');
$progressData->execute([(int)$student['id'], (int)$activeYear['id'], (int)$activeSem['id'], (int)$student['id'], (int)$activeYear['id'], (int)$activeSem['id']]);
$progressData = $progressData->fetchAll();

// Calculate progress statistics
$totalSubjects = count($progressData);
$completedSubjects = count(array_filter($progressData, function($s) { 
    return $s['uh'] !== null && $s['pts'] !== null && $s['pas'] !== null; 
}));
$passingSubjects = count(array_filter($progressData, function($s) { 
    return $s['final_score'] !== null && $s['final_score'] >= $s['kkm']; 
}));

$completionRate = $totalSubjects > 0 ? ($completedSubjects / $totalSubjects) * 100 : 0;
$passRate = $totalSubjects > 0 ? ($passingSubjects / $totalSubjects) * 100 : 0;

// Calculate average scores
$avgUH = 0;
$avgPTS = 0;
$avgPAS = 0;
$avgFinal = 0;

$uhCount = count(array_filter($progressData, function($s) { return $s['uh'] !== null; }));
$ptsCount = count(array_filter($progressData, function($s) { return $s['pts'] !== null; }));
$pasCount = count(array_filter($progressData, function($s) { return $s['pas'] !== null; }));
$finalCount = count(array_filter($progressData, function($s) { return $s['final_score'] !== null; }));

if ($uhCount > 0) {
    $avgUH = array_sum(array_column(array_filter($progressData, function($s) { return $s['uh'] !== null; }), 'uh')) / $uhCount;
}
if ($ptsCount > 0) {
    $avgPTS = array_sum(array_column(array_filter($progressData, function($s) { return $s['pts'] !== null; }), 'pts')) / $ptsCount;
}
if ($pasCount > 0) {
    $avgPAS = array_sum(array_column(array_filter($progressData, function($s) { return $s['pas'] !== null; }), 'pas')) / $pasCount;
}
if ($finalCount > 0) {
    $avgFinal = array_sum(array_column(array_filter($progressData, function($s) { return $s['final_score'] !== null; }), 'final_score')) / $finalCount;
}

ob_start();
?>
<h1 class="text-xl font-semibold mb-4"><?php echo t('academic_progress'); ?> - <?php echo htmlspecialchars($activeYear['name'] ?? 'N/A'); ?> - <?php echo htmlspecialchars($activeSem['name'] ?? 'N/A'); ?></h1>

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

<!-- Progress Overview -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-blue-600"><?php echo $totalSubjects; ?></div>
        <div class="text-sm text-gray-600">Total Mata Pelajaran</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-green-600"><?php echo $completedSubjects; ?></div>
        <div class="text-sm text-gray-600">Selesai</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-purple-600"><?php echo $passingSubjects; ?></div>
        <div class="text-sm text-gray-600">Tuntas</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-orange-600"><?php echo number_format($avgFinal, 2); ?></div>
        <div class="text-sm text-gray-600">Rata-rata Nilai</div>
    </div>
</div>

<!-- Progress Bars -->
<div class="grid lg:grid-cols-2 gap-6 mb-6">
    <!-- Completion Rate -->
    <div class="bg-white border rounded-md p-4">
        <div class="flex justify-between items-center mb-2">
            <span class="font-semibold">Penyelesaian Mata Pelajaran</span>
            <span class="text-lg font-bold <?php echo $completionRate >= 80 ? 'text-green-600' : ($completionRate >= 60 ? 'text-yellow-600' : 'text-red-600'); ?>">
                <?php echo number_format($completionRate, 1); ?>%
            </span>
        </div>
        <div class="w-full bg-gray-200 rounded-full h-3">
            <div class="h-3 rounded-full <?php echo $completionRate >= 80 ? 'bg-green-500' : ($completionRate >= 60 ? 'bg-yellow-500' : 'bg-red-500'); ?>" 
                 style="width: <?php echo $completionRate; ?>%"></div>
        </div>
        <div class="text-xs text-gray-500 mt-1">
            <?php echo $completedSubjects; ?> dari <?php echo $totalSubjects; ?> mata pelajaran selesai
        </div>
    </div>

    <!-- Pass Rate -->
    <div class="bg-white border rounded-md p-4">
        <div class="flex justify-between items-center mb-2">
            <span class="font-semibold">Persentase Tuntas</span>
            <span class="text-lg font-bold <?php echo $passRate >= 80 ? 'text-green-600' : ($passRate >= 60 ? 'text-yellow-600' : 'text-red-600'); ?>">
                <?php echo number_format($passRate, 1); ?>%
            </span>
        </div>
        <div class="w-full bg-gray-200 rounded-full h-3">
            <div class="h-3 rounded-full <?php echo $passRate >= 80 ? 'bg-green-500' : ($passRate >= 60 ? 'bg-yellow-500' : 'bg-red-500'); ?>" 
                 style="width: <?php echo $passRate; ?>%"></div>
        </div>
        <div class="text-xs text-gray-500 mt-1">
            <?php echo $passingSubjects; ?> dari <?php echo $totalSubjects; ?> mata pelajaran tuntas
        </div>
    </div>
</div>

<!-- Average Scores -->
<div class="bg-white border rounded-md p-4 mb-6">
    <h3 class="font-semibold mb-4"><?php echo t('average_scores_by_component'); ?></h3>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="text-center">
            <div class="text-2xl font-bold text-blue-600"><?php echo number_format($avgUH, 2); ?></div>
            <div class="text-sm text-gray-600">Rata-rata UH</div>
            <div class="text-xs text-gray-500">(<?php echo $uhCount; ?> subjects)</div>
        </div>
        <div class="text-center">
            <div class="text-2xl font-bold text-green-600"><?php echo number_format($avgPTS, 2); ?></div>
            <div class="text-sm text-gray-600"><?php echo t('pts_average'); ?></div>
            <div class="text-xs text-gray-500">(<?php echo $ptsCount; ?> subjects)</div>
        </div>
        <div class="text-center">
            <div class="text-2xl font-bold text-purple-600"><?php echo number_format($avgPAS, 2); ?></div>
            <div class="text-sm text-gray-600"><?php echo t('pas_average'); ?></div>
            <div class="text-xs text-gray-500">(<?php echo $pasCount; ?> subjects)</div>
        </div>
        <div class="text-center">
            <div class="text-2xl font-bold text-orange-600"><?php echo number_format($avgFinal, 2); ?></div>
            <div class="text-sm text-gray-600">Rata-rata Nilai Akhir</div>
            <div class="text-xs text-gray-500">(<?php echo $finalCount; ?> subjects)</div>
        </div>
    </div>
</div>

<!-- Subject Progress -->
<div class="bg-white border rounded-md">
    <div class="px-4 py-3 border-b font-semibold">Progres Mata Pelajaran</div>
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
                    <th class="px-3 py-2">Progress</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($progressData as $subject): ?>
                <?php 
                $progress = 0;
                $components = 0;
                
                if ($subject['uh'] !== null) { $components++; }
                if ($subject['pts'] !== null) { $components++; }
                if ($subject['pas'] !== null) { $components++; }
                
                $progress = ($components / 3) * 100;
                
                $status = 'Incomplete';
                $statusColor = 'text-gray-600';
                $statusBg = 'bg-gray-100';
                
                if ($subject['final_score'] !== null) {
                    if ($subject['final_score'] >= $subject['kkm']) {
                        $status = 'Pass';
                        $statusColor = 'text-green-600';
                        $statusBg = 'bg-green-100';
                    } else {
                        $status = 'Fail';
                        $statusColor = 'text-red-600';
                        $statusBg = 'bg-red-100';
                    }
                }
                ?>
                <tr class="border-b">
                    <td class="px-3 py-2 font-medium"><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                    <td class="px-3 py-2">
                        <?php if ($subject['uh'] !== null): ?>
                            <span class="<?php echo $subject['uh'] >= $subject['kkm'] ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo (int)$subject['uh']; ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2">
                        <?php if ($subject['pts'] !== null): ?>
                            <span class="<?php echo $subject['pts'] >= $subject['kkm'] ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo (int)$subject['pts']; ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2">
                        <?php if ($subject['pas'] !== null): ?>
                            <span class="<?php echo $subject['pas'] >= $subject['kkm'] ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo (int)$subject['pas']; ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2">
                        <?php if ($subject['final_score'] !== null): ?>
                            <span class="<?php echo $subject['final_score'] >= $subject['kkm'] ? 'text-green-600' : 'text-red-600'; ?> font-bold">
                                <?php echo (int)$subject['final_score']; ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-3 py-2">
                        <span class="text-gray-600"><?php echo (int)$subject['kkm']; ?></span>
                    </td>
                    <td class="px-3 py-2">
                        <div class="flex items-center">
                            <div class="w-16 bg-gray-200 rounded-full h-2 mr-2">
                                <div class="h-2 rounded-full <?php echo $progress >= 100 ? 'bg-green-500' : ($progress >= 66 ? 'bg-yellow-500' : 'bg-red-500'); ?>" 
                                     style="width: <?php echo $progress; ?>%"></div>
                            </div>
                            <span class="text-xs <?php echo $progress >= 100 ? 'text-green-600' : ($progress >= 66 ? 'text-yellow-600' : 'text-red-600'); ?>">
                                <?php echo number_format($progress, 0); ?>%
                            </span>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Recommendations -->
<div class="mt-6 bg-blue-50 border border-blue-200 rounded-md p-4">
    <h3 class="font-semibold text-blue-800 mb-2">Rekomendasi Akademik</h3>
    <div class="text-sm text-blue-700">
        <?php if ($completionRate < 50): ?>
            <p class="mb-2">⚠️ <strong>Action Required:</strong> You have completed less than 50% of your subjects. Please focus on completing missing assignments.</p>
        <?php elseif ($completionRate < 80): ?>
            <p class="mb-2">📝 <strong>Keep Going:</strong> You're making good progress. Continue working on completing all mata_pelajaran.</p>
        <?php else: ?>
            <p class="mb-2">✅ <strong>Excellent:</strong> You have completed most of your mata_pelajaran. Great job!</p>
        <?php endif; ?>
        
        <?php if ($passRate < 60): ?>
            <p class="mb-2">📚 <strong>Study Focus:</strong> Consider spending more time studying mata_pelajaran where you're not meeting the KKM.</p>
        <?php elseif ($passRate < 80): ?>
            <p class="mb-2">🎯 <strong>Improvement:</strong> You're doing well, but there's room for improvement in some subjects.</p>
        <?php else: ?>
            <p class="mb-2">🌟 <strong>Outstanding:</strong> You're performing excellently across most mata_pelajaran!</p>
        <?php endif; ?>
        
        <p class="mt-2"><strong>Next Steps:</strong> Review your progress regularly and seek help from teachers for mata_pelajaran that need improvement.</p>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
