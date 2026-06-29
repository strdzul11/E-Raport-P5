<?php
require __DIR__ . '/../../config/config.php';
requireRole(['guru']);
require_once __DIR__ . '/../../config/academic.php';

$title = t('input_attendance');
$classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

$period = resolveViewPeriod(
    $pdo,
    (int)($_REQUEST['view_year'] ?? 0),
    (int)($_REQUEST['view_sem'] ?? 0)
);
if (!$period) {
    requireActiveAcademicPeriod($pdo, route('pages/guru/dashboard.php'));
}
$viewYearId = $period['year_id'];
$viewSemId = $period['sem_id'];

// Get classes assigned to this teacher (as homeroom teacher or subject teacher)
$classes = $pdo->prepare('SELECT DISTINCT c.id, c.name FROM kelas c LEFT JOIN penugasan_guru ta ON ta.class_id=c.id AND ta.teacher_id=? WHERE c.homeroom_teacher_id = ? OR ta.teacher_id IS NOT NULL ORDER BY c.name');
$classes->execute([$_SESSION['user']['id'], $_SESSION['user']['id']]);
$myClasses = $classes->fetchAll();

// Validate class access
$allowedClassIds = array_map('intval', array_column($myClasses, 'id'));
$reqClassId = $_SERVER['REQUEST_METHOD'] === 'POST' ? (int)($_POST['class_id'] ?? 0) : $classId;
if ($reqClassId && !in_array($reqClassId, $allowedClassIds, true)) {
    $_SESSION['flash_error'] = 'Akses ditolak: Anda tidak mengampu kelas ini.';
    header('Location: ' . route('pages/guru/attendance.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $classId = (int)($_POST['class_id'] ?? 0);
    $date = $_POST['date'] ?? date('Y-m-d');
    $statuses = $_POST['status'] ?? [];
    $saveYearId = (int)($_POST['view_year'] ?? $viewYearId);
    $saveSemId = (int)($_POST['view_sem'] ?? $viewSemId);

    if (!validateAcademicPeriod($pdo, $saveYearId, $saveSemId)) {
        $_SESSION['flash_error'] = 'Periode akademik tidak valid.';
        header('Location: ' . route('pages/guru/attendance.php'));
        exit;
    }

    $stmt = $pdo->prepare('INSERT INTO kehadiran(student_id, class_id, date, status, teacher_id, academic_year_id, semester_id) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status = VALUES(status), teacher_id = VALUES(teacher_id), academic_year_id = VALUES(academic_year_id), semester_id = VALUES(semester_id)');

    try {
        $pdo->beginTransaction();
        foreach ($statuses as $studentId => $status) {
            $status = in_array($status, ['hadir','izin','sakit','alfa'], true) ? $status : 'hadir';
            $stmt->execute([(int)$studentId, $classId, $date, $status, $_SESSION['user']['id'], $saveYearId, $saveSemId]);
        }
        $pdo->commit();
        $_SESSION['flash_success'] = 'Kehadiran berhasil disimpan.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_error'] = 'Gagal menyimpan kehadiran. Coba lagi.';
    }

    $qs = http_build_query([
        'class_id' => $classId,
        'date' => $date,
        'view_year' => $saveYearId,
        'view_sem' => $saveSemId,
    ]);
    header('Location: ' . route('pages/guru/attendance.php?' . $qs));
    exit;
}

$students = [];
if ($classId) {
    $stmt = $pdo->prepare('SELECT s.id, s.name FROM siswa s WHERE s.class_id = ? ORDER BY s.name');
    $stmt->execute([$classId]);
    $students = $stmt->fetchAll();
}

$years = $pdo->query('SELECT id, name FROM tahun_akademik ORDER BY name DESC')->fetchAll();

$attMap = [];
if ($classId) {
    $stmt = $pdo->prepare('SELECT student_id, status FROM kehadiran WHERE class_id = ? AND date = ? AND academic_year_id=? AND semester_id=?');
    $stmt->execute([$classId, $date, $viewYearId, $viewSemId]);
    foreach ($stmt->fetchAll() as $row) {
        $attMap[(int)$row['student_id']] = $row['status'];
    }
}

$flash = consumeFlash();

ob_start();
?>
<div class="mb-5">
    <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white"><?php echo t('input_attendance'); ?></h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Pilih kelas dan tanggal untuk mencatat kehadiran siswa.</p>
</div>

<?php if ($flash): ?>
<div class="mb-4 rounded-lg px-4 py-3 text-sm border <?php echo $flash['type'] === 'success' ? 'bg-green-50 dark:bg-green-900/30 text-green-800 dark:text-green-300 border-green-200 dark:border-green-800' : 'bg-red-50 dark:bg-red-900/30 text-red-800 dark:text-red-300 border-red-200 dark:border-red-800'; ?>">
    <?php echo htmlspecialchars($flash['message']); ?>
</div>
<?php endif; ?>

<?php if (!$period['is_active_period']): ?>
<div class="mb-4 rounded-lg px-4 py-3 text-sm bg-amber-50 dark:bg-amber-900/30 text-amber-900 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
    Menampilkan periode <strong><?php echo htmlspecialchars($period['year_name'] . ' — ' . $period['sem_name']); ?></strong> (bukan periode aktif). Kehadiran disimpan ke periode yang ditampilkan.
</div>
<?php endif; ?>

<form method="get" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm grid gap-4 sm:grid-cols-4 items-end mb-6">
	<div>
		<label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-2">Kelas</label>
		<select name="class_id" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500" onchange="this.form.submit()">
			<option value="">Pilih kelas</option>
			<?php foreach ($myClasses as $c): ?>
			<option value="<?php echo (int)$c['id']; ?>" <?php echo $classId===$c['id']?'selected':''; ?>><?php echo htmlspecialchars($c['name']); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div>
		<label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-2">Tanggal</label>
		<input type="date" name="date" value="<?php echo htmlspecialchars($date); ?>" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500" />
	</div>
	<div>
		<label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-2"><?php echo t('view_year_semester'); ?></label>
		<div class="flex gap-2">
			<select name="view_year" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-1/2 text-sm dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500">
				<?php foreach ($years as $y): ?>
				<option value="<?php echo (int)$y['id']; ?>" <?php echo $viewYearId===(int)$y['id']?'selected':''; ?>><?php echo htmlspecialchars($y['name']); ?></option>
				<?php endforeach; ?>
			</select>
			<?php $sems = $pdo->prepare('SELECT id, name FROM semester WHERE academic_year_id=?'); $sems->execute([$viewYearId]); $sems = $sems->fetchAll(); ?>
			<select name="view_sem" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-1/2 text-sm dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500">
				<?php foreach ($sems as $sm): ?>
				<option value="<?php echo (int)$sm['id']; ?>" <?php echo $viewSemId===(int)$sm['id']?'selected':''; ?>><?php echo htmlspecialchars($sm['name']); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
	</div>
	<div>
		<button class="rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-medium px-4 py-2 text-sm w-full transition-colors shadow-sm">Tampilkan</button>
	</div>
</form>

<?php if ($classId && $students): ?>
<form method="post" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-sm">
	<input type="hidden" name="class_id" value="<?php echo (int)$classId; ?>" />
	<input type="hidden" name="date" value="<?php echo htmlspecialchars($date); ?>" />
	<input type="hidden" name="view_year" value="<?php echo (int)$viewYearId; ?>" />
	<input type="hidden" name="view_sem" value="<?php echo (int)$viewSemId; ?>" />
	
	<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
		<?php foreach ($students as $s): $sid=(int)$s['id']; $sel=$attMap[$sid]??'hadir'; ?>
			<div class="flex items-center justify-between p-3.5 border border-slate-100 dark:border-slate-800/60 rounded-lg bg-slate-50/50 dark:bg-slate-900/40 hover:border-slate-200 dark:hover:border-slate-700 transition-colors">
				<span class="font-medium text-slate-800 dark:text-slate-200 text-sm"><?php echo htmlspecialchars($s['name']); ?></span>
				<div>
					<select name="status[<?php echo $sid; ?>]" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-850 rounded-lg px-3 py-1.5 text-sm dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500">
						<?php foreach (['hadir','izin','sakit','alfa'] as $st): ?>
						<option value="<?php echo $st; ?>" <?php echo $sel===$st?'selected':''; ?>><?php echo t($st); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
	
	<div class="mt-6 flex justify-end">
		<button class="rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-medium px-5 py-2.5 text-sm transition-colors shadow-sm">
			Simpan Kehadiran
		</button>
	</div>
</form>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
