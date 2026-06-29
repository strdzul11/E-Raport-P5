<?php
require __DIR__ . '/../../config/config.php';
requireRole(['guru']);
require_once __DIR__ . '/../../config/academic.php';

$title = t('guru_dashboard');
$teacherId = $_SESSION['user']['id'];

// Get active academic period
$activeYear = getActiveAcademicYear($pdo);
$activeSem = getActiveSemester($pdo);

// 1. Get homeroom classes
$myClassesStmt = $pdo->prepare('SELECT id, name FROM kelas WHERE homeroom_teacher_id = ? ORDER BY name');
$myClassesStmt->execute([$teacherId]);
$myClasses = $myClassesStmt->fetchAll();

// 2. Count of students in homeroom classes
$homeroomStudentCount = 0;
if (!empty($myClasses)) {
    $classIdsStr = implode(',', array_column($myClasses, 'id'));
    $countStmt = $pdo->query("SELECT COUNT(*) FROM siswa WHERE class_id IN ($classIdsStr)");
    $homeroomStudentCount = (int)$countStmt->fetchColumn();
}

// 3. Count of classes taught
$classesTaughtStmt = $pdo->prepare('SELECT COUNT(DISTINCT class_id) FROM penugasan_guru WHERE teacher_id = ?');
$classesTaughtStmt->execute([$teacherId]);
$classesTaughtCount = (int)$classesTaughtStmt->fetchColumn();

// 4. Count of subjects taught
$subjectsTaughtStmt = $pdo->prepare('SELECT COUNT(DISTINCT subject_id) FROM penugasan_guru WHERE teacher_id = ?');
$subjectsTaughtStmt->execute([$teacherId]);
$subjectsTaughtCount = (int)$subjectsTaughtStmt->fetchColumn();

