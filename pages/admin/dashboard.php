<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin']);

$title = t('admin_dashboard');

// Basic counters
$stats = [
    'users' => $pdo->query('SELECT COUNT(*) AS c FROM pengguna')->fetch()['c'] ?? 0,
    'students' => $pdo->query('SELECT COUNT(*) AS c FROM siswa')->fetch()['c'] ?? 0,
    'teachers' => $pdo->query("SELECT COUNT(*) AS c FROM pengguna WHERE role='guru'")->fetch()['c'] ?? 0,
    'classes' => $pdo->query('SELECT COUNT(*) AS c FROM kelas')->fetch()['c'] ?? 0,
    'subjects' => $pdo->query('SELECT COUNT(*) AS c FROM mata_pelajaran')->fetch()['c'] ?? 0,
];

$activeYearStmt = $pdo->query('SELECT id, name FROM tahun_akademik WHERE is_active=1 ORDER BY id DESC LIMIT 1');
$activeYear = $activeYearStmt ? ($activeYearStmt->fetch() ?: null) : null;

$activeSemester = null;
if (!empty($activeYear['id'])) {
    $semStmt = $pdo->prepare('SELECT id, name FROM semester WHERE academic_year_id=? AND is_active=1 ORDER BY id DESC LIMIT 1');
    $semStmt->execute([(int)$activeYear['id']]);
    $activeSemester = $semStmt->fetch() ?: null;
}

$todayAttendance = 0;
$gradeInputCount = 0;
$gradeTargetCount = 0;
$gradeProgress = 0;
$recentActivities = [];

