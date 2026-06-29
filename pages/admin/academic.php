<?php
require __DIR__ . '/../../config/academic.php';
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('pages/admin/academic.php');
}

// Create year
if (isset($_POST['action']) && $_POST['action'] === 'create_year') {
    $name = trim($_POST['name'] ?? '');
    if ($name) {
        // Check if year already exists
        $checkStmt = $pdo->prepare('SELECT id FROM tahun_akademik WHERE name = ?');
        $checkStmt->execute([$name]);
        if (!$checkStmt->fetch()) {
            $stmt = $pdo->prepare('INSERT INTO tahun_akademik(name) VALUES (?)');
            $stmt->execute([$name]);
        }
    }
    header('Location: ' . route('pages/admin/academic.php'));
    exit;
}

// Set active year
if (isset($_POST['action']) && $_POST['action'] === 'set_active_year') {
    setActiveAcademicYear($pdo, (int)$_POST['id']);
    header('Location: ' . route('pages/admin/academic.php'));
    exit;
}

// Create semester under year
if (isset($_POST['action']) && $_POST['action'] === 'create_sem') {
    $yearId = (int)($_POST['year_id'] ?? 0);
    $name = $_POST['name'] === 'Genap' ? 'Genap' : 'Ganjil';
    if ($yearId) {
        // Check if semester already exists for this year
        $checkStmt = $pdo->prepare('SELECT id FROM semester WHERE academic_year_id = ? AND name = ?');
        $checkStmt->execute([$yearId, $name]);
        if (!$checkStmt->fetch()) {
            $stmt = $pdo->prepare('INSERT INTO semester(academic_year_id, name) VALUES (?, ?)');
            $stmt->execute([$yearId, $name]);
        }
    }
    header('Location: ' . route('pages/admin/academic.php'));
    exit;
}

// Set active semester
if (isset($_POST['action']) && $_POST['action'] === 'set_active_sem') {
    try {
        setActiveSemester($pdo, (int)$_POST['id']);
        $_SESSION['flash_success'] = t('semester_active_updated');
    } catch (InvalidArgumentException $e) {
        $_SESSION['flash_error'] = $e->getMessage();
    }
    header('Location: ' . route('pages/admin/academic.php'));
    exit;
}

// Years Pagination
$currentPageYear = isset($_GET['page_year']) ? max(1, (int)$_GET['page_year']) : 1;
$perPageYear = 5;
$totalYears = (int) $pdo->query('SELECT COUNT(*) FROM tahun_akademik')->fetchColumn();
$totalPagesYear = max(1, (int) ceil($totalYears / $perPageYear));
$currentPageYear = min($currentPageYear, $totalPagesYear);
$offsetYear = ($currentPageYear - 1) * $perPageYear;

