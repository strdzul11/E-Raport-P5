<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('pages/admin/subjects.php');
    if (($_POST['action'] ?? '') === 'create') {
        $name = trim($_POST['name'] ?? '');
        if ($name) {
            $pdo->prepare('INSERT INTO mata_pelajaran(name) VALUES (?)')->execute([$name]);
            $_SESSION['flash_success'] = t('add_subject');
        }
    } elseif (($_POST['action'] ?? '') === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $kkm = (int)($_POST['kkm'] ?? 70);
        $wuh = (int)($_POST['weight_uh'] ?? 30);
        $wpts = (int)($_POST['weight_pts'] ?? 30);
        $wpas = (int)($_POST['weight_pas'] ?? 40);
        if ($id) {
            $pdo->prepare('UPDATE mata_pelajaran SET kkm=?, weight_uh=?, weight_pts=?, weight_pas=? WHERE id=?')->execute([$kkm, $wuh, $wpts, $wpas, $id]);
            $_SESSION['flash_success'] = t('save');
        }
    }
    header('Location: ' . route('pages/admin/subjects.php'));
    exit;
}

$currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 10;
$totalSubjects = (int) $pdo->query('SELECT COUNT(*) FROM mata_pelajaran')->fetchColumn();
$totalPages = max(1, (int) ceil($totalSubjects / $perPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $perPage;

$subjectsStmt = $pdo->prepare('
    SELECT * FROM mata_pelajaran 
    ORDER BY name 
    LIMIT ? OFFSET ?
');
$subjectsStmt->bindValue(1, $perPage, PDO::PARAM_INT);
$subjectsStmt->bindValue(2, $offset, PDO::PARAM_INT);
$subjectsStmt->execute();
$subjects = $subjectsStmt->fetchAll();

$buildPageUrl = static function (int $page): string {
    if ($page <= 1) {
        return route('pages/admin/subjects.php');
    }
    return route('pages/admin/subjects.php') . '?' . http_build_query(['page' => $page]);
};

$title = t('subjects_kkm_weights');
ob_start();
?>
<h1 class="text-xl font-semibold mb-4"><?php echo t('subjects_kkm_weights'); ?></h1>

<form method="post" class="bg-white/80 dark:bg-slate-900/60 border rounded-xl p-4 mb-4 grid gap-2">
	<?php echo CSRFProtection::tokenField(); ?>
	<input type="hidden" name="action" value="create" />
	<label class="text-sm"><?php echo t('add_subject'); ?></label>
	<div class="flex gap-2">
		<input name="name" class="border rounded-md px-3 py-2" placeholder="<?php echo t('subject_name_placeholder'); ?>" required />
		<button class="px-3 py-2 rounded-md bg-primary text-white"><?php echo t('add'); ?></button>
	</div>
</form>

<div class="bg-white/80 dark:bg-slate-900/60 border rounded-xl overflow-hidden">
    <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 font-semibold flex flex-wrap items-center justify-between gap-2 text-slate-900 dark:text-slate-100">
        <span>Daftar Mata Pelajaran (<?php echo $totalSubjects; ?>)</span>
        <?php if ($totalSubjects > 0): ?>
        <span class="text-sm font-normal text-slate-500">
            Menampilkan <?php echo $offset + 1; ?>–<?php echo min($offset + $perPage, $totalSubjects); ?> dari <?php echo $totalSubjects; ?>
        </span>
        <?php endif; ?>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left border-b border-slate-200 dark:border-slate-700">
                    <th class="px-3 py-2 text-slate-900 dark:text-slate-100">Mata Pelajaran</th>
                    <th class="px-3 py-2 text-slate-900 dark:text-slate-100">KKM</th>
                    <th class="px-3 py-2 text-slate-900 dark:text-slate-100">UH %</th>
                    <th class="px-3 py-2 text-slate-900 dark:text-slate-100">PTS %</th>
                    <th class="px-3 py-2 text-slate-900 dark:text-slate-100">PAS %</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($subjects)): ?>
                <tr>
                    <td colspan="6" class="px-3 py-8 text-center text-slate-500">Tidak ada mata pelajaran.</td>
                </tr>
                <?php endif; ?>
                <?php foreach ($subjects as $s): ?>
                <tr class="border-b border-slate-200 dark:border-slate-700">
                    <form method="post">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="update" />
                        <input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>" />
                        <td class="px-3 py-2 font-medium text-slate-900 dark:text-slate-100"><?php echo htmlspecialchars($s['name']); ?></td>
                        <td class="px-3 py-2"><input name="kkm" type="number" min="0" max="100" value="<?php echo (int)$s['kkm']; ?>" class="border rounded-md px-2 py-1 w-20 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" /></td>
                        <td class="px-3 py-2"><input name="weight_uh" type="number" min="0" max="100" value="<?php echo (int)$s['weight_uh']; ?>" class="border rounded-md px-2 py-1 w-20 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" /></td>
                        <td class="px-3 py-2"><input name="weight_pts" type="number" min="0" max="100" value="<?php echo (int)$s['weight_pts']; ?>" class="border rounded-md px-2 py-1 w-20 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" /></td>
                        <td class="px-3 py-2"><input name="weight_pas" type="number" min="0" max="100" value="<?php echo (int)$s['weight_pas']; ?>" class="border rounded-md px-2 py-1 w-20 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" /></td>
                        <td class="px-3 py-2"><button class="px-3 py-1.5 rounded-md border border-slate-300 dark:border-slate-600 hover:bg-slate-50 dark:hover:bg-slate-850 dark:text-slate-200">Simpan</button></td>
                    </form>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-slate-800">
        <div class="text-sm text-slate-600 dark:text-slate-400">
            Halaman <?php echo $currentPage; ?> dari <?php echo $totalPages; ?>
        </div>
        <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
            <?php if ($currentPage > 1): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($currentPage - 1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-755">← Sebelumnya</a>
            <?php else: ?>
            <span class="px-3 py-1.5 rounded border border-slate-200 dark:border-slate-700 text-sm text-slate-400 cursor-not-allowed">← Sebelumnya</span>
            <?php endif; ?>

            <?php
            $windowStart = max(1, $currentPage - 2);
            $windowEnd = min($totalPages, $currentPage + 2);
            if ($windowStart > 1): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl(1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-755">1</a>
            <?php if ($windowStart > 2): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
            <?php endif; ?>

            <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
            <?php if ($p === $currentPage): ?>
            <span class="px-3 py-1.5 rounded bg-blue-600 text-white text-sm font-medium"><?php echo $p; ?></span>
            <?php else: ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($p)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-755"><?php echo $p; ?></a>
            <?php endif; ?>
            <?php endfor; ?>

            <?php if ($windowEnd < $totalPages): ?>
            <?php if ($windowEnd < $totalPages - 1): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($totalPages)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-755"><?php echo $totalPages; ?></a>
            <?php endif; ?>

            <?php if ($currentPage < $totalPages): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($currentPage + 1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-755">Berikutnya →</a>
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


