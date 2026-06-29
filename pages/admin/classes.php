<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('pages/admin/classes.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $homeroom_teacher_id = (int)($_POST['homeroom_teacher_id'] ?? 0);
        if ($name) {
            $stmt = $pdo->prepare('INSERT INTO kelas(name, homeroom_teacher_id) VALUES (?, ?)');
            $stmt->execute([$name, $homeroom_teacher_id ?: null]);
            $_SESSION['flash_success'] = t('class_created');
        }
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $homeroom_teacher_id = (int)($_POST['homeroom_teacher_id'] ?? 0);
        if ($id && $name) {
            $stmt = $pdo->prepare('UPDATE kelas SET name = ?, homeroom_teacher_id = ? WHERE id = ?');
            $stmt->execute([$name, $homeroom_teacher_id ?: null, $id]);
            $_SESSION['flash_success'] = t('class_updated');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $pdo->prepare('SELECT COUNT(*) as count FROM siswa WHERE class_id = ?');
            $stmt->execute([$id]);
            $studentCount = (int) ($stmt->fetch()['count'] ?? 0);

            if ($studentCount > 0) {
                $_SESSION['flash_error'] = t('class_has_students');
            } else {
                $stmt = $pdo->prepare('DELETE FROM kelas WHERE id = ?');
                $stmt->execute([$id]);
                $_SESSION['flash_success'] = t('class_deleted');
            }
        }
    }

    header('Location: ' . route('pages/admin/classes.php'));
    exit;
}

$currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 10;
$selectedGrade = $_GET['grade'] ?? '';
$whereClause = '';
$queryParams = [];

if (in_array($selectedGrade, ['VII', 'VIII', 'IX'], true)) {
    $whereClause = "WHERE c.name LIKE ?";
    $queryParams[] = $selectedGrade . ' %';
}

$countSql = "SELECT COUNT(*) FROM kelas c $whereClause";
if (!empty($queryParams)) {
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($queryParams);
    $totalClasses = (int) $countStmt->fetchColumn();
} else {
    $totalClasses = (int) $pdo->query($countSql)->fetchColumn();
}

