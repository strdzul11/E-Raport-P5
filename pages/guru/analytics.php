<?php
require __DIR__ . '/../../config/config.php';
requireRole(['guru']);
require_once __DIR__ . '/../../config/dashboard_analytics.php';

$title = t('teacher_analytics');

// Get teacher's classes
$teacher_id = $_SESSION['user']['id'];
$classes = $pdo->prepare('SELECT id, name FROM classes WHERE homeroom_teacher_id = ?');
$classes->execute([$teacher_id]);
$myClasses = $classes->fetchAll();

// Get teacher's analytics
$teacherStats = [];

foreach ($myClasses as $class) {
    // Class performance
    $stmt = $pdo->prepare('
        SELECT 
            AVG(g.final_score) as avg_score,
            COUNT(g.final_score) as grade_count,
            COUNT(DISTINCT s.id) as student_count,
            SUM(CASE WHEN g.final_score >= 75 THEN 1 ELSE 0 END) as passing_count,
            ROUND((SUM(CASE WHEN g.final_score >= 75 THEN 1 ELSE 0 END) / COUNT(g.final_score)) * 100, 2) as passing_rate
        FROM siswa s
        LEFT JOIN nilai g ON g.student_id = s.id
        WHERE s.class_id = ?
    ');
    $stmt->execute([$class['id']]);
    $classStats = $stmt->fetch();
    
    // Attendance for this class
    $stmt = $pdo->prepare('
        SELECT 
            COUNT(*) as total_records,
            SUM(CASE WHEN status = "hadir" THEN 1 ELSE 0 END) as present_count,
            ROUND((SUM(CASE WHEN status = "hadir" THEN 1 ELSE 0 END) / COUNT(*)) * 100, 2) as attendance_rate
        FROM kehadiran a
        JOIN siswa s ON s.id = a.student_id
        WHERE s.class_id = ? AND a.date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ');
    $stmt->execute([$class['id']]);
    $attendanceStats = $stmt->fetch();
    
    $teacherStats[$class['id']] = [
        'class_name' => $class['name'],
        'performance' => $classStats,
        'attendance' => $attendanceStats
    ];
}

// Get students needing attention
$studentsNeedingAttention = [];
foreach ($myClasses as $class) {
    $stmt = $pdo->prepare('
        SELECT 
            s.id as student_id,
            s.name as student_name,
            AVG(g.final_score) as avg_score,
            COUNT(g.final_score) as grade_count
        FROM siswa s
        LEFT JOIN nilai g ON g.student_id = s.id
        WHERE s.class_id = ? AND g.final_score IS NOT NULL
        GROUP BY s.id, s.name
        HAVING grade_count >= 3 AND AVG(g.final_score) < 70
        ORDER BY avg_score ASC
        LIMIT 10
    ');
    $stmt->execute([$class['id']]);
    $studentsNeedingAttention = array_merge($studentsNeedingAttention, $stmt->fetchAll());
}

ob_start();
?>

<h1 class="text-2xl font-semibold mb-6"><?php echo t('teacher_analytics'); ?></h1>

<!-- Teacher's Classes Overview -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
    <?php foreach ($teacherStats as $classId => $stats): ?>
    <div class="bg-white border rounded-lg p-6 shadow-sm">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-semibold"><?php echo htmlspecialchars($stats['class_name']); ?></h3>
            <span class="px-2 py-1 bg-blue-100 text-blue-800 text-xs rounded-full">
                <?php echo t('homeroom_class'); ?>
            </span>
        </div>
        
        <div class="space-y-3">
            <div class="flex justify-between">
                <span class="text-sm text-gray-600"><?php echo t('students'); ?>:</span>
                <span class="font-medium"><?php echo $stats['performance']['student_count'] ?: 0; ?></span>
            </div>
            
            <div class="flex justify-between">
                <span class="text-sm text-gray-600"><?php echo t('average_score'); ?>:</span>
                <span class="font-medium"><?php echo $stats['performance']['avg_score'] ? number_format($stats['performance']['avg_score'], 2) : 'N/A'; ?></span>
            </div>
            
            <div class="flex justify-between">
                <span class="text-sm text-gray-600"><?php echo t('passing_rate'); ?>:</span>
                <span class="font-medium"><?php echo $stats['performance']['passing_rate'] ?: 0; ?>%</span>
            </div>
            
            <div class="flex justify-between">
                <span class="text-sm text-gray-600"><?php echo t('attendance_rate'); ?>:</span>
                <span class="font-medium"><?php echo $stats['attendance']['attendance_rate'] ?: 0; ?>%</span>
            </div>
        </div>
        
        <div class="mt-4 pt-4 border-t">
            <a href="<?php echo route('pages/guru/attendance.php?class_id=' . $classId); ?>" 
               class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                <?php echo t('view_class_details'); ?>
            </a>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Students Needing Attention -->
<?php if (!empty($studentsNeedingAttention)): ?>
<div class="bg-white border rounded-lg shadow-sm mb-8">
    <div class="px-6 py-4 border-b">
        <h3 class="text-lg font-semibold text-red-600"><?php echo t('students_needing_attention'); ?></h3>
        <p class="text-sm text-gray-600 mt-1"><?php echo t('students_with_low_grades'); ?></p>
    </div>
    <div class="p-6">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="text-left text-sm font-medium text-gray-500">
                        <th class="pb-3"><?php echo t('student'); ?></th>
                        <th class="pb-3"><?php echo t('average_score'); ?></th>
                        <th class="pb-3"><?php echo t('subjects'); ?></th>
                        <th class="pb-3"><?php echo t('action'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($studentsNeedingAttention as $student): ?>
                    <tr class="border-t">
                        <td class="py-3 font-medium"><?php echo htmlspecialchars($student['student_name']); ?></td>
                        <td class="py-3 text-red-600 font-medium"><?php echo number_format($student['avg_score'], 2); ?></td>
                        <td class="py-3"><?php echo $student['grade_count']; ?></td>
                        <td class="py-3">
                            <a href="<?php echo route('pages/guru/grades.php?student_id=' . $student['student_id']); ?>" 
                               class="text-blue-600 hover:text-blue-800 text-sm">
                                <?php echo t('view_grades'); ?>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Quick Actions -->
<div class="bg-white border rounded-lg shadow-sm">
    <div class="px-6 py-4 border-b">
        <h3 class="text-lg font-semibold"><?php echo t('quick_actions'); ?></h3>
    </div>
    <div class="p-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <a href="<?php echo route('pages/guru/grades.php'); ?>" 
               class="flex items-center p-4 border rounded-lg hover:bg-gray-50 transition-colors">
                <div class="flex-shrink-0">
                    <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                        <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                </div>
                <div class="ml-4">
                    <h4 class="font-medium"><?php echo t('input_grades'); ?></h4>
                    <p class="text-sm text-gray-600"><?php echo t('manage_student_grades'); ?></p>
                </div>
            </a>
            
            <a href="<?php echo route('pages/guru/attendance.php'); ?>" 
               class="flex items-center p-4 border rounded-lg hover:bg-gray-50 transition-colors">
                <div class="flex-shrink-0">
                    <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center">
                        <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                        </svg>
                    </div>
                </div>
                <div class="ml-4">
                    <h4 class="font-medium"><?php echo t('input_attendance'); ?></h4>
                    <p class="text-sm text-gray-600"><?php echo t('manage_attendance'); ?></p>
                </div>
            </a>
            
            <a href="<?php echo route('pages/guru/student_reports.php'); ?>" 
               class="flex items-center p-4 border rounded-lg hover:bg-gray-50 transition-colors">
                <div class="flex-shrink-0">
                    <div class="w-10 h-10 bg-purple-100 rounded-lg flex items-center justify-center">
                        <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                        </svg>
                    </div>
                </div>
                <div class="ml-4">
                    <h4 class="font-medium"><?php echo t('student_reports'); ?></h4>
                    <p class="text-sm text-gray-600"><?php echo t('view_detailed_reports'); ?></p>
                </div>
            </a>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