if (!empty($activeYear['id']) && !empty($activeSemester['id'])) {
    $yearId = (int) $activeYear['id'];
    $semId = (int) $activeSemester['id'];

    $attStmt = $pdo->prepare('SELECT COUNT(*) AS c FROM kehadiran WHERE date = CURDATE() AND academic_year_id=? AND semester_id=?');
    $attStmt->execute([$yearId, $semId]);
    $todayAttendance = (int)($attStmt->fetch()['c'] ?? 0);

    $gradeStmt = $pdo->prepare('SELECT COUNT(*) AS c FROM nilai WHERE academic_year_id=? AND semester_id=?');
    $gradeStmt->execute([$yearId, $semId]);
    $gradeInputCount = (int)($gradeStmt->fetch()['c'] ?? 0);

    $slotStmt = $pdo->prepare('
        SELECT COUNT(*) AS c
        FROM siswa s
        INNER JOIN penugasan_guru ta ON ta.class_id = s.class_id
        WHERE s.class_id IS NOT NULL
    ');
    $slotStmt->execute();
    $gradeTargetCount = (int)($slotStmt->fetch()['c'] ?? 0);
    $gradeProgress = $gradeTargetCount > 0 ? (int) round(($gradeInputCount / $gradeTargetCount) * 100) : 0;

    $actStmt = $pdo->prepare("
        (SELECT 'grade' AS activity_type, g.updated_at AS activity_time, u.name AS actor_name, CONCAT('Input nilai ', s.name) AS activity_label
         FROM nilai g
         JOIN pengguna u ON u.id = g.teacher_id
         JOIN mata_pelajaran s ON s.id = g.subject_id
         WHERE g.academic_year_id = ? AND g.semester_id = ?
         ORDER BY g.updated_at DESC
         LIMIT 5)
        UNION ALL
        (SELECT 'kehadiran' AS activity_type, a.updated_at AS activity_time, u.name AS actor_name, CONCAT('Input absensi kelas ', c.name) AS activity_label
         FROM kehadiran a
         JOIN pengguna u ON u.id = a.teacher_id
         JOIN kelas c ON c.id = a.class_id
         WHERE a.academic_year_id = ? AND a.semester_id = ?
         ORDER BY a.updated_at DESC
         LIMIT 5)
        ORDER BY activity_time DESC
        LIMIT 8
    ");
    $actStmt->execute([$yearId, $semId, $yearId, $semId]);
    $recentActivities = $actStmt->fetchAll() ?: [];
}

$alerts = [];
if (empty($activeYear)) {
    $alerts[] = t('alert_no_active_year');
}
if (!empty($activeYear) && empty($activeSemester)) {
    $alerts[] = t('alert_no_active_semester');
}
if (!empty($activeYear) && !empty($activeSemester) && $todayAttendance === 0) {
    $alerts[] = t('alert_no_attendance_today');
}
if (!empty($activeYear) && !empty($activeSemester) && $gradeTargetCount > 0 && $gradeProgress < 50) {
    $alerts[] = t('alert_grade_progress_low');
}

ob_start();
?>
<h1 class="text-xl font-semibold mb-1"><?php echo t('admin_dashboard'); ?></h1>
<div class="text-sm text-slate-600 mb-4">
    <?php echo t('active_period'); ?>:
    <span class="font-medium text-slate-800">
        <?php echo htmlspecialchars(($activeYear['name'] ?? '-') . ' / ' . ($activeSemester['name'] ?? '-')); ?>
    </span>
</div>

<div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
	<div class="bg-white border rounded-md p-4"><div class="text-sm text-gray-600"><?php echo t('users'); ?></div><div class="text-2xl font-semibold"><?php echo (int)$stats['users']; ?></div></div>
	<div class="bg-white border rounded-md p-4"><div class="text-sm text-gray-600"><?php echo t('students'); ?></div><div class="text-2xl font-semibold"><?php echo (int)$stats['students']; ?></div></div>
	<div class="bg-white border rounded-md p-4"><div class="text-sm text-gray-600"><?php echo t('teachers'); ?></div><div class="text-2xl font-semibold"><?php echo (int)$stats['teachers']; ?></div></div>
	<div class="bg-white border rounded-md p-4"><div class="text-sm text-gray-600"><?php echo t('classes'); ?></div><div class="text-2xl font-semibold"><?php echo (int)$stats['classes']; ?></div></div>
	<div class="bg-white border rounded-md p-4"><div class="text-sm text-gray-600"><?php echo t('subjects'); ?></div><div class="text-2xl font-semibold"><?php echo (int)$stats['subjects']; ?></div></div>
</div>

<div class="grid lg:grid-cols-3 gap-4 mb-6">
    <div class="bg-white border rounded-md p-4 lg:col-span-2">
        <div class="font-semibold mb-3"><?php echo t('grade_progress_title'); ?></div>
        <div class="text-sm text-slate-600 mb-2">
            <?php echo t('grade_input_count'); ?>:
            <span class="font-medium text-slate-800"><?php echo $gradeInputCount; ?></span>
            / <?php echo $gradeTargetCount; ?>
            <span class="text-slate-500">(<?php echo t('grade_slots_expected'); ?>)</span>
        </div>
        <div class="h-3 bg-slate-100 rounded-full overflow-hidden">
            <div class="h-full bg-blue-600" style="width: <?php echo max(0, min(100, $gradeProgress)); ?>%;"></div>
        </div>
        <div class="text-sm mt-2 text-slate-700"><?php echo t('progress'); ?>: <span class="font-semibold"><?php echo $gradeProgress; ?>%</span></div>

        <div class="grid grid-cols-2 gap-3 mt-4">
            <div class="rounded-md border p-3">
                <div class="text-xs text-slate-500"><?php echo t('attendance_today_label'); ?></div>
                <div class="text-xl font-semibold"><?php echo $todayAttendance; ?></div>
            </div>
            <div class="rounded-md border p-3">
                <div class="text-xs text-slate-500"><?php echo t('period_status'); ?></div>
                <div class="text-sm font-medium <?php echo (!empty($activeYear) && !empty($activeSemester)) ? 'text-emerald-600' : 'text-amber-600'; ?>">
                    <?php echo (!empty($activeYear) && !empty($activeSemester)) ? t('period_active') : t('period_incomplete'); ?>
                </div>
            </div>
        </div>
    </div>

    <div class="bg-white border rounded-md p-4">
        <div class="font-semibold mb-3"><?php echo t('important_notifications'); ?></div>
        <?php if (empty($alerts)): ?>
            <div class="text-sm text-emerald-600"><?php echo t('no_alerts_normal'); ?></div>
        <?php else: ?>
            <ul class="space-y-2 text-sm">
                <?php foreach ($alerts as $a): ?>
                    <li class="rounded border border-amber-200 bg-amber-50 text-amber-800 px-3 py-2"><?php echo htmlspecialchars($a); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>

<div class="grid lg:grid-cols-3 gap-4">
    <div class="bg-white border rounded-md p-4 lg:col-span-2">
        <div class="font-semibold mb-3"><?php echo t('recent_activity'); ?></div>
        <?php if (empty($recentActivities)): ?>
            <div class="text-sm text-slate-500"><?php echo t('no_recent_activity'); ?></div>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($recentActivities as $row): ?>
                    <div class="rounded-md border px-3 py-2 flex items-start justify-between gap-2">
                        <div>
                            <div class="text-sm font-medium text-slate-800"><?php echo htmlspecialchars($row['activity_label'] ?? '-'); ?></div>
                            <div class="text-xs text-slate-500"><?php echo t('by_actor'); ?> <?php echo htmlspecialchars($row['actor_name'] ?? '-'); ?></div>
                        </div>
                        <div class="text-xs text-slate-500 whitespace-nowrap"><?php echo htmlspecialchars((string)($row['activity_time'] ?? '')); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="bg-white border rounded-md p-4">
        <div class="font-semibold mb-3"><?php echo t('quick_actions'); ?></div>
        <div class="grid gap-2">
            <a class="px-3 py-2 rounded bg-blue-600 hover:bg-blue-700 text-white text-sm transition-colors duration-200" href="<?php echo route('pages/admin/users.php'); ?>"><?php echo t('manage_users'); ?></a>
            <a class="px-3 py-2 rounded bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-sm transition-colors duration-200" href="<?php echo route('pages/admin/students.php'); ?>"><?php echo t('manage_students'); ?></a>
            <a class="px-3 py-2 rounded bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-sm transition-colors duration-200" href="<?php echo route('pages/admin/classes.php'); ?>"><?php echo t('manage_classes'); ?></a>
            <a class="px-3 py-2 rounded bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-sm transition-colors duration-200" href="<?php echo route('pages/admin/bulk_import.php'); ?>"><?php echo t('bulk_import_tools'); ?></a>
            <a class="px-3 py-2 rounded bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-sm transition-colors duration-200" href="<?php echo route('pages/admin/generate_raport.php'); ?>"><?php echo t('generate_raport'); ?></a>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
