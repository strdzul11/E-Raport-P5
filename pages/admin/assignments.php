<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('pages/admin/assignments.php');
    if (($_POST['action'] ?? '') === 'add') {
        $teacher = (int)($_POST['teacher_id'] ?? 0);
        $class = (int)($_POST['class_id'] ?? 0);
        $subject = (int)($_POST['subject_id'] ?? 0);
        if ($teacher && $class && $subject) {
            $stmt = $pdo->prepare('INSERT IGNORE INTO penugasan_guru(teacher_id, class_id, subject_id) VALUES (?,?,?)');
            $stmt->execute([$teacher, $class, $subject]);
            $_SESSION['flash_success'] = t('assignment_added');
        }
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            $pdo->prepare('DELETE FROM penugasan_guru WHERE id=?')->execute([$id]);
            $_SESSION['flash_success'] = t('assignment_deleted');
        }
    }
    header('Location: ' . route('pages/admin/assignments.php'));
    exit;
}

$teachers = $pdo->query("SELECT id, name FROM pengguna WHERE role='guru' ORDER BY name")->fetchAll();
$classes = $pdo->query('SELECT id, name FROM kelas ORDER BY name')->fetchAll();
$subjects = $pdo->query('SELECT id, name FROM mata_pelajaran ORDER BY name')->fetchAll();

$perPage = 10;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$totalRows = (int) $pdo->query('SELECT COUNT(*) FROM penugasan_guru')->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $perPage;

