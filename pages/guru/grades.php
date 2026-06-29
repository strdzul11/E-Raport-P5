<?php
require __DIR__ . '/../../config/config.php';
requireRole(['guru']);
require_once __DIR__ . '/../../config/academic.php';

$title = t('input_grades');

$subjects = $pdo->prepare('SELECT id, name, kkm, weight_uh, weight_pts, weight_pas FROM mata_pelajaran ORDER BY name');
$subjects->execute();
$subjects = $subjects->fetchAll();

// Only classes where current teacher has an assignment OR is homeroom teacher, with fallback to all classes
$classesStmt = $pdo->prepare('
    SELECT DISTINCT c.id, c.name 
    FROM kelas c 
    LEFT JOIN penugasan_guru ta ON ta.class_id = c.id AND ta.teacher_id = ?
    WHERE c.homeroom_teacher_id = ? OR ta.teacher_id IS NOT NULL
    ORDER BY c.name
');
$classesStmt->execute([$_SESSION['user']['id'], $_SESSION['user']['id']]);
$classes = $classesStmt->fetchAll();

// If no classes found, show all classes as fallback
if (empty($classes)) {
    $classesStmt = $pdo->prepare('SELECT id, name FROM kelas ORDER BY name');
    $classesStmt->execute();
    $classes = $classesStmt->fetchAll();
}

$selectedClass = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$selectedSubject = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedClass = (int)($_POST['class_id'] ?? 0);
    $selectedSubject = (int)($_POST['subject_id'] ?? 0);
    $saveYearId = (int)($_POST['view_year'] ?? $viewYearId);
    $saveSemId = (int)($_POST['view_sem'] ?? $viewSemId);

    if (!validateAcademicPeriod($pdo, $saveYearId, $saveSemId)) {
        $_SESSION['flash_error'] = 'Periode akademik tidak valid.';
        header('Location: ' . route('pages/guru/grades.php'));
        exit;
    }

    $uhs = $_POST['uh'] ?? [];
    $ptss = $_POST['pts'] ?? [];
    $pass = $_POST['pas'] ?? [];

    $sw = $pdo->prepare('SELECT kkm, weight_uh, weight_pts, weight_pas FROM mata_pelajaran WHERE id=?');
    $sw->execute([$selectedSubject]);
    $sw = $sw->fetch() ?: ['weight_uh'=>30,'weight_pts'=>30,'weight_pas'=>40,'kkm'=>70];

    $weightSum = max(1, (int)$sw['weight_uh'] + (int)$sw['weight_pts'] + (int)$sw['weight_pas']);
    $compStmt = $pdo->prepare('INSERT INTO komponen_nilai(student_id, subject_id, academic_year_id, semester_id, uh, pts, pas) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE uh=VALUES(uh), pts=VALUES(pts), pas=VALUES(pas)');
    $gradeStmt = $pdo->prepare('INSERT INTO nilai(student_id, subject_id, academic_year_id, semester_id, final_score, teacher_id) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE final_score=VALUES(final_score), teacher_id=VALUES(teacher_id)');

    try {
        $pdo->beginTransaction();
        foreach ($uhs as $studentId => $uh) {
            $studentId = (int)$studentId;
            $uh = max(0, min(100, (int)$uh));
            $pts = max(0, min(100, (int)($ptss[$studentId] ?? 0)));
            $pas = max(0, min(100, (int)($pass[$studentId] ?? 0)));
            $compStmt->execute([$studentId, $selectedSubject, $saveYearId, $saveSemId, $uh, $pts, $pas]);
            $final = (int)round(($uh * $sw['weight_uh'] + $pts * $sw['weight_pts'] + $pas * $sw['weight_pas']) / $weightSum);
            $gradeStmt->execute([$studentId, $selectedSubject, $saveYearId, $saveSemId, $final, $_SESSION['user']['id']]);
        }
        $pdo->commit();
        $_SESSION['flash_success'] = 'Nilai berhasil disimpan.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_error'] = 'Gagal menyimpan nilai. Coba lagi.';
    }

    $qs = http_build_query([
        'class_id' => $selectedClass,
        'subject_id' => $selectedSubject,
        'view_year' => $saveYearId,
        'view_sem' => $saveSemId,
    ]);
    header('Location: ' . route('pages/guru/grades.php?' . $qs));
    exit;
}