$totalPages = max(1, (int) ceil($totalClasses / $perPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $perPage;

$teachers = $pdo->query("SELECT id, name FROM pengguna WHERE role='guru' ORDER BY name")->fetchAll();

$classesStmt = $pdo->prepare("
    SELECT c.id, c.name, u.name AS wali 
    FROM kelas c 
    LEFT JOIN pengguna u ON u.id = c.homeroom_teacher_id 
    $whereClause
    ORDER BY c.id DESC 
    LIMIT ? OFFSET ?
");

$paramIndex = 1;
foreach ($queryParams as $param) {
    $classesStmt->bindValue($paramIndex++, $param, PDO::PARAM_STR);
}
$classesStmt->bindValue($paramIndex++, $perPage, PDO::PARAM_INT);
$classesStmt->bindValue($paramIndex++, $offset, PDO::PARAM_INT);
$classesStmt->execute();
$classes = $classesStmt->fetchAll();

$buildPageUrl = static function (int $page) use ($selectedGrade): string {
    $params = [];
    if ($page > 1) {
        $params['page'] = $page;
    }
    if ($selectedGrade !== '') {
        $params['grade'] = $selectedGrade;
    }
    if (empty($params)) {
        return route('pages/admin/classes.php');
    }
    return route('pages/admin/classes.php') . '?' . http_build_query($params);
};

$title = 'Kelola Kelas';
ob_start();
?>
<h1 class="text-xl font-semibold mb-4">Kelola Kelas</h1>

<form method="post" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md p-4 mb-6 grid gap-3">
    <?php echo CSRFProtection::tokenField(); ?>
    <input type="hidden" name="action" value="create" />
    <div class="grid gap-2">
        <label class="text-sm text-slate-700 dark:text-slate-300">Nama Kelas</label>
        <input name="name" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" required />
    </div>
    <div class="grid gap-2">
        <label class="text-sm text-slate-700 dark:text-slate-300">Wali Kelas</label>
        <select name="homeroom_teacher_id" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100">
            <option value="">-</option>
            <?php foreach ($teachers as $t): ?>
            <option value="<?php echo (int)$t['id']; ?>"><?php echo htmlspecialchars($t['name']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button class="rounded-md bg-blue-600 hover:bg-blue-700 text-white px-3 py-2 w-full sm:w-auto">Tambah Kelas</button>
</form>

<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md">
    <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 font-semibold flex flex-wrap items-center justify-between gap-2 text-slate-900 dark:text-slate-100">
        <div class="flex items-center gap-4">
            <span>Daftar Kelas (<?php echo $totalClasses; ?>)</span>
            <?php if ($totalClasses > 0): ?>
            <span class="text-sm font-normal text-slate-500 hidden sm:inline">
                Menampilkan <?php echo $offset + 1; ?>–<?php echo min($offset + $perPage, $totalClasses); ?> dari <?php echo $totalClasses; ?>
            </span>
            <?php endif; ?>
        </div>
        <form method="get" class="flex items-center gap-2 font-normal">
            <label class="text-sm text-slate-600 dark:text-slate-400">Filter Tingkat:</label>
            <select name="grade" onchange="this.form.submit()" class="border border-slate-300 dark:border-slate-600 rounded-md px-2.5 py-1 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-xs focus:ring-1 focus:ring-blue-500 outline-none">
                <option value="">Semua Tingkat</option>
                <option value="VII" <?php echo ($selectedGrade === 'VII') ? 'selected' : ''; ?>>Kelas VII</option>
                <option value="VIII" <?php echo ($selectedGrade === 'VIII') ? 'selected' : ''; ?>>Kelas VIII</option>
                <option value="IX" <?php echo ($selectedGrade === 'IX') ? 'selected' : ''; ?>>Kelas IX</option>
            </select>
        </form>
    </div>
    <div class="overflow-x-auto">
    <table class="w-full">
        <thead>
            <tr class="text-left border-b border-slate-200 dark:border-slate-700">
                <th class="px-3 py-2 text-slate-900 dark:text-slate-100">Kelas</th>
                <th class="px-3 py-2 text-slate-900 dark:text-slate-100">Wali Kelas</th>
                <th class="px-3 py-2 text-slate-900 dark:text-slate-100">Aksi</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($classes)): ?>
            <tr>
                <td colspan="3" class="px-3 py-8 text-center text-slate-500">Tidak ada kelas.</td>
            </tr>
        <?php endif; ?>
        <?php foreach ($classes as $c): ?>
            <tr class="border-b border-slate-200 dark:border-slate-700">
                <td class="px-3 py-2 text-slate-900 dark:text-slate-100"><?php echo htmlspecialchars($c['name']); ?></td>
                <td class="px-3 py-2 text-slate-900 dark:text-slate-100"><?php echo htmlspecialchars($c['wali'] ?? '-'); ?></td>
                <td class="px-3 py-2">
                    <div class="flex gap-2">
                        <button onclick="editClass(<?php echo htmlspecialchars(json_encode($c)); ?>)" 
                                class="px-2 py-1 text-xs bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-200 rounded hover:bg-blue-200 dark:hover:bg-blue-800">Ubah</button>
                        <form method="post" data-confirm="Hapus kelas <?php echo htmlspecialchars($c['name']); ?>?" class="inline">
                            <?php echo CSRFProtection::tokenField(); ?>
                            <input type="hidden" name="action" value="delete" />
                            <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>" />
                            <button class="px-2 py-1 text-xs bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-200 rounded hover:bg-red-200 dark:hover:bg-red-800">Hapus</button>
                        </form>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-3">
        <div class="text-sm text-slate-600 dark:text-slate-400">
            Halaman <?php echo $currentPage; ?> dari <?php echo $totalPages; ?>
        </div>
        <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
            <?php if ($currentPage > 1): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($currentPage - 1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-700">← Sebelumnya</a>
            <?php else: ?>
            <span class="px-3 py-1.5 rounded border border-slate-200 dark:border-slate-700 text-sm text-slate-400 cursor-not-allowed">← Sebelumnya</span>
            <?php endif; ?>

            <?php
            $windowStart = max(1, $currentPage - 2);
            $windowEnd = min($totalPages, $currentPage + 2);
            if ($windowStart > 1): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl(1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-700">1</a>
            <?php if ($windowStart > 2): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
            <?php endif; ?>

            <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
            <?php if ($p === $currentPage): ?>
            <span class="px-3 py-1.5 rounded bg-blue-600 text-white text-sm font-medium"><?php echo $p; ?></span>
            <?php else: ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($p)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-700"><?php echo $p; ?></a>
            <?php endif; ?>
            <?php endfor; ?>

            <?php if ($windowEnd < $totalPages): ?>
            <?php if ($windowEnd < $totalPages - 1): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($totalPages)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-700"><?php echo $totalPages; ?></a>
            <?php endif; ?>

            <?php if ($currentPage < $totalPages): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($currentPage + 1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-700">Berikutnya →</a>
            <?php else: ?>
            <span class="px-3 py-1.5 rounded border border-slate-200 dark:border-slate-700 text-sm text-slate-400 cursor-not-allowed">Berikutnya →</span>
            <?php endif; ?>
        </nav>
    </div>
    <?php endif; ?>
</div>

<!-- Edit Modal -->
<div id="editModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg p-6 w-full max-w-md">
            <h3 class="text-lg font-semibold mb-4">Ubah Kelas</h3>
            <form method="post" id="editForm">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" value="update" />
                <input type="hidden" name="id" id="editId" />
                <div class="grid gap-3">
                    <div>
                        <label class="text-sm">Nama Kelas</label>
                        <input name="name" id="editName" class="border rounded-md px-3 py-1.5 w-full" required />
                    </div>
                    <div>
                        <label class="text-sm">Wali Kelas</label>
                        <select name="homeroom_teacher_id" id="editTeacher" class="border rounded-md px-3 py-1.5 w-full">
                            <option value="">-</option>
                            <?php foreach ($teachers as $t): ?>
                            <option value="<?php echo (int)$t['id']; ?>"><?php echo htmlspecialchars($t['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="flex gap-2 mt-4">
                    <button type="submit" class="px-3 py-2 bg-blue-600 text-white rounded">Simpan</button>
                    <button type="button" onclick="closeEditModal()" class="px-3 py-2 bg-gray-300 rounded">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editClass(classData) {
    document.getElementById('editId').value = classData.id;
    document.getElementById('editName').value = classData.name;
    document.getElementById('editTeacher').value = classData.homeroom_teacher_id || '';
    document.getElementById('editModal').classList.remove('hidden');
}

function closeEditModal() {
    document.getElementById('editModal').classList.add('hidden');
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';


