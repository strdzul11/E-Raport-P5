<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin', 'guru']);
require_once __DIR__ . '/../../config/academic.php';
require_once __DIR__ . '/../../templates/student_picker.php';

use App\Services\StudentService;

$title = 'Input Prestasi Siswa';
$message = '';
$error = '';
$role = $_SESSION['user']['role'];
$userId = (int) $_SESSION['user']['id'];
$roleRedirect = in_array($role, ['admin', 'kepala_sekolah'], true)
    ? route('pages/admin/academic.php')
    : route('pages/guru/dashboard.php');
$period = requireActiveAcademicPeriod($pdo, $roleRedirect);
$activeYear = $period['year'];
$activeSem = $period['sem'];
$yearId = (int) $activeYear['id'];
$semId = (int) $activeSem['id'];

$studentService = new StudentService($pdo);
if ($role === 'guru') {
    $students = $studentService->listForTeacher($userId);
} else {
    $students = $studentService->listWithClassOrderedByName();
}

$studentId = (int) ($_GET['student_id'] ?? $_POST['student_id'] ?? 0);
$achievements = [];

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        CSRFProtection::requireVerification();
        $action = $_POST['action'] ?? '';

        if ($action === 'add') {
            $studentId = (int)($_POST['student_id'] ?? 0);
            $type = trim($_POST['achievement_type'] ?? '');
            $desc = trim($_POST['description'] ?? '');

            if (!$studentId || !$type || !$desc) {
                throw new Exception('Semua field harus diisi.');
            }

            $stmt = $pdo->prepare('
                INSERT INTO prestasi_siswa (student_id, academic_year_id, semester_id, achievement_type, description)
                VALUES (?, ?, ?, ?, ?)
            ');
            $stmt->execute([$studentId, $yearId, $semId, $type, $desc]);
            $_SESSION['flash_success'] = 'Prestasi siswa berhasil ditambahkan.';
            
            $qs = http_build_query([
                'student_id' => $studentId,
            ]);
            header('Location: ' . route('pages/guru/prestasi.php?' . $qs));
            exit;
        }

        if ($action === 'delete') {
            $ach_id = (int)($_POST['id'] ?? 0);
            $studentId = (int)($_POST['student_id'] ?? 0);
            
            if ($ach_id) {
                $stmt = $pdo->prepare('DELETE FROM prestasi_siswa WHERE id = ?');
                $stmt->execute([$ach_id]);
                $_SESSION['flash_success'] = 'Prestasi siswa berhasil dihapus.';
            }

            $qs = http_build_query([
                'student_id' => $studentId,
            ]);
            header('Location: ' . route('pages/guru/prestasi.php?' . $qs));
            exit;
        }

    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// Fetch achievements if student selected
if ($studentId) {
    $stmt = $pdo->prepare('
        SELECT * FROM prestasi_siswa 
        WHERE student_id = ? AND academic_year_id = ? AND semester_id = ?
        ORDER BY id DESC
    ');
    $stmt->execute([$studentId, $yearId, $semId]);
    $achievements = $stmt->fetchAll();
}

$flash = consumeFlash();
if ($flash) {
    if ($flash['type'] === 'success') {
        $message = $flash['message'];
    } else {
        $error = $flash['message'];
    }
}

ob_start();
?>
<div class="flex flex-col gap-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Input Prestasi Siswa</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">Catat prestasi akademik dan non-akademik siswa per semester.</p>
    </div>

    <?php if ($error): ?>
    <div class="bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 text-red-800 dark:text-red-300 px-4 py-3 rounded-lg text-sm"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if ($message): ?>
    <div class="bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800 text-green-800 dark:text-green-300 px-4 py-3 rounded-lg text-sm"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <!-- Student Filter -->
    <form method="get" id="studentFilterForm" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm">
        <?php echo renderStudentPicker($students, [
            'id' => 'achieveStudentPicker',
            'selectedId' => $studentId,
            'autoSubmit' => true,
            'formId' => 'studentFilterForm',
            'required' => false,
        ]); ?>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-3">
            <strong><?php echo t('academic_year'); ?>:</strong> <?php echo htmlspecialchars($activeYear['name']); ?>
            — <strong><?php echo t('semester'); ?>:</strong> <?php echo t($activeSem['name']); ?>
        </p>
    </form>

    <?php if ($studentId): ?>
    <div class="grid lg:grid-cols-3 gap-6">
        <!-- Add Achievement Form -->
        <div class="lg:col-span-1">
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm">
                <h2 class="font-bold text-lg mb-4 text-slate-800 dark:text-white">Tambah Prestasi Baru</h2>
                <form method="post">
                    <?php echo CSRFProtection::tokenField(); ?>
                    <input type="hidden" name="action" value="add" />
                    <input type="hidden" name="student_id" value="<?php echo $studentId; ?>" />

                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Jenis Prestasi</label>
                            <select name="achievement_type" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white" required>
                                <option value="">Pilih Jenis</option>
                                <option value="Akademik">Akademik</option>
                                <option value="Olahraga">Olahraga</option>
                                <option value="Kesenian">Kesenian</option>
                                <option value="Keagamaan">Keagamaan</option>
                                <option value="Lainnya">Lainnya</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Keterangan Prestasi</label>
                            <textarea name="description" rows="3" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white" placeholder="Contoh: Juara 1 Lomba Pidato Bahasa Inggris tingkat Kabupaten" required></textarea>
                        </div>
                        <button type="submit" class="rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-medium px-4 py-2 text-sm w-full transition-colors shadow">Simpan Prestasi</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Achievements List -->
        <div class="lg:col-span-2">
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-850/50">
                    <h3 class="font-bold text-slate-800 dark:text-white text-base">Prestasi yang Dicapai</h3>
                </div>
                <?php if (empty($achievements)): ?>
                <div class="p-8 text-center text-slate-500 dark:text-slate-400">
                    <p class="mb-2">Belum ada data prestasi untuk siswa ini di semester ini.</p>
                </div>
                <?php else: ?>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    <?php foreach ($achievements as $ach): ?>
                    <div class="p-4 flex items-center justify-between gap-4">
                        <div class="space-y-1">
                            <span class="inline-block text-xs bg-cyan-50 dark:bg-cyan-900/30 text-cyan-700 dark:text-cyan-300 px-2 py-0.5 rounded-full font-semibold"><?php echo htmlspecialchars($ach['achievement_type']); ?></span>
                            <p class="text-sm text-slate-900 dark:text-white font-medium"><?php echo htmlspecialchars($ach['description']); ?></p>
                        </div>
                        <div>
                            <form method="post" onsubmit="return confirm('Apakah Anda yakin ingin menghapus prestasi ini?')" class="inline">
                                <?php echo CSRFProtection::tokenField(); ?>
                                <input type="hidden" name="action" value="delete" />
                                <input type="hidden" name="id" value="<?php echo $ach['id']; ?>" />
                                <input type="hidden" name="student_id" value="<?php echo $studentId; ?>" />
                                <button type="submit" class="rounded-lg bg-red-50 hover:bg-red-100 text-red-600 dark:bg-red-950/20 dark:hover:bg-red-950/50 font-medium px-3 py-1.5 text-xs transition-colors">
                                    Hapus
                                </button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