$students = [];
if ($selectedClass) {
    $stmt = $pdo->prepare('SELECT id, name FROM siswa WHERE class_id = ? ORDER BY name');
    $stmt->execute([$selectedClass]);
    $students = $stmt->fetchAll();
}

$gradeMap = [];
if ($selectedClass && $selectedSubject) {
    $stmt = $pdo->prepare('SELECT gc.student_id, gc.uh, gc.pts, gc.pas FROM komponen_nilai gc JOIN siswa s ON s.id=gc.student_id WHERE s.class_id=? AND gc.subject_id=? AND gc.academic_year_id=? AND gc.semester_id=?');
    $stmt->execute([$selectedClass, $selectedSubject, $viewYearId, $viewSemId]);
    foreach ($stmt->fetchAll() as $row) { $gradeMap[(int)$row['student_id']] = ['uh'=>(int)$row['uh'],'pts'=>(int)$row['pts'],'pas'=>(int)$row['pas']]; }
}

$flash = consumeFlash();

ob_start();
?>
<h1 class="text-xl font-semibold mb-4"><?php echo t('input_grades'); ?></h1>
<?php if ($flash): ?>
<div class="mb-4 rounded-md px-4 py-3 text-sm <?php echo $flash['type'] === 'success' ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200'; ?>">
    <?php echo htmlspecialchars($flash['message']); ?>
</div>
<?php endif; ?>
<?php if (!$period['is_active_period']): ?>
<div class="mb-4 rounded-md px-4 py-3 text-sm bg-amber-50 text-amber-900 border border-amber-200">
    Menampilkan periode <strong><?php echo htmlspecialchars($period['year_name'] . ' — ' . $period['sem_name']); ?></strong> (bukan periode aktif). Nilai disimpan ke periode yang ditampilkan.
</div>
<?php endif; ?>