$yearsStmt = $pdo->prepare('
    SELECT id, name, is_active 
    FROM tahun_akademik 
    ORDER BY name DESC 
    LIMIT ? OFFSET ?
');
$yearsStmt->bindValue(1, $perPageYear, PDO::PARAM_INT);
$yearsStmt->bindValue(2, $offsetYear, PDO::PARAM_INT);
$yearsStmt->execute();
$years = $yearsStmt->fetchAll();

// Semesters Pagination
$currentPageSem = isset($_GET['page_sem']) ? max(1, (int)$_GET['page_sem']) : 1;
$perPageSem = 5;
$totalSems = (int) $pdo->query('SELECT COUNT(*) FROM semester')->fetchColumn();
$totalPagesSem = max(1, (int) ceil($totalSems / $perPageSem));
$currentPageSem = min($currentPageSem, $totalPagesSem);
$offsetSem = ($currentPageSem - 1) * $perPageSem;

$semsStmt = $pdo->prepare('
    SELECT s.id, s.name, s.is_active, y.name AS year_name 
    FROM semester s 
    JOIN tahun_akademik y ON y.id = s.academic_year_id 
    ORDER BY y.name DESC, s.name ASC 
    LIMIT ? OFFSET ?
');
$semsStmt->bindValue(1, $perPageSem, PDO::PARAM_INT);
$semsStmt->bindValue(2, $offsetSem, PDO::PARAM_INT);
$semsStmt->execute();
$sems = $semsStmt->fetchAll();

$buildPageYearUrl = static function (int $page) use ($currentPageSem): string {
    return route('pages/admin/academic.php') . '?' . http_build_query([
        'page_year' => $page,
        'page_sem' => $currentPageSem
    ]);
};

$buildPageSemUrl = static function (int $page) use ($currentPageYear): string {
    return route('pages/admin/academic.php') . '?' . http_build_query([
        'page_year' => $currentPageYear,
        'page_sem' => $page
    ]);
};

$title = t('academic_management');

ob_start();
?>
<h1 class="text-xl font-semibold mb-4"><?php echo t('academic_structure'); ?></h1>

<div class="grid lg:grid-cols-2 gap-6">
	<div class="rounded-xl border border-slate-200/80 dark:border-slate-800 bg-white/80 dark:bg-slate-900/60 backdrop-blur">
		<div class="px-4 py-3 border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between">
			<div class="font-semibold"><?php echo t('academic_years'); ?></div>
		</div>
		<div class="p-4 grid gap-4">
			<form method="post" class="grid gap-2">
				<?php echo CSRFProtection::tokenField(); ?>
				<input type="hidden" name="action" value="create_year" />
				<label class="text-sm"><?php echo t('new_year'); ?></label>
				<div class="flex gap-2">
					<input name="name" class="border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-md px-3 py-2 flex-1" placeholder="2025/2026" required />
					<button class="px-3 py-2 rounded-md bg-primary text-white"><?php echo t('add'); ?></button>
				</div>
			</form>
			<div class="border-t border-slate-200/80 dark:border-slate-800 pt-3 grid gap-2">
				<?php if (empty($years)): ?>
				<div class="text-sm text-slate-500 text-center py-4">Belum ada data tahun ajaran.</div>
				<?php endif; ?>
				<?php foreach ($years as $y): ?>
				<div class="flex items-center justify-between rounded-md px-3 py-2 <?php echo $y['is_active']? 'bg-blue-50 dark:bg-blue-900/20' : 'bg-slate-50 dark:bg-slate-800/40'; ?>">
					<div>
						<div class="font-medium text-slate-900 dark:text-slate-100"><?php echo htmlspecialchars($y['name']); ?></div>
						<div class="text-xs text-slate-500"><?php echo $y['is_active']? t('active') : t('inactive'); ?></div>
					</div>
					<form method="post">
						<?php echo CSRFProtection::tokenField(); ?>
						<input type="hidden" name="action" value="set_active_year" />
						<input type="hidden" name="id" value="<?php echo (int)$y['id']; ?>" />
						<button class="px-3 py-1.5 rounded-md border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-sm <?php echo $y['is_active']? 'opacity-50 cursor-not-allowed text-slate-400' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700'; ?>" <?php echo $y['is_active']? 'disabled' : ''; ?>><?php echo t('set_active'); ?></button>
					</form>
				</div>
				<?php endforeach; ?>
			</div>

			<?php if ($totalPagesYear > 1): ?>
			<div class="flex items-center justify-between border-t border-slate-200/80 dark:border-slate-800 pt-3 text-xs text-slate-500">
				<span>Hal <?php echo $currentPageYear; ?> dari <?php echo $totalPagesYear; ?></span>
				<div class="flex gap-1">
					<?php if ($currentPageYear > 1): ?>
					<a href="<?php echo htmlspecialchars($buildPageYearUrl($currentPageYear - 1)); ?>" class="px-2 py-1 border rounded hover:bg-slate-50 dark:hover:bg-slate-700">←</a>
					<?php else: ?>
					<span class="px-2 py-1 border rounded text-slate-300 cursor-not-allowed">←</span>
					<?php endif; ?>

					<?php if ($currentPageYear < $totalPagesYear): ?>
					<a href="<?php echo htmlspecialchars($buildPageYearUrl($currentPageYear + 1)); ?>" class="px-2 py-1 border rounded hover:bg-slate-50 dark:hover:bg-slate-700">→</a>
					<?php else: ?>
					<span class="px-2 py-1 border rounded text-slate-300 cursor-not-allowed">→</span>
					<?php endif; ?>
				</div>
			</div>
			<?php endif; ?>
		</div>
	</div>
	<div class="rounded-xl border border-slate-200/80 dark:border-slate-800 bg-white/80 dark:bg-slate-900/60 backdrop-blur">
		<div class="px-4 py-3 border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between">
			<div class="font-semibold"><?php echo t('semester'); ?></div>
		</div>
		<div class="p-4 grid gap-4">
			<form method="post" class="grid gap-2">
				<?php echo CSRFProtection::tokenField(); ?>
				<input type="hidden" name="action" value="create_sem" />
				<label class="text-sm"><?php echo t('add_semester_to_year'); ?></label>
				<div class="grid sm:grid-cols-3 gap-2">
					<select name="year_id" class="border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-md px-3 py-2">
						<?php foreach ($years as $y): ?>
						<option value="<?php echo (int)$y['id']; ?>"><?php echo htmlspecialchars($y['name']); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="name" class="border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-md px-3 py-2">
						<option>Ganjil</option>
						<option>Genap</option>
					</select>
					<button class="px-3 py-2 rounded-md bg-primary text-white"><?php echo t('add'); ?></button>
				</div>
			</form>
			<div class="border-t border-slate-200/80 dark:border-slate-800 pt-3 grid gap-2">
				<?php if (empty($sems)): ?>
				<div class="text-sm text-slate-500 text-center py-4">Belum ada data semester.</div>
				<?php endif; ?>
				<?php foreach ($sems as $s): ?>
				<div class="flex items-center justify-between rounded-md px-3 py-2 <?php echo $s['is_active']? 'bg-blue-50 dark:bg-blue-900/20' : 'bg-slate-50 dark:bg-slate-800/40'; ?>">
					<div>
						<div class="font-medium text-slate-900 dark:text-slate-100"><?php echo htmlspecialchars($s['year_name'] . ' - ' . $s['name']); ?></div>
						<div class="text-xs text-slate-500"><?php echo $s['is_active']? t('active') : t('inactive'); ?></div>
					</div>
					<form method="post">
						<?php echo CSRFProtection::tokenField(); ?>
						<input type="hidden" name="action" value="set_active_sem" />
						<input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>" />
						<button class="px-3 py-1.5 rounded-md border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-sm <?php echo $s['is_active']? 'opacity-50 cursor-not-allowed text-slate-400' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700'; ?>" <?php echo $s['is_active']? 'disabled' : ''; ?>><?php echo t('set_active'); ?></button>
					</form>
				</div>
				<?php endforeach; ?>
			</div>

			<?php if ($totalPagesSem > 1): ?>
			<div class="flex items-center justify-between border-t border-slate-200/80 dark:border-slate-800 pt-3 text-xs text-slate-500">
				<span>Hal <?php echo $currentPageSem; ?> dari <?php echo $totalPagesSem; ?></span>
				<div class="flex gap-1">
					<?php if ($currentPageSem > 1): ?>
					<a href="<?php echo htmlspecialchars($buildPageSemUrl($currentPageSem - 1)); ?>" class="px-2 py-1 border rounded hover:bg-slate-50 dark:hover:bg-slate-700">←</a>
					<?php else: ?>
					<span class="px-2 py-1 border rounded text-slate-300 cursor-not-allowed">←</span>
					<?php endif; ?>

					<?php if ($currentPageSem < $totalPagesSem): ?>
					<a href="<?php echo htmlspecialchars($buildPageSemUrl($currentPageSem + 1)); ?>" class="px-2 py-1 border rounded hover:bg-slate-50 dark:hover:bg-slate-700">→</a>
					<?php else: ?>
					<span class="px-2 py-1 border rounded text-slate-300 cursor-not-allowed">→</span>
					<?php endif; ?>
				</div>
			</div>
			<?php endif; ?>
		</div>
	</div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';


