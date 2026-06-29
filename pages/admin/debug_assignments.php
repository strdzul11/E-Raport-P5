<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin']);

if (!app_debug_enabled()) {
    $_SESSION['flash_error'] = t('debug_disabled');
    header('Location: ' . route('pages/admin/dashboard.php'));
    exit;
}

$selfRoute = 'pages/admin/debug_assignments.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'quick_assign') {
    require_csrf_or_redirect($selfRoute);
    $teacherId = (int) ($_POST['teacher_id'] ?? 0);
    $classId = (int) ($_POST['class_id'] ?? 0);
    $subjectId = (int) ($_POST['subject_id'] ?? 0);

    if ($teacherId && $classId && $subjectId) {
        $stmt = $pdo->prepare('INSERT IGNORE INTO penugasan_guru(teacher_id, class_id, subject_id) VALUES (?,?,?)');
        $stmt->execute([$teacherId, $classId, $subjectId]);
        $_SESSION['flash_success'] = t('assignment_added');
    }
    header('Location: ' . route($selfRoute));
    exit;
}

$title = t('debug_assignments');

$assignments = $pdo->query('SELECT ta.*, u.name AS teacher_name, c.name AS class_name, s.name AS subject_name FROM penugasan_guru ta JOIN pengguna u ON u.id = ta.teacher_id JOIN kelas c ON c.id = ta.class_id JOIN mata_pelajaran s ON s.id = ta.subject_id')->fetchAll();
$homeroomTeachers = $pdo->query('SELECT c.name AS class_name, u.name AS teacher_name FROM kelas c LEFT JOIN pengguna u ON u.id = c.homeroom_teacher_id')->fetchAll();
$teachers = $pdo->query("SELECT id, name, email FROM pengguna WHERE role='guru'")->fetchAll();
$classes = $pdo->query('SELECT id, name FROM kelas')->fetchAll();
$subjects = $pdo->query('SELECT id, name FROM mata_pelajaran')->fetchAll();

ob_start();
?>
<h1 class="text-xl font-semibold mb-4"><?php echo t('debug_assignments'); ?></h1>

<div class="grid lg:grid-cols-2 gap-6">
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Penugasan Guru Saat Ini</div>
        <div class="p-4">
            <?php if (!empty($assignments)): ?>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left border-b">
                            <th class="px-3 py-2">Guru</th>
                            <th class="px-3 py-2">Kelas</th>
                            <th class="px-3 py-2">Mata Pelajaran</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($assignments as $assignment): ?>
                        <tr class="border-b">
                            <td class="px-3 py-2"><?php echo htmlspecialchars($assignment['teacher_name']); ?></td>
                            <td class="px-3 py-2"><?php echo htmlspecialchars($assignment['class_name']); ?></td>
                            <td class="px-3 py-2"><?php echo htmlspecialchars($assignment['subject_name']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="text-gray-500">Belum ada penugasan guru</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Wali Kelas</div>
        <div class="p-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left border-b">
                        <th class="px-3 py-2">Kelas</th>
                        <th class="px-3 py-2">Guru</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($homeroomTeachers as $ht): ?>
                    <tr class="border-b">
                        <td class="px-3 py-2"><?php echo htmlspecialchars($ht['class_name']); ?></td>
                        <td class="px-3 py-2"><?php echo htmlspecialchars($ht['teacher_name'] ?? 'Belum ditentukan'); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="mt-6 grid lg:grid-cols-3 gap-6">
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Guru (<?php echo count($teachers); ?>)</div>
        <div class="p-4">
            <?php foreach ($teachers as $teacher): ?>
                <div class="py-1"><?php echo htmlspecialchars($teacher['name']); ?> (<?php echo htmlspecialchars($teacher['email']); ?>)</div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Kelas (<?php echo count($classes); ?>)</div>
        <div class="p-4">
            <?php foreach ($classes as $class): ?>
                <div class="py-1"><?php echo htmlspecialchars($class['name']); ?></div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold">Mata Pelajaran (<?php echo count($subjects); ?>)</div>
        <div class="p-4">
            <?php foreach ($subjects as $subject): ?>
                <div class="py-1"><?php echo htmlspecialchars($subject['name']); ?></div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="mt-6 bg-blue-50 border border-blue-200 rounded-md p-4">
    <h3 class="font-semibold text-blue-800 mb-2">Perbaikan Cepat</h3>
    <div class="text-sm text-blue-700">
        <p class="mb-2">Jika dropdown kosong, Anda bisa:</p>
        <ol class="list-decimal list-inside space-y-1">
            <li>Tetapkan guru sebagai wali kelas di <a href="<?php echo route('pages/admin/classes.php'); ?>" class="underline">Kelola Kelas</a></li>
            <li>Buat penugasan guru di <a href="<?php echo route('pages/admin/assignments.php'); ?>" class="underline">Penugasan</a></li>
            <li>Atau gunakan penugasan cepat di bawah:</li>
        </ol>
    </div>

    <?php if (!empty($teachers) && !empty($classes) && !empty($subjects)): ?>
    <form method="post" class="mt-4">
        <?php echo CSRFProtection::tokenField(); ?>
        <input type="hidden" name="action" value="quick_assign" />
        <div class="grid sm:grid-cols-3 gap-2">
            <select name="teacher_id" class="border rounded-md px-3 py-2" required>
                <option value="">Pilih Guru</option>
                <?php foreach ($teachers as $teacher): ?>
                <option value="<?php echo (int)$teacher['id']; ?>"><?php echo htmlspecialchars($teacher['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="class_id" class="border rounded-md px-3 py-2" required>
                <option value="">Pilih Kelas</option>
                <?php foreach ($classes as $class): ?>
                <option value="<?php echo (int)$class['id']; ?>"><?php echo htmlspecialchars($class['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="subject_id" class="border rounded-md px-3 py-2" required>
                <option value="">Pilih Mata Pelajaran</option>
                <?php foreach ($subjects as $subject): ?>
                <option value="<?php echo (int)$subject['id']; ?>"><?php echo htmlspecialchars($subject['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="mt-2 px-3 py-2 bg-blue-600 text-white rounded">Tetapkan Cepat</button>
    </form>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
