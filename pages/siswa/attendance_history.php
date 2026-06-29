<?php
require __DIR__ . '/../../config/config.php';
requireRole(['siswa']);
require_once __DIR__ . '/../../config/academic.php';

$title = 'Riwayat Kehadiran';

$activeYear = getActiveAcademicYear($pdo);
$activeSem = getActiveSemester($pdo);

// Get student information
$student = $pdo->prepare('SELECT s.id, s.name, c.name AS class_name FROM siswa s LEFT JOIN kelas c ON c.id = s.class_id WHERE s.user_id = ?');
$student->execute([$_SESSION['user']['id']]);
$student = $student->fetch();

if (!$student) {
    header('Location: ' . route('pages/logout.php'));
    exit;
}

// Get attendance history
$attendance = $pdo->prepare('
    SELECT 
        a.date,
        a.status,
        u.name AS teacher_name
    FROM kehadiran a
    LEFT JOIN pengguna u ON u.id = a.teacher_id
    WHERE a.student_id = ? AND a.academic_year_id = ? AND a.semester_id = ?
    ORDER BY a.date DESC
');
$attendance->execute([(int)$student['id'], (int)$activeYear['id'], (int)$activeSem['id']]);
$attendance = $attendance->fetchAll();

// Calculate attendance statistics
$totalDays = count($attendance);
$presentDays = count(array_filter($attendance, function($a) { return $a['status'] === 'hadir'; }));
$permissionDays = count(array_filter($attendance, function($a) { return $a['status'] === 'izin'; }));
$sickDays = count(array_filter($attendance, function($a) { return $a['status'] === 'sakit'; }));
$absentDays = count(array_filter($attendance, function($a) { return $a['status'] === 'alfa'; }));

$attendanceRate = $totalDays > 0 ? (($presentDays + $permissionDays) / $totalDays) * 100 : 0;

// Filter options
$statusFilter = $_GET['status'] ?? '';
$monthFilter = $_GET['month'] ?? '';

$filteredAttendance = $attendance;

if ($statusFilter) {
    $filteredAttendance = array_filter($filteredAttendance, function($a) use ($statusFilter) {
        return $a['status'] === $statusFilter;
    });
}

if ($monthFilter) {
    $filteredAttendance = array_filter($filteredAttendance, function($a) use ($monthFilter) {
        return date('Y-m', strtotime($a['date'])) === $monthFilter;
    });
}

// Get available months for filter
$months = [];
foreach ($attendance as $record) {
    $month = date('Y-m', strtotime($record['date']));
    if (!in_array($month, $months)) {
        $months[] = $month;
    }
}
rsort($months);

ob_start();
?>
<h1 class="text-xl font-semibold mb-4"><?php echo t('attendance_history'); ?> - <?php echo htmlspecialchars($activeYear['name'] ?? 'N/A'); ?> - <?php echo htmlspecialchars($activeSem['name'] ?? 'N/A'); ?></h1>

<!-- Student Info -->
<div class="bg-white border rounded-md p-4 mb-6">
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div>
            <div class="text-sm text-gray-600">Nama</div>
            <div class="font-semibold"><?php echo htmlspecialchars($student['name']); ?></div>
        </div>
        <div>
            <div class="text-sm text-gray-600">Kelas</div>
            <div class="font-semibold"><?php echo htmlspecialchars($student['class_name'] ?? '-'); ?></div>
        </div>
        <div>
            <div class="text-sm text-gray-600"><?php echo t('academic_year'); ?></div>
            <div class="font-semibold"><?php echo htmlspecialchars($activeYear['name'] ?? '-'); ?></div>
        </div>
        <div>
            <div class="text-sm text-gray-600"><?php echo t('semester_label'); ?></div>
            <div class="font-semibold"><?php echo htmlspecialchars($activeSem['name'] ?? '-'); ?></div>
        </div>
    </div>
</div>

<!-- Attendance Statistics -->
<div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-blue-600"><?php echo $totalDays; ?></div>
        <div class="text-sm text-gray-600">Total Hari</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-green-600"><?php echo $presentDays; ?></div>
        <div class="text-sm text-gray-600">Hadir</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-yellow-600"><?php echo $permissionDays; ?></div>
        <div class="text-sm text-gray-600">Izin</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-orange-600"><?php echo $sickDays; ?></div>
        <div class="text-sm text-gray-600">Sakit</div>
    </div>
    <div class="bg-white border rounded-md p-4 text-center">
        <div class="text-2xl font-bold text-red-600"><?php echo $absentDays; ?></div>
        <div class="text-sm text-gray-600">Alfa</div>
    </div>
</div>

<!-- Attendance Rate -->
<div class="bg-white border rounded-md p-4 mb-6">
    <div class="flex justify-between items-center mb-2">
        <span class="font-semibold"><?php echo t('attendance_rate_label'); ?></span>
        <span class="text-lg font-bold <?php echo $attendanceRate >= 90 ? 'text-green-600' : ($attendanceRate >= 80 ? 'text-yellow-600' : 'text-red-600'); ?>">
            <?php echo number_format($attendanceRate, 1); ?>%
        </span>
    </div>
    <div class="w-full bg-gray-200 rounded-full h-3">
        <div class="h-3 rounded-full <?php echo $attendanceRate >= 90 ? 'bg-green-500' : ($attendanceRate >= 80 ? 'bg-yellow-500' : 'bg-red-500'); ?>" 
             style="width: <?php echo $attendanceRate; ?>%"></div>
    </div>
    <div class="text-xs text-gray-500 mt-1">
        <?php if ($attendanceRate >= 90): ?>
            Kehadiran sangat baik! Pertahankan.
        <?php elseif ($attendanceRate >= 80): ?>
            Kehadiran sudah baik. Tingkatkan lagi.
        <?php else: ?>
            Kehadiran perlu ditingkatkan. Mohon lebih rutin mengikuti kelas.
        <?php endif; ?>
    </div>
</div>

<!-- Filters -->
<div class="bg-white border rounded-md p-4 mb-6">
    <form method="get" class="grid sm:grid-cols-3 gap-3">
        <div>
            <label class="text-sm">Filter Status</label>
            <select name="status" class="border rounded-md px-3 py-1.5 w-full">
                <option value="">Semua Status</option>
                <option value="hadir" <?php echo $statusFilter === 'hadir' ? 'selected' : ''; ?>>Hadir</option>
                <option value="izin" <?php echo $statusFilter === 'izin' ? 'selected' : ''; ?>>Izin</option>
                <option value="sakit" <?php echo $statusFilter === 'sakit' ? 'selected' : ''; ?>>Sakit</option>
                <option value="alfa" <?php echo $statusFilter === 'alfa' ? 'selected' : ''; ?>>Alfa</option>
            </select>
        </div>
        <div>
            <label class="text-sm">Filter Bulan</label>
            <select name="month" class="border rounded-md px-3 py-1.5 w-full">
                <option value="">Semua Bulan</option>
                <?php foreach ($months as $month): ?>
                <option value="<?php echo $month; ?>" <?php echo $monthFilter === $month ? 'selected' : ''; ?>>
                    <?php echo date('F Y', strtotime($month . '-01')); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex items-end">
            <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white rounded w-full">Terapkan</button>
        </div>
    </form>
</div>

<!-- Attendance History -->
<div class="bg-white border rounded-md">
    <div class="px-4 py-3 border-b font-semibold">
        Riwayat Kehadiran (<?php echo count($filteredAttendance); ?> data)
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left border-b">
                    <th class="px-3 py-2">Tanggal</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Guru</th>
                    <th class="px-3 py-2">Hari</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($filteredAttendance as $record): ?>
                <?php 
                $statusColor = 'text-gray-600';
                $statusBg = 'bg-gray-100';
                $statusText = t($record['status']);
                
                switch ($record['status']) {
                    case 'hadir':
                        $statusColor = 'text-green-600';
                        $statusBg = 'bg-green-100';
                        break;
                    case 'izin':
                        $statusColor = 'text-yellow-600';
                        $statusBg = 'bg-yellow-100';
                        break;
                    case 'sakit':
                        $statusColor = 'text-orange-600';
                        $statusBg = 'bg-orange-100';
                        break;
                    case 'alfa':
                        $statusColor = 'text-red-600';
                        $statusBg = 'bg-red-100';
                        break;
                }
                ?>
                <tr class="border-b">
                    <td class="px-3 py-2"><?php echo date('d/m/Y', strtotime($record['date'])); ?></td>
                    <td class="px-3 py-2">
                        <span class="inline-block px-2 py-1 rounded text-xs <?php echo $statusBg; ?> <?php echo $statusColor; ?>">
                            <?php echo $statusText; ?>
                        </span>
                    </td>
                    <td class="px-3 py-2"><?php echo htmlspecialchars($record['teacher_name'] ?? '-'); ?></td>
                    <td class="px-3 py-2"><?php echo date('l', strtotime($record['date'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (empty($filteredAttendance)): ?>
<div class="bg-white border rounded-md p-8 text-center mt-6">
    <div class="text-gray-500">Tidak ada data kehadiran sesuai filter yang dipilih.</div>
</div>
<?php endif; ?>

<!-- Legend -->
<div class="mt-6 bg-gray-50 border border-gray-200 rounded-md p-4">
    <h3 class="font-semibold text-gray-800 mb-2">Keterangan Status</h3>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 text-sm">
        <div class="flex items-center">
            <span class="inline-block w-3 h-3 bg-green-100 rounded mr-2"></span>
            <span class="text-green-600">Hadir</span>
        </div>
        <div class="flex items-center">
            <span class="inline-block w-3 h-3 bg-yellow-100 rounded mr-2"></span>
            <span class="text-yellow-600">Izin</span>
        </div>
        <div class="flex items-center">
            <span class="inline-block w-3 h-3 bg-orange-100 rounded mr-2"></span>
            <span class="text-orange-600">Sakit</span>
        </div>
        <div class="flex items-center">
            <span class="inline-block w-3 h-3 bg-red-100 rounded mr-2"></span>
            <span class="text-red-600">Alfa</span>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
