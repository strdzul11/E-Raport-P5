<?php
require __DIR__ . '/../../config/config.php';
requireRole(['guru']);
require_once __DIR__ . '/../../config/academic.php';

$title = t('class_management');

$activeYear = getActiveAcademicYear($pdo);
$activeSem = getActiveSemester($pdo);

// Get homeroom classes
$homeroomClasses = $pdo->prepare('SELECT c.id, c.name FROM kelas c WHERE c.homeroom_teacher_id = ? ORDER BY c.name');
$homeroomClasses->execute([$_SESSION['user']['id']]);
$homeroomClasses = $homeroomClasses->fetchAll();

// Get assigned classes (where teacher teaches subjects)
$assignedClasses = $pdo->prepare('SELECT DISTINCT c.id, c.name FROM penugasan_guru ta JOIN kelas c ON c.id = ta.class_id WHERE ta.teacher_id = ? ORDER BY c.name');
$assignedClasses->execute([$_SESSION['user']['id']]);
$assignedClasses = $assignedClasses->fetchAll();

$selectedClass = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;

// Get class details
$classDetails = [];
$classStudents = [];
$classSubjects = [];

if ($selectedClass) {
    // Get class info
    $classDetails = $pdo->prepare('SELECT c.id, c.name, u.name AS homeroom_teacher FROM kelas c LEFT JOIN pengguna u ON u.id = c.homeroom_teacher_id WHERE c.id = ?');
    $classDetails->execute([$selectedClass]);
    $classDetails = $classDetails->fetch();
    
    // Get students in class
    $classStudents = $pdo->prepare('SELECT s.id, s.name FROM siswa s WHERE s.class_id = ? ORDER BY s.name');
    $classStudents->execute([$selectedClass]);
    $classStudents = $classStudents->fetchAll();
    
    // Get subjects taught by current teacher in this class
    $classSubjects = $pdo->prepare('SELECT s.id, s.name FROM penugasan_guru ta JOIN mata_pelajaran s ON s.id = ta.subject_id WHERE ta.teacher_id = ? AND ta.class_id = ? ORDER BY s.name');
    $classSubjects->execute([$_SESSION['user']['id'], $selectedClass]);
    $classSubjects = $classSubjects->fetchAll();
}

// Get class statistics
$classStats = [];
if ($selectedClass) {
    $classStats = $pdo->prepare('
        SELECT 
            COUNT(s.id) AS total_students,
            AVG(g.final_score) AS avg_score,
            SUM(CASE WHEN g.final_score >= 70 THEN 1 ELSE 0 END) AS pass_count,
            COUNT(DISTINCT a.date) AS attendance_days,
            SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) AS total_present,
            SUM(CASE WHEN a.status = "alfa" THEN 1 ELSE 0 END) AS total_absent
        FROM siswa s
        LEFT JOIN nilai g ON g.student_id = s.id AND g.academic_year_id = ? AND g.semester_id = ?
        LEFT JOIN kehadiran a ON a.student_id = s.id AND a.academic_year_id = ? AND a.semester_id = ?
        WHERE s.class_id = ?
    ');
    $classStats->execute([(int)$activeYear['id'], (int)$activeSem['id'], (int)$activeYear['id'], (int)$activeSem['id'], $selectedClass]);
    $classStats = $classStats->fetch();
}

ob_start();
?>
<h1 class="text-xl font-semibold mb-4"><?php echo t('class_management'); ?> - <?php echo htmlspecialchars($activeYear['name'] ?? 'N/A'); ?> - <?php echo htmlspecialchars($activeSem['name'] ?? 'N/A'); ?></h1>