$rowsStmt = $pdo->prepare('
    SELECT ta.id, u.name AS teacher, c.name AS class, s.name AS subject
    FROM penugasan_guru ta
    JOIN pengguna u ON u.id = ta.teacher_id
    JOIN kelas c ON c.id = ta.class_id
    JOIN mata_pelajaran s ON s.id = ta.subject_id
    ORDER BY u.name, c.name, s.name
    LIMIT ? OFFSET ?
');
$rowsStmt->bindValue(1, $perPage, PDO::PARAM_INT);
$rowsStmt->bindValue(2, $offset, PDO::PARAM_INT);
$rowsStmt->execute();
$rows = $rowsStmt->fetchAll();

$buildPageUrl = static function (int $page): string {
    if ($page <= 1) {
        return route('pages/admin/assignments.php');
    }

    return route('pages/admin/assignments.php') . '?' . http_build_query(['page' => $page]);
};

$title = t('assignments');
ob_start();
?>
<h1 class="text-xl font-semibold mb-4"><?php echo t('teacher_class_subject_assignment'); ?></h1>

<form method="post" class="bg-white/80 dark:bg-slate-900/60 backdrop-blur border rounded-xl p-4 grid sm:grid-cols-4 gap-2">
	<?php echo CSRFProtection::tokenField(); ?>
	<input type="hidden" name="action" value="add" />
	<select name="teacher_id" class="border rounded-md px-3 py-2" required>
		<option value="">Guru</option>
		<?php foreach ($teachers as $t): ?>
		<option value="<?php echo (int)$t['id']; ?>"><?php echo htmlspecialchars($t['name']); ?></option>
		<?php endforeach; ?>
	</select>
	<select name="class_id" class="border rounded-md px-3 py-2" required>
		<option value="">Kelas</option>
		<?php foreach ($classes as $c): ?>
		<option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
		<?php endforeach; ?>
	</select>
	<select name="subject_id" class="border rounded-md px-3 py-2" required>
		<option value="">Mata Pelajaran</option>
		<?php foreach ($subjects as $s): ?>
		<option value="<?php echo (int)$s['id']; ?>"><?php echo htmlspecialchars($s['name']); ?></option>
		<?php endforeach; ?>
	</select>
	<button class="px-3 py-2 rounded-md bg-primary text-white">Tambah</button>
</form>

<div class="mt-4 bg-white/80 dark:bg-slate-900/60 backdrop-blur border border-slate-200 dark:border-slate-800 rounded-xl">
	<div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 font-semibold flex flex-wrap items-center justify-between gap-2">
		<span>Daftar Penugasan (<?php echo $totalRows; ?>)</span>
		<?php if ($totalRows > 0): ?>
		<span class="text-sm font-normal text-slate-500">
			Menampilkan <?php echo $offset + 1; ?>–<?php echo min($offset + $perPage, $totalRows); ?> dari <?php echo $totalRows; ?>
		</span>
		<?php endif; ?>
	</div>
	<div class="overflow-x-auto">
	<table class="w-full text-sm">
		<thead>
			<tr class="text-left border-b border-slate-200 dark:border-slate-800">
				<th class="px-3 py-2">Guru</th>
				<th class="px-3 py-2">Kelas</th>
				<th class="px-3 py-2">Mata Pelajaran</th>
				<th class="px-3 py-2"></th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($rows)): ?>
			<tr>
				<td colspan="4" class="px-3 py-8 text-center text-slate-500">Belum ada penugasan.</td>
			</tr>
			<?php endif; ?>
			<?php foreach ($rows as $r): ?>
			<tr class="border-b border-slate-200 dark:border-slate-800">
				<td class="px-3 py-2"><?php echo htmlspecialchars($r['teacher']); ?></td>
				<td class="px-3 py-2"><?php echo htmlspecialchars($r['class']); ?></td>
				<td class="px-3 py-2"><?php echo htmlspecialchars($r['subject']); ?></td>
				<td class="px-3 py-2 text-right">
					<form method="post" data-confirm="Hapus penugasan ini?">
						<?php echo CSRFProtection::tokenField(); ?>
						<input type="hidden" name="action" value="delete" />
						<input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>" />
						<button class="px-3 py-1.5 rounded-md border">Hapus</button>
					</form>
				</td>
			</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	</div>

	<?php if ($totalPages > 1): ?>
	<div class="px-4 py-3 border-t border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
		<div class="text-sm text-slate-600 dark:text-slate-400">
			Halaman <?php echo $currentPage; ?> dari <?php echo $totalPages; ?>
		</div>
		<nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
			<?php if ($currentPage > 1): ?>
			<a href="<?php echo htmlspecialchars($buildPageUrl($currentPage - 1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">← Sebelumnya</a>
			<?php else: ?>
			<span class="px-3 py-1.5 rounded border border-slate-200 dark:border-slate-700 text-sm text-slate-400 cursor-not-allowed">← Sebelumnya</span>
			<?php endif; ?>

			<?php
			$windowStart = max(1, $currentPage - 2);
			$windowEnd = min($totalPages, $currentPage + 2);
			if ($windowStart > 1): ?>
			<a href="<?php echo htmlspecialchars($buildPageUrl(1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">1</a>
			<?php if ($windowStart > 2): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
			<?php endif; ?>

			<?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
			<?php if ($p === $currentPage): ?>
			<span class="px-3 py-1.5 rounded bg-blue-600 text-white text-sm font-medium"><?php echo $p; ?></span>
			<?php else: ?>
			<a href="<?php echo htmlspecialchars($buildPageUrl($p)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><?php echo $p; ?></a>
			<?php endif; ?>
			<?php endfor; ?>

			<?php if ($windowEnd < $totalPages): ?>
			<?php if ($windowEnd < $totalPages - 1): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
			<a href="<?php echo htmlspecialchars($buildPageUrl($totalPages)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><?php echo $totalPages; ?></a>
			<?php endif; ?>

			<?php if ($currentPage < $totalPages): ?>
			<a href="<?php echo htmlspecialchars($buildPageUrl($currentPage + 1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">Berikutnya →</a>
			<?php else: ?>
			<span class="px-3 py-1.5 rounded border border-slate-200 dark:border-slate-700 text-sm text-slate-400 cursor-not-allowed">Berikutnya →</span>
			<?php endif; ?>
		</nav>
	</div>
	<?php endif; ?>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';