<form method="get" class="bg-white border rounded-md p-4 mb-6 grid gap-3">
	<div>
		<label class="text-sm">Kelas</label>
		<select name="class_id" class="border rounded-md px-3 py-1.5">
			<option value="">Pilih kelas</option>
			<?php foreach ($classes as $c): ?>
			<option value="<?php echo (int)$c['id']; ?>" <?php echo $selectedClass===$c['id']?'selected':''; ?>><?php echo htmlspecialchars($c['name']); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
    <div>
        <label class="text-sm">Mata Pelajaran</label>
        <select name="subject_id" class="border rounded-md px-3 py-1.5">
            <option value="">Pilih mata pelajaran</option>
            <?php 
            $assignedSubjects = [];
            if ($selectedClass) {
                // First try to get assigned subjects
                $as = $pdo->prepare('SELECT DISTINCT s.id, s.name FROM penugasan_guru ta JOIN mata_pelajaran s ON s.id=ta.subject_id WHERE ta.teacher_id=? AND ta.class_id=? ORDER BY s.name');
                $as->execute([$_SESSION['user']['id'], $selectedClass]);
                $assignedSubjects = $as->fetchAll();
                
                // If no assignments found, show all subjects (fallback)
                if (empty($assignedSubjects)) {
                    $assignedSubjects = $subjects;
                }
            } else {
                // If no class selected, show all subjects
                $assignedSubjects = $subjects;
            }
            foreach ($assignedSubjects as $s): ?>
            <option value="<?php echo (int)$s['id']; ?>" <?php echo $selectedSubject===$s['id']?'selected':''; ?>><?php echo htmlspecialchars($s['name']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="text-sm"><?php echo t('view_year_semester'); ?></label>
        <?php $years = $pdo->query('SELECT id, name FROM tahun_akademik ORDER BY name DESC')->fetchAll(); ?>
        <select name="view_year" class="border rounded-md px-3 py-1.5">
            <?php foreach ($years as $y): ?>
            <option value="<?php echo (int)$y['id']; ?>" <?php echo $viewYearId===(int)$y['id']?'selected':''; ?>><?php echo htmlspecialchars($y['name']); ?></option>
            <?php endforeach; ?>
        </select>
        <?php $sems = $pdo->prepare('SELECT id, name FROM semester WHERE academic_year_id=?'); $sems->execute([$viewYearId]); $sems = $sems->fetchAll(); ?>
        <select name="view_sem" class="border rounded-md px-3 py-1.5">
            <?php foreach ($sems as $sm): ?>
            <option value="<?php echo (int)$sm['id']; ?>" <?php echo $viewSemId===(int)$sm['id']?'selected':''; ?>><?php echo htmlspecialchars($sm['name']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
	<button class="rounded-md bg-blue-600 hover:bg-blue-700 text-white px-3 py-2 w-full sm:w-auto">Tampilkan</button>
</form>

<?php if ($selectedClass && $selectedSubject && $students): ?>
<form method="post" class="bg-white border rounded-md p-4">
	<input type="hidden" name="class_id" value="<?php echo (int)$selectedClass; ?>" />
	<input type="hidden" name="subject_id" value="<?php echo (int)$selectedSubject; ?>" />
	<input type="hidden" name="view_year" value="<?php echo (int)$viewYearId; ?>" />
	<input type="hidden" name="view_sem" value="<?php echo (int)$viewSemId; ?>" />
	<table class="w-full">
		<thead>
            <tr class="text-left border-b">
                <th class="px-3 py-2">Siswa</th>
                <th class="px-3 py-2">UH</th>
                <th class="px-3 py-2">PTS</th>
                <th class="px-3 py-2">PAS</th>
                <th class="px-3 py-2">Nilai Akhir</th>
                <th class="px-3 py-2">KKM</th>
            </tr>
		</thead>
		<tbody>
        <?php 
        $w = $pdo->prepare('SELECT kkm, weight_uh, weight_pts, weight_pas FROM mata_pelajaran WHERE id=?');
        $w->execute([$selectedSubject]);
        $w = $w->fetch() ?: ['kkm'=>70,'weight_uh'=>30,'weight_pts'=>30,'weight_pas'=>40];
        foreach ($students as $s): $sid=(int)$s['id']; $comp=$gradeMap[$sid]??['uh'=>'','pts'=>'','pas'=>''];
            $finalCalc = '';
            if ($comp['uh']!=='' && $comp['pts']!=='' && $comp['pas']!=='') {
                $finalCalc = (int)round(($comp['uh']*$w['weight_uh'] + $comp['pts']*$w['weight_pts'] + $comp['pas']*$w['weight_pas'])/max(1, ($w['weight_uh']+$w['weight_pts']+$w['weight_pas'])));
            }
        ?>
			<tr class="border-b">
				<td class="px-3 py-2"><?php echo htmlspecialchars($s['name']); ?></td>
				<td class="px-3 py-2"><input name="uh[<?php echo $sid; ?>]" type="number" min="0" max="100" value="<?php echo htmlspecialchars((string)$comp['uh']); ?>" class="border rounded-md px-3 py-1.5 w-full" /></td>
				<td class="px-3 py-2"><input name="pts[<?php echo $sid; ?>]" type="number" min="0" max="100" value="<?php echo htmlspecialchars((string)$comp['pts']); ?>" class="border rounded-md px-3 py-1.5 w-full" /></td>
				<td class="px-3 py-2"><input name="pas[<?php echo $sid; ?>]" type="number" min="0" max="100" value="<?php echo htmlspecialchars((string)$comp['pas']); ?>" class="border rounded-md px-3 py-1.5 w-full" /></td>
                <td class="px-3 py-2 font-medium"><?php echo $finalCalc !== '' ? $finalCalc : '-'; ?></td>
                <td class="px-3 py-2"><span class="inline-block rounded px-2 py-1 text-xs <?php echo $finalCalc!=='' ? ($finalCalc >= (int)$w['kkm'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700') : 'bg-slate-100 text-slate-600'; ?>"><?php echo (int)$w['kkm']; ?></span></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<div class="mt-6">
		<button class="rounded-md bg-blue-600 hover:bg-blue-700 text-white px-3 py-2">Simpan Nilai</button>
	</div>
</form>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';