// 5. Subject assignments (Class & Subject pairings)
$assignmentsStmt = $pdo->prepare('
    SELECT c.id AS class_id, c.name AS class_name, 
           s.id AS subject_id, s.name AS subject_name 
    FROM penugasan_guru ta 
    JOIN kelas c ON c.id = ta.class_id 
    JOIN mata_pelajaran s ON s.id = ta.subject_id 
    WHERE ta.teacher_id = ? 
    ORDER BY c.name, s.name
');
$assignmentsStmt->execute([$teacherId]);
$myAssignments = $assignmentsStmt->fetchAll();

ob_start();
?>
<!-- Welcome Banner -->
<div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-blue-600 via-indigo-600 to-cyan-600 p-6 text-white shadow-lg shadow-indigo-950/20 mb-8">
    <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-cyan-200">Portal Guru</p>
            <h1 class="text-2xl md:text-3xl font-bold tracking-tight mt-1">Selamat Datang Kembali, <?php echo htmlspecialchars($_SESSION['user']['name']); ?>!</h1>
            <p class="text-sm text-slate-100/90 mt-2 max-w-xl">Semoga aktivitas mengajar dan pengisian penilaian hari ini berjalan dengan lancar.</p>
        </div>
        <div class="bg-white/10 backdrop-blur-md rounded-xl p-4 border border-white/10 text-right shrink-0">
            <div class="text-xs text-cyan-200 font-semibold uppercase tracking-wider">Periode Aktif</div>
            <div class="text-lg font-bold mt-0.5"><?php echo htmlspecialchars($activeYear['name'] ?? 'N/A'); ?></div>
            <div class="text-xs text-slate-100 mt-0.5"><?php echo htmlspecialchars($activeSem['name'] ?? 'N/A'); ?></div>
        </div>
    </div>
    <!-- Decorative background elements -->
    <div class="absolute -right-10 -bottom-10 h-40 w-40 rounded-full bg-cyan-400/20 blur-3xl"></div>
    <div class="absolute -left-10 -top-10 h-40 w-40 rounded-full bg-indigo-500/20 blur-3xl"></div>
</div>

<!-- Stats Row -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-5 mb-8">
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow">
        <div class="flex items-center justify-between">
            <div>
                <span class="text-sm font-semibold text-slate-500 dark:text-slate-400">Kelas Wali</span>
                <div class="text-3xl font-bold text-slate-800 dark:text-white mt-1"><?php echo count($myClasses); ?></div>
            </div>
            <span class="text-3xl p-3 bg-blue-50 dark:bg-blue-950/40 rounded-2xl text-blue-600 dark:text-blue-400">🏫</span>
        </div>
        <p class="text-xs text-slate-450 dark:text-slate-500 mt-2">Wali kelas dari <?php echo $homeroomStudentCount; ?> siswa</p>
    </div>
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow">
        <div class="flex items-center justify-between">
            <div>
                <span class="text-sm font-semibold text-slate-500 dark:text-slate-400">Kelas Diajar</span>
                <div class="text-3xl font-bold text-slate-800 dark:text-white mt-1"><?php echo $classesTaughtCount; ?></div>
            </div>
            <span class="text-3xl p-3 bg-emerald-50 dark:bg-emerald-950/40 rounded-2xl text-emerald-600 dark:text-emerald-400">🧑‍🏫</span>
        </div>
        <p class="text-xs text-slate-450 dark:text-slate-500 mt-2">Mengajar di <?php echo $classesTaughtCount; ?> kelas berbeda</p>
    </div>
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-sm hover:shadow-md transition-shadow">
        <div class="flex items-center justify-between">
            <div>
                <span class="text-sm font-semibold text-slate-500 dark:text-slate-400">Mata Pelajaran</span>
                <div class="text-3xl font-bold text-slate-800 dark:text-white mt-1"><?php echo $subjectsTaughtCount; ?></div>
            </div>
            <span class="text-3xl p-3 bg-purple-50 dark:bg-purple-950/40 rounded-2xl text-purple-600 dark:text-purple-400">📚</span>
        </div>
        <p class="text-xs text-slate-450 dark:text-slate-500 mt-2">Mengampu <?php echo $subjectsTaughtCount; ?> jenis mata pelajaran</p>
    </div>
</div>

<!-- Homeroom Section -->
<?php if (!empty($myClasses)): ?>
<div class="mb-8">
    <h2 class="text-lg font-bold text-slate-900 dark:text-white mb-4">Kelas Perwalian Anda (Wali Kelas)</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <?php foreach ($myClasses as $c): 
            $studentCountStmt = $pdo->prepare('SELECT COUNT(*) FROM siswa WHERE class_id = ?');
            $studentCountStmt->execute([$c['id']]);
            $sCount = (int)$studentCountStmt->fetchColumn();
        ?>
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm hover:shadow-md hover:border-blue-500/30 dark:hover:border-blue-500/30 transition-all p-5">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300">Wali Kelas</span>
                    <h3 class="text-2xl font-bold text-slate-900 dark:text-white mt-2">Kelas <?php echo htmlspecialchars($c['name']); ?></h3>
                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-1"><?php echo $sCount; ?> Siswa Terdaftar</p>
                </div>
                <span class="text-4xl">👨‍🎓</span>
            </div>
            <div class="grid grid-cols-2 gap-2 mt-5">
                <a href="<?php echo route('pages/guru/attendance.php?class_id='.(int)$c['id']); ?>" class="flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white hover:bg-slate-50 dark:bg-slate-800 dark:hover:bg-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 py-2.5 transition-colors">
                    🗓️ Absensi Harian
                </a>
                <a href="<?php echo route('pages/guru/raport_merdeka.php?class_id='.(int)$c['id']); ?>" class="flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white hover:bg-slate-50 dark:bg-slate-800 dark:hover:bg-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 py-2.5 transition-colors">
                    📝 Raport Merdeka
                </a>
                <a href="<?php echo route('pages/guru/p5_input.php?class_id='.(int)$c['id']); ?>" class="flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white hover:bg-slate-50 dark:bg-slate-800 dark:hover:bg-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 py-2.5 transition-colors">
                    🎨 Penilaian P5
                </a>
                <a href="<?php echo route('pages/guru/prestasi.php?class_id='.(int)$c['id']); ?>" class="flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white hover:bg-slate-50 dark:bg-slate-800 dark:hover:bg-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 py-2.5 transition-colors">
                    🏆 Input Prestasi
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Teaching Assignments Section -->
<div class="mb-8">
    <h2 class="text-lg font-bold text-slate-900 dark:text-white mb-4">Mata Pelajaran & Kelas yang Anda Ampu</h2>
    <?php if (empty($myAssignments)): ?>
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-8 text-center shadow-sm">
        <p class="text-slate-550 dark:text-slate-400">Anda belum memiliki penugasan mata pelajaran semester ini.</p>
    </div>
    <?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
        <?php foreach ($myAssignments as $as): ?>
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm hover:shadow-md transition-all p-5 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300">Mengajar</span>
                    <span class="text-lg">📖</span>
                </div>
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mt-3"><?php echo htmlspecialchars($as['subject_name']); ?></h3>
                <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Kelas <?php echo htmlspecialchars($as['class_name']); ?></p>
            </div>
            
            <div class="grid gap-2 mt-5">
                <a href="<?php echo route('pages/guru/grades.php?class_id='.(int)$as['class_id'].'&subject_id='.(int)$as['subject_id']); ?>" class="flex items-center justify-center gap-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-semibold text-white py-2.5 transition-colors shadow-sm">
                    ✍️ Input Nilai Siswa
                </a>
                <div class="grid grid-cols-2 gap-2">
                    <a href="<?php echo route('pages/guru/student_reports.php?class_id='.(int)$as['class_id'].'&subject_id='.(int)$as['subject_id']); ?>" class="flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white hover:bg-slate-50 dark:bg-slate-800 dark:hover:bg-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 py-2 transition-colors">
                        📊 Laporan
                    </a>
                    <a href="<?php echo route('pages/guru/grade_analysis.php?class_id='.(int)$as['class_id'].'&subject_id='.(int)$as['subject_id']); ?>" class="flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white hover:bg-slate-50 dark:bg-slate-800 dark:hover:bg-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 py-2 transition-colors">
                        📈 Analisis
                    </a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