<div class="grid lg:grid-cols-3 gap-6">
    <!-- Class Selection -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Pilih Kelas</div>
        <div class="p-4">
            <div class="space-y-3">
                <div>
                    <h4 class="text-sm font-medium text-gray-700 mb-2">Kelas Wali</h4>
                    <?php if (!empty($homeroomClasses)): ?>
                        <?php foreach ($homeroomClasses as $class): ?>
                        <div class="mb-2">
                            <a href="?class_id=<?php echo (int)$class['id']; ?>" 
                               class="block px-3 py-2 rounded-md <?php echo $selectedClass === (int)$class['id'] ? 'bg-blue-100 text-blue-700' : 'hover:bg-gray-100'; ?>">
                                <?php echo htmlspecialchars($class['name']); ?> (Homeroom)
                            </a>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-sm text-gray-500">Belum ada kelas wali yang ditetapkan</div>
                    <?php endif; ?>
                </div>
                
                <div>
                    <h4 class="text-sm font-medium text-gray-700 mb-2">Kelas Ajar</h4>
                    <?php if (!empty($assignedClasses)): ?>
                        <?php foreach ($assignedClasses as $class): ?>
                        <div class="mb-2">
                            <a href="?class_id=<?php echo (int)$class['id']; ?>" 
                               class="block px-3 py-2 rounded-md <?php echo $selectedClass === (int)$class['id'] ? 'bg-blue-100 text-blue-700' : 'hover:bg-gray-100'; ?>">
                                <?php echo htmlspecialchars($class['name']); ?>
                            </a>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-sm text-gray-500">Belum ada penugasan mengajar</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Class Information -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Informasi Kelas</div>
        <div class="p-4">
            <?php if ($classDetails): ?>
                <div class="space-y-3">
                    <div>
                        <div class="text-sm text-gray-600">Nama Kelas</div>
                        <div class="font-medium"><?php echo htmlspecialchars($classDetails['name']); ?></div>
                    </div>
                    <div>
                        <div class="text-sm text-gray-600">Wali Kelas</div>
                        <div class="font-medium"><?php echo htmlspecialchars($classDetails['homeroom_teacher'] ?? 'Not assigned'); ?></div>
                    </div>
                    <div>
                        <div class="text-sm text-gray-600"><?php echo t('total_students_label'); ?></div>
                        <div class="font-medium"><?php echo (int)$classStats['total_students']; ?></div>
                    </div>
                    <div>
                        <div class="text-sm text-gray-600"><?php echo t('average_score_label'); ?></div>
                        <div class="font-medium"><?php echo $classStats['avg_score'] ? number_format((float)$classStats['avg_score'], 2) : 'N/A'; ?></div>
                    </div>
                </div>
            <?php else: ?>
                <div class="text-gray-500 text-center py-4">Pilih kelas untuk melihat informasi</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Aksi Cepat</div>
        <div class="p-4">
            <?php if ($selectedClass): ?>
                <div class="space-y-2">
                    <a href="<?php echo route('pages/guru/attendance.php?class_id=' . $selectedClass); ?>" 
                       class="block w-full px-3 py-2 bg-blue-600 text-white text-center rounded hover:bg-blue-700">
                        Input Attendance
                    </a>
                    <?php if (!empty($classSubjects)): ?>
                        <a href="<?php echo route('pages/guru/grades.php?class_id=' . $selectedClass); ?>" 
                           class="block w-full px-3 py-2 bg-green-600 text-white text-center rounded hover:bg-green-700">
                            Input Grades
                        </a>
                    <?php endif; ?>
                    <a href="<?php echo route('pages/guru/student_reports.php?class_id=' . $selectedClass); ?>" 
                       class="block w-full px-3 py-2 bg-purple-600 text-white text-center rounded hover:bg-purple-700">
                        View Reports
                    </a>
                </div>
            <?php else: ?>
                <div class="text-gray-500 text-center py-4">Pilih kelas untuk melihat aksi</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($selectedClass && $classDetails): ?>
<!-- Class Details -->
<div class="mt-6 grid lg:grid-cols-2 gap-6">
    <!-- Students List -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Siswa (<?php echo count($classStudents); ?>)</div>
        <div class="p-4">
            <?php if (!empty($classStudents)): ?>
                <div class="space-y-2 max-h-64 overflow-y-auto">
                    <?php foreach ($classStudents as $student): ?>
                    <div class="flex justify-between items-center p-2 border rounded">
                        <span><?php echo htmlspecialchars($student['name']); ?></span>
                        <div class="flex gap-1">
                            <a href="<?php echo route('pages/guru/attendance.php?class_id=' . $selectedClass . '&student_id=' . $student['id']); ?>" 
                               class="text-xs px-2 py-1 bg-blue-100 text-blue-700 rounded">Kehadiran</a>
                            <?php if (!empty($classSubjects)): ?>
                            <a href="<?php echo route('pages/guru/grades.php?class_id=' . $selectedClass . '&student_id=' . $student['id']); ?>" 
                               class="text-xs px-2 py-1 bg-green-100 text-green-700 rounded">Nilai</a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-gray-500 text-center py-4">Tidak ada siswa di kelas ini</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Subjects Taught -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Mata Pelajaran yang Anda Ajar</div>
        <div class="p-4">
            <?php if (!empty($classSubjects)): ?>
                <div class="space-y-2">
                    <?php foreach ($classSubjects as $subject): ?>
                    <div class="flex justify-between items-center p-2 border rounded">
                        <span><?php echo htmlspecialchars($subject['name']); ?></span>
                        <a href="<?php echo route('pages/guru/grades.php?class_id=' . $selectedClass . '&subject_id=' . $subject['id']); ?>" 
                           class="text-xs px-2 py-1 bg-green-100 text-green-700 rounded">Kelola Nilai</a>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-gray-500 text-center py-4">Tidak ada mapel yang ditugaskan untuk Anda di kelas ini</div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
