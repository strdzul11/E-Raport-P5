<?php
require __DIR__ . '/../../config/academic.php';
requireRole(['admin']);

$activeYear = getActiveAcademicYear($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('pages/admin/promotions.php');
}

// Snapshot enrollments for the active year
if (isset($_POST['action']) && $_POST['action'] === 'snapshot') {
    if ($activeYear) {
        // Insert or update enrollments for all students
        $rows = $pdo->query('SELECT id, class_id FROM siswa')->fetchAll();
        $stmt = $pdo->prepare('INSERT INTO pendaftaran(academic_year_id, student_id, class_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE class_id=VALUES(class_id)');
        foreach ($rows as $r) {
            if ($r['class_id']) {
                $stmt->execute([(int)$activeYear['id'], (int)$r['id'], (int)$r['class_id']]);
            }
        }
    }
    header('Location: ' . route('pages/admin/promotions.php'));
    exit;
}

// Promote all students in selected class to target class
if (isset($_POST['action']) && $_POST['action'] === 'promote') {
    $from = (int)($_POST['from_class'] ?? 0);
    $to = (int)($_POST['to_class'] ?? 0);
    if ($from && $to && $from !== $to) {
        $stmt = $pdo->prepare('UPDATE siswa SET class_id = ? WHERE class_id = ?');
        $stmt->execute([$to, $from]);
    }
    header('Location: ' . route('pages/admin/promotions.php'));
    exit;
}

$classes = $pdo->query('SELECT id, name FROM kelas ORDER BY name')->fetchAll();
$years = $pdo->query('SELECT id, name FROM tahun_akademik ORDER BY name DESC')->fetchAll();

$title = 'Kenaikan & Arsip';
ob_start();
?>
<h1 class="text-xl font-semibold mb-4">Kenaikan & Arsip</h1>

<div class="grid lg:grid-cols-2 gap-6">
	<div class="rounded-xl border border-slate-200/80 dark:border-slate-800 bg-white/80 dark:bg-slate-900/60 backdrop-blur">
		<div class="px-4 py-3 border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between">
			<div class="font-semibold">Snapshot Pendaftaran (Arsip per Tahun)</div>
		</div>
		<div class="p-4">
			<p class="text-sm text-slate-600 dark:text-slate-300 mb-3">Simpan pemetaan siswa-kelas saat ini ke tahun ajaran aktif sebagai arsip historis.</p>
			<form method="post">
				<?php echo CSRFProtection::tokenField(); ?>
				<input type="hidden" name="action" value="snapshot" />
				<button class="px-3 py-2 rounded-md bg-primary text-white">Buat/Perbarui Snapshot untuk <?php echo htmlspecialchars($activeYear['name'] ?? '-'); ?></button>
			</form>
		</div>
	</div>
	<div class="rounded-xl border border-slate-200/80 dark:border-slate-800 bg-white/80 dark:bg-slate-900/60 backdrop-blur">
		<div class="px-4 py-3 border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between">
			<div class="font-semibold">Naikkan Siswa</div>
		</div>
		<div class="p-4">
			<form method="post" class="grid sm:grid-cols-3 gap-2">
				<?php echo CSRFProtection::tokenField(); ?>
				<input type="hidden" name="action" value="promote" />
				<select name="from_class" class="border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-md px-3 py-2" required>
					<option value="">Dari kelas</option>
					<?php foreach ($classes as $c): ?>
					<option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="to_class" class="border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-md px-3 py-2" required>
					<option value="">Ke kelas</option>
					<?php foreach ($classes as $c): ?>
					<option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
					<?php endforeach; ?>
				</select>
				<button class="px-3 py-2 rounded-md border">Naikkan</button>
			</form>
		</div>
	</div>
</div>

<div class="mt-6 rounded-xl border border-slate-200/80 dark:border-slate-800 bg-white/80 dark:bg-slate-900/60 backdrop-blur">
	<div class="px-4 py-3 border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between">
		<div class="font-semibold">Penampil Arsip</div>
	</div>
	<div class="p-4">
		<form method="get" class="mb-3">
			<select name="year_id" class="border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-md px-3 py-2">
				<?php foreach ($years as $y): ?>
				<option value="<?php echo (int)$y['id']; ?>" <?php echo ((int)($_GET['year_id'] ?? 0))===$y['id']?'selected':''; ?>><?php echo htmlspecialchars($y['name']); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="px-3 py-2 rounded-md border">Tampilkan</button>
		</form>
		<?php 
		$yearId = (int)($_GET['year_id'] ?? 0);
		if ($yearId) {
			$q = $pdo->prepare('SELECT e.student_id, s.name AS student, c.name AS class FROM pendaftaran e JOIN siswa s ON s.id=e.student_id JOIN kelas c ON c.id=e.class_id WHERE e.academic_year_id=? ORDER BY c.name, s.name');
			$q->execute([$yearId]);
			$rows = $q->fetchAll();
			if ($rows): ?>
			<table class="w-full text-sm">
				<thead>
					<tr class="text-left border-b">
						<th class="px-3 py-2">Siswa</th>
						<th class="px-3 py-2">Kelas</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($rows as $r): ?>
					<tr class="border-b">
						<td class="px-3 py-2"><?php echo htmlspecialchars($r['student']); ?></td>
						<td class="px-3 py-2"><?php echo htmlspecialchars($r['class']); ?></td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php else: ?>
			<div class="text-sm text-slate-500">Tidak ada data untuk tahun yang dipilih.</div>
			<?php endif; } ?>
	</div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';


