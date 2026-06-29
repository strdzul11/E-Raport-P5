<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin']);
require_once __DIR__ . '/../../config/academic.php';

// Get active academic year and semester
$activeYear = getActiveAcademicYear($pdo);
$activeSem = getActiveSemester($pdo);

$defaultYearId = $activeYear ? (int)$activeYear['id'] : 0;
$defaultSemId = $activeSem ? (int)$activeSem['id'] : 0;

// Filters
$selectedGrade = isset($_POST['grade']) ? $_POST['grade'] : (isset($_GET['grade']) ? $_GET['grade'] : '');
$selectedClassId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$selectedYearId = isset($_GET['academic_year_id']) ? (int)$_GET['academic_year_id'] : $defaultYearId;
$selectedSemId = isset($_GET['semester_id']) ? (int)$_GET['semester_id'] : $defaultSemId;

// Handle CRUD operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('pages/admin/schedules.php?class_id=' . $selectedClassId . '&academic_year_id=' . $selectedYearId . '&semester_id=' . $selectedSemId . '&grade=' . urlencode($selectedGrade));
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $classId = (int)($_POST['class_id'] ?? 0);
        $yearId = (int)($_POST['academic_year_id'] ?? 0);
        $semId = (int)($_POST['semester_id'] ?? 0);
        $dayName = $_POST['day_name'] ?? '';
        $startTime = $_POST['start_time'] ?? '';
        $endTime = $_POST['end_time'] ?? '';
        $isBreak = isset($_POST['is_break']) ? (int)$_POST['is_break'] : 0;
        $subjectId = isset($_POST['subject_id']) && $_POST['subject_id'] !== '' ? (int)$_POST['subject_id'] : null;
        $breakLabel = trim($_POST['break_label'] ?? '');
        $roomName = trim($_POST['room_name'] ?? '');

        if (!$classId || !$yearId || !$semId || !$dayName || !$startTime || !$endTime) {
            $_SESSION['flash_error'] = 'Semua field wajib harus diisi.';
        } else {
            if ($isBreak) {
                $subjectId = null;
            } else {
                $breakLabel = null;
            }

            if ($action === 'create') {
                $stmt = $pdo->prepare("
                    INSERT INTO jadwal_pelajaran (class_id, academic_year_id, semester_id, day_name, start_time, end_time, subject_id, is_break, break_label, room_name)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$classId, $yearId, $semId, $dayName, $startTime, $endTime, $subjectId, $isBreak, $breakLabel, $roomName]);
                $_SESSION['flash_success'] = 'Jadwal pelajaran berhasil ditambahkan.';
            } else {
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare("
                    UPDATE jadwal_pelajaran 
                    SET class_id = ?, academic_year_id = ?, semester_id = ?, day_name = ?, start_time = ?, end_time = ?, subject_id = ?, is_break = ?, break_label = ?, room_name = ?
                    WHERE id = ?
                ");
                $stmt->execute([$classId, $yearId, $semId, $dayName, $startTime, $endTime, $subjectId, $isBreak, $breakLabel, $roomName, $id]);
                $_SESSION['flash_success'] = 'Jadwal pelajaran berhasil diperbarui.';
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $pdo->prepare("DELETE FROM jadwal_pelajaran WHERE id = ?");
            $stmt->execute([$id]);
            $_SESSION['flash_success'] = 'Jadwal pelajaran berhasil dihapus.';
        }
    } elseif ($action === 'auto_populate') {
        $classId = (int)($_POST['class_id'] ?? 0);
        $yearId = (int)($_POST['academic_year_id'] ?? 0);
        $semId = (int)($_POST['semester_id'] ?? 0);

        if ($classId && $yearId && $semId) {
            // Check if already has schedule
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM jadwal_pelajaran WHERE class_id = ? AND academic_year_id = ? AND semester_id = ?");
            $stmt->execute([$classId, $yearId, $semId]);
            $count = (int)$stmt->fetchColumn();

            if ($count > 0) {
                $_SESSION['flash_error'] = 'Jadwal untuk kelas ini sudah terisi. Hapus jadwal terlebih dahulu jika ingin menggunakan template.';
            } else {
                // Fetch class name
                $stmtClass = $pdo->prepare("SELECT name FROM kelas WHERE id = ?");
                $stmtClass->execute([$classId]);
                $className = $stmtClass->fetchColumn() ?: '';

                // Load template structure
                $template = [
                    'Senin' => [
                        ['start' => '07:00', 'end' => '07:40', 'is_break' => 1, 'label' => 'Upacara Bendera', 'subject' => null, 'room' => null],
                        ['start' => '07:40', 'end' => '08:20', 'is_break' => 0, 'label' => null, 'subject' => 'matematika', 'room' => 'Ruang'],
                        ['start' => '08:20', 'end' => '09:00', 'is_break' => 0, 'label' => null, 'subject' => 'matematika', 'room' => 'Ruang'],
                        ['start' => '09:00', 'end' => '09:20', 'is_break' => 1, 'label' => 'Istirahat pertama', 'subject' => null, 'room' => null],
                        ['start' => '09:20', 'end' => '10:00', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa indonesia', 'room' => 'Ruang'],
                        ['start' => '10:00', 'end' => '10:40', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa indonesia', 'room' => 'Ruang'],
                        ['start' => '10:40', 'end' => '11:00', 'is_break' => 1, 'label' => 'Istirahat kedua', 'subject' => null, 'room' => null],
                        ['start' => '11:00', 'end' => '11:40', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa inggris', 'room' => 'Ruang'],
                        ['start' => '11:40', 'end' => '12:20', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa inggris', 'room' => 'Ruang'],
                        ['start' => '12:20', 'end' => '13:00', 'is_break' => 1, 'label' => 'Istirahat siang / Sholat', 'subject' => null, 'room' => null],
                        ['start' => '13:00', 'end' => '13:40', 'is_break' => 0, 'label' => null, 'subject' => 'ipa', 'room' => 'Ruang'],
                        ['start' => '13:40', 'end' => '14:10', 'is_break' => 0, 'label' => null, 'subject' => 'ipa', 'room' => 'Ruang'],
                    ],
                    'Selasa' => [
                        ['start' => '07:00', 'end' => '07:40', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa inggris', 'room' => 'Ruang'],
                        ['start' => '07:40', 'end' => '08:20', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa inggris', 'room' => 'Ruang'],
                        ['start' => '08:20', 'end' => '09:00', 'is_break' => 0, 'label' => null, 'subject' => 'ips', 'room' => 'Ruang'],
                        ['start' => '09:00', 'end' => '09:20', 'is_break' => 1, 'label' => 'Istirahat pertama', 'subject' => null, 'room' => null],
                        ['start' => '09:20', 'end' => '10:00', 'is_break' => 0, 'label' => null, 'subject' => 'ips', 'room' => 'Ruang'],
                        ['start' => '10:00', 'end' => '10:40', 'is_break' => 0, 'label' => null, 'subject' => 'matematika', 'room' => 'Ruang'],
                        ['start' => '10:40', 'end' => '11:00', 'is_break' => 1, 'label' => 'Istirahat kedua', 'subject' => null, 'room' => null],
                        ['start' => '11:00', 'end' => '11:40', 'is_break' => 0, 'label' => null, 'subject' => 'matematika', 'room' => 'Ruang'],
                        ['start' => '11:40', 'end' => '12:20', 'is_break' => 0, 'label' => null, 'subject' => 'informatika', 'room' => 'Ruang'],
                        ['start' => '12:20', 'end' => '13:00', 'is_break' => 1, 'label' => 'Istirahat siang / Sholat', 'subject' => null, 'room' => null],
                        ['start' => '13:00', 'end' => '13:40', 'is_break' => 0, 'label' => null, 'subject' => 'informatika', 'room' => 'Ruang'],
                        ['start' => '13:40', 'end' => '14:10', 'is_break' => 0, 'label' => null, 'subject' => 'ppkn', 'room' => 'Ruang'],
                    ],
                    'Rabu' => [
                        ['start' => '07:00', 'end' => '07:40', 'is_break' => 0, 'label' => null, 'subject' => 'ipa', 'room' => 'Ruang'],
                        ['start' => '07:40', 'end' => '08:20', 'is_break' => 0, 'label' => null, 'subject' => 'ipa', 'room' => 'Ruang'],
                        ['start' => '08:20', 'end' => '09:00', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa indonesia', 'room' => 'Ruang'],
                        ['start' => '09:00', 'end' => '09:20', 'is_break' => 1, 'label' => 'Istirahat pertama', 'subject' => null, 'room' => null],
                        ['start' => '09:20', 'end' => '10:00', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa indonesia', 'room' => 'Ruang'],
                        ['start' => '10:00', 'end' => '10:40', 'is_break' => 0, 'label' => null, 'subject' => 'pjok', 'room' => 'Lapangan'],
                        ['start' => '10:40', 'end' => '11:00', 'is_break' => 1, 'label' => 'Istirahat kedua', 'subject' => null, 'room' => null],
                        ['start' => '11:00', 'end' => '11:40', 'is_break' => 0, 'label' => null, 'subject' => 'pjok', 'room' => 'Lapangan'],
                        ['start' => '11:40', 'end' => '12:20', 'is_break' => 0, 'label' => null, 'subject' => 'seni budaya', 'room' => 'Ruang'],
                        ['start' => '12:20', 'end' => '13:00', 'is_break' => 1, 'label' => 'Istirahat siang / Sholat', 'subject' => null, 'room' => null],
                        ['start' => '13:00', 'end' => '13:40', 'is_break' => 0, 'label' => null, 'subject' => 'seni budaya', 'room' => 'Ruang'],
                        ['start' => '13:40', 'end' => '14:10', 'is_break' => 0, 'label' => null, 'subject' => 'prakarya', 'room' => 'Ruang'],
                    ],
                    'Kamis' => [
                        ['start' => '07:00', 'end' => '07:40', 'is_break' => 0, 'label' => null, 'subject' => 'matematika', 'room' => 'Ruang'],
                        ['start' => '07:40', 'end' => '08:20', 'is_break' => 0, 'label' => null, 'subject' => 'matematika', 'room' => 'Ruang'],
                        ['start' => '08:20', 'end' => '09:00', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa indonesia', 'room' => 'Ruang'],
                        ['start' => '09:00', 'end' => '09:20', 'is_break' => 1, 'label' => 'Istirahat pertama', 'subject' => null, 'room' => null],
                        ['start' => '09:20', 'end' => '10:00', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa indonesia', 'room' => 'Ruang'],
                        ['start' => '10:00', 'end' => '10:40', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa inggris', 'room' => 'Ruang'],
                        ['start' => '10:40', 'end' => '11:00', 'is_break' => 1, 'label' => 'Istirahat kedua', 'subject' => null, 'room' => null],
                        ['start' => '11:00', 'end' => '11:40', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa inggris', 'room' => 'Ruang'],
                        ['start' => '11:40', 'end' => '12:20', 'is_break' => 0, 'label' => null, 'subject' => 'ipa', 'room' => 'Ruang'],
                        ['start' => '12:20', 'end' => '13:00', 'is_break' => 1, 'label' => 'Istirahat siang / Sholat', 'subject' => null, 'room' => null],
                        ['start' => '13:00', 'end' => '13:40', 'is_break' => 0, 'label' => null, 'subject' => 'ipa', 'room' => 'Ruang'],
                        ['start' => '13:40', 'end' => '14:10', 'is_break' => 0, 'label' => null, 'subject' => 'ppkn', 'room' => 'Ruang'],
                    ],
                    'Jumat' => [
                        ['start' => '07:00', 'end' => '07:40', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa indonesia', 'room' => 'Ruang'],
                        ['start' => '07:40', 'end' => '08:20', 'is_break' => 0, 'label' => null, 'subject' => 'bahasa indonesia', 'room' => 'Ruang'],
                        ['start' => '08:20', 'end' => '09:00', 'is_break' => 0, 'label' => null, 'subject' => 'matematika', 'room' => 'Ruang'],
                        ['start' => '09:00', 'end' => '09:20', 'is_break' => 1, 'label' => 'Istirahat pertama', 'subject' => null, 'room' => null],
                        ['start' => '09:20', 'end' => '10:00', 'is_break' => 0, 'label' => null, 'subject' => 'ipa', 'room' => 'Lab IPA'],
                        ['start' => '10:00', 'end' => '10:40', 'is_break' => 0, 'label' => null, 'subject' => 'ipa', 'room' => 'Lab IPA'],
                        ['start' => '10:40', 'end' => '11:00', 'is_break' => 1, 'label' => 'Istirahat kedua', 'subject' => null, 'room' => null],
                        ['start' => '11:00', 'end' => '11:45', 'is_break' => 0, 'label' => null, 'subject' => 'pjok', 'room' => 'Lapangan'],
                        ['start' => '11:45', 'end' => '12:30', 'is_break' => 0, 'label' => null, 'subject' => 'pjok', 'room' => 'Lapangan'],
                        ['start' => '12:30', 'end' => '13:10', 'is_break' => 1, 'label' => 'Istirahat siang / Sholat', 'subject' => null, 'room' => null],
                        ['start' => '13:10', 'end' => '13:40', 'is_break' => 0, 'label' => null, 'subject' => 'ppkn', 'room' => 'Ruang'],
                        ['start' => '13:40', 'end' => '14:10', 'is_break' => 0, 'label' => null, 'subject' => 'ppkn', 'room' => 'Ruang'],
                    ],
                    'Sabtu' => [
                        ['start' => '07:00', 'end' => '07:40', 'is_break' => 0, 'label' => null, 'subject' => 'seni budaya', 'room' => 'Ruang'],
                        ['start' => '07:40', 'end' => '08:20', 'is_break' => 0, 'label' => null, 'subject' => 'seni budaya', 'room' => 'Ruang'],
                        ['start' => '08:20', 'end' => '09:00', 'is_break' => 0, 'label' => null, 'subject' => 'prakarya', 'room' => 'Ruang'],
                        ['start' => '09:00', 'end' => '09:20', 'is_break' => 1, 'label' => 'Istirahat pertama', 'subject' => null, 'room' => null],
                        ['start' => '09:20', 'end' => '10:00', 'is_break' => 0, 'label' => null, 'subject' => 'prakarya', 'room' => 'Ruang'],
                        ['start' => '10:00', 'end' => '10:40', 'is_break' => 0, 'label' => null, 'subject' => 'informatika', 'room' => 'Ruang'],
                        ['start' => '10:40', 'end' => '11:00', 'is_break' => 1, 'label' => 'Istirahat kedua', 'subject' => null, 'room' => null],
                        ['start' => '11:00', 'end' => '11:40', 'is_break' => 0, 'label' => null, 'subject' => 'informatika', 'room' => 'Ruang'],
                        ['start' => '11:40', 'end' => '12:20', 'is_break' => 0, 'label' => null, 'subject' => 'ppkn', 'room' => 'Ruang'],
                        ['start' => '12:20', 'end' => '13:00', 'is_break' => 1, 'label' => 'Istirahat siang / Sholat', 'subject' => null, 'room' => null],
                        ['start' => '13:00', 'end' => '13:40', 'is_break' => 1, 'label' => 'Bimbingan Konseling', 'subject' => null, 'room' => null],
                        ['start' => '13:40', 'end' => '14:10', 'is_break' => 1, 'label' => 'Kegiatan Kebersihan', 'subject' => null, 'room' => null],
                    ]
                ];

                $subjects = $pdo->query("SELECT id, name FROM mata_pelajaran")->fetchAll();
                $subMap = [];
                foreach ($subjects as $s) {
                    $subMap[strtolower($s['name'])] = (int)$s['id'];
                }

                $insertStmt = $pdo->prepare("
                    INSERT INTO jadwal_pelajaran (class_id, academic_year_id, semester_id, day_name, start_time, end_time, subject_id, is_break, break_label, room_name)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $insertedCount = 0;
                foreach ($template as $day => $slots) {
                    foreach ($slots as $s) {
                        $subId = null;
                        if ($s['subject'] !== null) {
                            $subId = $subMap[$s['subject']] ?? null;
                        }
                        
                        $room = $s['room'];
                        if ($room === 'Ruang' && $className) {
                            $room = 'Ruang ' . $className;
                        }

                        $insertStmt->execute([
                            $classId,
                            $yearId,
                            $semId,
                            $day,
                            $s['start'] . ':00',
                            $s['end'] . ':00',
                            $subId,
                            $s['is_break'],
                            $s['label'],
                            $room
                        ]);
                        $insertedCount++;
                    }
                }
                $_SESSION['flash_success'] = "Template berhasil diterapkan. Sebanyak $insertedCount slot jadwal ditambahkan.";
            }
        }
    } elseif ($action === 'clear_all') {
        $classId = (int)($_POST['class_id'] ?? 0);
        $yearId = (int)($_POST['academic_year_id'] ?? 0);
        $semId = (int)($_POST['semester_id'] ?? 0);

        if ($classId && $yearId && $semId) {
            $stmt = $pdo->prepare("DELETE FROM jadwal_pelajaran WHERE class_id = ? AND academic_year_id = ? AND semester_id = ?");
            $stmt->execute([$classId, $yearId, $semId]);
            $_SESSION['flash_success'] = 'Seluruh jadwal untuk kelas terpilih berhasil dikosongkan.';
        }
    }

    header('Location: ' . route('pages/admin/schedules.php?class_id=' . $selectedClassId . '&academic_year_id=' . $selectedYearId . '&semester_id=' . $selectedSemId . '&grade=' . urlencode($selectedGrade)));
    exit;
}

// Fetch filtered classes
if (in_array($selectedGrade, ['VII', 'VIII', 'IX'], true)) {
    $stmtClasses = $pdo->prepare("SELECT id, name FROM kelas WHERE name LIKE ? ORDER BY name ASC");
    $stmtClasses->execute([$selectedGrade . '%']);
    $classes = $stmtClasses->fetchAll();
} else {
    $classes = $pdo->query("SELECT id, name FROM kelas ORDER BY name ASC")->fetchAll();
}

// Ensure selected class is valid within current filtered list, otherwise default to first available
$validClass = false;
foreach ($classes as $c) {
    if ((int)$c['id'] === $selectedClassId) {
        $validClass = true;
        break;
    }
}
if (!$validClass && !empty($classes)) {
    $selectedClassId = (int)$classes[0]['id'];
} elseif (empty($classes)) {
    $selectedClassId = 0;
}

// Fetch academic years & semesters
$academicYears = $pdo->query("SELECT id, name, is_active FROM tahun_akademik ORDER BY name DESC")->fetchAll();
$semesters = $pdo->query("SELECT id, name, academic_year_id, is_active FROM semester ORDER BY name DESC")->fetchAll();

// Fetch subjects for select dropdown
$subjects = $pdo->query("SELECT id, name FROM mata_pelajaran ORDER BY name ASC")->fetchAll();

// Fetch current schedule
$scheduleData = [];
if ($selectedClassId > 0 && $selectedYearId > 0 && $selectedSemId > 0) {
    $stmt = $pdo->prepare("
        SELECT jp.*, mp.name AS subject_name 
        FROM jadwal_pelajaran jp
        LEFT JOIN mata_pelajaran mp ON mp.id = jp.subject_id
        WHERE jp.class_id = ? AND jp.academic_year_id = ? AND jp.semester_id = ?
        ORDER BY jp.start_time ASC
    ");
    $stmt->execute([$selectedClassId, $selectedYearId, $selectedSemId]);
    $rawSchedules = $stmt->fetchAll();

    // Group by day name
    $days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    foreach ($days as $day) {
        $scheduleData[$day] = [];
    }
    foreach ($rawSchedules as $row) {
        $scheduleData[$row['day_name']][] = $row;
    }
}

$title = 'Kelola Jadwal Pelajaran';
ob_start();
?>

<div class="space-y-6">
    <!-- Header Section -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 pb-5">
        <div>
            <h1 class="text-3xl font-extrabold text-slate-800 dark:text-slate-100 tracking-tight flex items-center gap-2">
                <span>📅</span> <?php echo htmlspecialchars($title); ?>
            </h1>
            <p class="text-slate-500 dark:text-slate-400 mt-1">
                Atur slot jam pelajaran, istirahat, dan alokasi ruangan per kelas.
            </p>
        </div>
        
        <?php if ($selectedClassId > 0): ?>
        <div class="flex gap-2">
            <!-- Clear Schedule Form -->
            <form method="post" data-confirm="Apakah Anda yakin ingin mengosongkan seluruh jadwal untuk kelas terpilih?" class="inline">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" value="clear_all" />
                <input type="hidden" name="class_id" value="<?php echo $selectedClassId; ?>" />
                <input type="hidden" name="academic_year_id" value="<?php echo $selectedYearId; ?>" />
                <input type="hidden" name="semester_id" value="<?php echo $selectedSemId; ?>" />
                <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />
                <button type="submit" class="px-4 py-2 text-xs font-semibold text-rose-600 hover:text-white border border-rose-200 dark:border-rose-800/40 hover:bg-rose-600 rounded-xl transition duration-150">
                    🗑️ Kosongkan Jadwal
                </button>
            </form>

            <!-- Auto Populate Form -->
            <form method="post" class="inline">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" value="auto_populate" />
                <input type="hidden" name="class_id" value="<?php echo $selectedClassId; ?>" />
                <input type="hidden" name="academic_year_id" value="<?php echo $selectedYearId; ?>" />
                <input type="hidden" name="semester_id" value="<?php echo $selectedSemId; ?>" />
                <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />
                <button type="submit" class="px-4 py-2 text-xs font-semibold text-blue-600 hover:text-white border border-blue-200 dark:border-blue-800/40 hover:bg-blue-600 rounded-xl transition duration-150">
                    ⚡ Terapkan Template Default
                </button>
            </form>

            <button onclick="openAddModal()" class="px-4 py-2 text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white rounded-xl shadow-sm transition duration-150">
                ➕ Tambah Slot Jadwal
            </button>
        </div>
        <?php endif; ?>
    </div>

    <!-- Filters Section -->
    <div class="bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/40 dark:border-slate-800/40 p-5 rounded-2xl shadow-sm">
        <form method="get" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <!-- Grade Filter -->
            <div class="grid gap-1.5">
                <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Tingkat Kelas</label>
                <select name="grade" onchange="this.form.submit()" class="border border-slate-350 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none transition duration-150">
                    <option value="">Semua Tingkat</option>
                    <option value="VII" <?php echo $selectedGrade === 'VII' ? 'selected' : ''; ?>>Kelas VII</option>
                    <option value="VIII" <?php echo $selectedGrade === 'VIII' ? 'selected' : ''; ?>>Kelas VIII</option>
                    <option value="IX" <?php echo $selectedGrade === 'IX' ? 'selected' : ''; ?>>Kelas IX</option>
                </select>
            </div>

            <!-- Class Selector -->
            <div class="grid gap-1.5">
                <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Kelas</label>
                <select name="class_id" onchange="this.form.submit()" class="border border-slate-350 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none transition duration-150">
                    <?php if (empty($classes)): ?>
                        <option value="">Tidak ada kelas</option>
                    <?php else: ?>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>" <?php echo $selectedClassId === (int)$c['id'] ? 'selected' : ''; ?>>
                                Kelas <?php echo htmlspecialchars($c['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <!-- Academic Year Selector -->
            <div class="grid gap-1.5">
                <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Tahun Akademik</label>
                <select name="academic_year_id" onchange="this.form.submit()" class="border border-slate-350 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none transition duration-150">
                    <?php foreach ($academicYears as $ay): ?>
                        <option value="<?php echo (int)$ay['id']; ?>" <?php echo $selectedYearId === (int)$ay['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($ay['name']); ?> <?php echo $ay['is_active'] ? '(Aktif)' : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Semester Selector -->
            <div class="grid gap-1.5">
                <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Semester</label>
                <select name="semester_id" onchange="this.form.submit()" class="border border-slate-350 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none transition duration-150">
                    <?php 
                    foreach ($semesters as $sem): 
                        // Only show semesters belonging to the selected academic year
                        if ((int)$sem['academic_year_id'] !== $selectedYearId) continue;
                    ?>
                        <option value="<?php echo (int)$sem['id']; ?>" <?php echo $selectedSemId === (int)$sem['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sem['name']); ?> <?php echo $sem['is_active'] ? '(Aktif)' : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>

    <!-- Daily Timeline Grid -->
    <?php if ($selectedClassId === 0): ?>
        <div class="bg-white dark:bg-slate-800/40 border border-slate-200 dark:border-slate-700/60 rounded-2xl p-10 text-center text-slate-500 space-y-3">
            <p class="font-semibold text-lg text-slate-700 dark:text-slate-300">Belum Ada Kelas</p>
            <p class="text-sm">Silakan buat kelas terlebih dahulu di modul Kelola Kelas.</p>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <?php 
            $daysList = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
            foreach ($daysList as $dayName): 
                $daySlots = $scheduleData[$dayName] ?? [];
            ?>
                <div class="bg-white/60 dark:bg-slate-800/40 backdrop-blur-md border border-slate-200/50 dark:border-slate-700/50 rounded-2xl p-5 shadow-sm flex flex-col justify-between">
                    <div>
                        <!-- Day Header -->
                        <div class="flex items-center justify-between border-b border-slate-150 dark:border-slate-800 pb-3 mb-4">
                            <h3 class="font-bold text-base text-slate-800 dark:text-slate-100 flex items-center gap-2">
                                <span>📅</span> <?php echo $dayName; ?>
                            </h3>
                            <span class="text-xs text-slate-400 font-semibold bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded-full">
                                <?php echo count($daySlots); ?> Slot
                            </span>
                        </div>

                        <!-- Slots Timeline -->
                        <?php if (empty($daySlots)): ?>
                            <div class="flex flex-col items-center justify-center py-10 text-center text-slate-400 dark:text-slate-500 space-y-2">
                                <span class="text-2xl opacity-40">💤</span>
                                <p class="text-xs font-semibold">Tidak ada jadwal</p>
                                <button onclick="openAddModalWithDay('<?php echo $dayName; ?>')" class="text-[11px] text-blue-600 dark:text-blue-400 hover:underline mt-1">
                                    ➕ Tambah Slot
                                </button>
                            </div>
                        <?php else: ?>
                            <div class="space-y-3 max-h-[400px] overflow-y-auto pr-1">
                                <?php foreach ($daySlots as $slot): ?>
                                    <div class="p-3 rounded-xl border relative transition-all duration-150 <?php 
                                        echo $slot['is_break'] 
                                        ? 'bg-amber-500/5 border-amber-500/20 dark:bg-amber-500/10' 
                                        : 'bg-slate-50/50 dark:bg-slate-900/30 border-slate-200/50 dark:border-slate-800/40'; 
                                    ?> hover:border-slate-350 dark:hover:border-slate-700">
                                        <!-- Slot Action buttons -->
                                        <div class="absolute top-3 right-3 flex items-center gap-1.5 opacity-80 hover:opacity-100">
                                            <button onclick='openEditModal(<?php echo json_encode($slot); ?>)' class="text-slate-400 hover:text-blue-600 dark:hover:text-blue-400 transition" title="Ubah">
                                                ✏️
                                            </button>
                                            <form method="post" data-confirm="Hapus slot jadwal ini?" class="inline">
                                                <?php echo CSRFProtection::tokenField(); ?>
                                                <input type="hidden" name="action" value="delete" />
                                                <input type="hidden" name="id" value="<?php echo $slot['id']; ?>" />
                                                <button type="submit" class="text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 transition" title="Hapus">
                                                    🗑️
                                                </button>
                                            </form>
                                        </div>

                                        <div class="flex items-start gap-2.5">
                                            <!-- Time Badge -->
                                            <div class="shrink-0 text-center">
                                                <span class="block text-[11px] font-bold text-slate-800 dark:text-slate-200 bg-slate-200/50 dark:bg-slate-800 px-2 py-0.5 rounded-lg">
                                                    <?php echo date('H:i', strtotime($slot['start_time'])); ?>
                                                </span>
                                                <span class="block text-[9px] text-slate-400 mt-0.5">s/d</span>
                                                <span class="block text-[11px] font-bold text-slate-800 dark:text-slate-200 bg-slate-200/50 dark:bg-slate-800 px-2 py-0.5 rounded-lg mt-0.5">
                                                    <?php echo date('H:i', strtotime($slot['end_time'])); ?>
                                                </span>
                                            </div>

                                            <div class="min-w-0 pr-6">
                                                <?php if ($slot['is_break']): ?>
                                                    <h4 class="font-bold text-sm text-amber-700 dark:text-amber-400 flex items-center gap-1">
                                                        <span>☕</span> <?php echo htmlspecialchars($slot['break_label'] ?: 'Istirahat'); ?>
                                                    </h4>
                                                <?php else: ?>
                                                    <h4 class="font-bold text-sm text-slate-850 dark:text-slate-200 truncate">
                                                        <?php echo htmlspecialchars($slot['subject_name'] ?: 'Mata Pelajaran'); ?>
                                                    </h4>
                                                <?php endif; ?>
                                                
                                                <?php if ($slot['room_name']): ?>
                                                    <p class="text-[10px] text-slate-400 dark:text-slate-500 mt-1 flex items-center gap-0.5">
                                                        <span>📍</span> <?php echo htmlspecialchars($slot['room_name']); ?>
                                                    </p>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Add/Edit Modal -->
<div id="scheduleModal" class="fixed inset-0 bg-black/55 dark:bg-slate-950/80 hidden z-50 overflow-y-auto">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white dark:bg-slate-900 border border-slate-200/30 dark:border-slate-800/30 rounded-2xl p-6 w-full max-w-md shadow-2xl relative">
            <h3 class="text-xl font-bold text-slate-900 dark:text-slate-100 mb-4" id="modalTitle">Tambah Slot Jadwal</h3>
            
            <form method="post" id="scheduleForm" class="space-y-4">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" id="formAction" value="create" />
                <input type="hidden" name="id" id="formId" value="" />
                <input type="hidden" name="class_id" value="<?php echo $selectedClassId; ?>" />
                <input type="hidden" name="academic_year_id" value="<?php echo $selectedYearId; ?>" />
                <input type="hidden" name="semester_id" value="<?php echo $selectedSemId; ?>" />
                <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />

                <!-- Hari Selector -->
                <div class="grid gap-1.5">
                    <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Hari</label>
                    <select name="day_name" id="formDayName" class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" required>
                        <option value="Senin">Senin</option>
                        <option value="Selasa">Selasa</option>
                        <option value="Rabu">Rabu</option>
                        <option value="Kamis">Kamis</option>
                        <option value="Jumat">Jumat</option>
                        <option value="Sabtu">Sabtu</option>
                    </select>
                </div>

                <!-- Waktu Row -->
                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-1.5">
                        <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Jam Mulai</label>
                        <input type="time" name="start_time" id="formStartTime" class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" required />
                    </div>
                    <div class="grid gap-1.5">
                        <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Jam Selesai</label>
                        <input type="time" name="end_time" id="formEndTime" class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" required />
                    </div>
                </div>

                <!-- Break Toggle -->
                <div class="flex items-center gap-2.5 py-1">
                    <input type="checkbox" name="is_break" id="formIsBreak" value="1" onchange="toggleBreakMode()" class="rounded border-slate-300 dark:border-slate-700 text-blue-600 focus:ring-blue-500 h-4.5 w-4.5" />
                    <label for="formIsBreak" class="text-sm font-semibold text-slate-750 dark:text-slate-300">Merupakan Istirahat / Kegiatan Non-Pelajaran</label>
                </div>

                <!-- Subject Selector (Non-Break) -->
                <div class="grid gap-1.5" id="subjectGroup">
                    <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Mata Pelajaran</label>
                    <select name="subject_id" id="formSubjectId" class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full">
                        <option value="">- Pilih Mata Pelajaran -</option>
                        <?php foreach ($subjects as $sub): ?>
                            <option value="<?php echo (int)$sub['id']; ?>"><?php echo htmlspecialchars($sub['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Break Label (Break Only) -->
                <div class="grid gap-1.5 hidden" id="breakLabelGroup">
                    <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Label Istirahat / Kegiatan</label>
                    <input type="text" name="break_label" id="formBreakLabel" placeholder="Contoh: Istirahat pertama, Sholat Jumat, dll." class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" />
                </div>

                <!-- Ruangan -->
                <div class="grid gap-1.5">
                    <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Nama Ruangan / Tempat</label>
                    <input type="text" name="room_name" id="formRoomName" placeholder="Contoh: Ruang VII A, Lab IPA, Lapangan" class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" />
                </div>

                <div class="flex gap-2.5 mt-6 border-t border-slate-100 dark:border-slate-800 pt-4">
                    <button type="submit" class="flex-1 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold transition">Simpan</button>
                    <button type="button" onclick="closeModal()" class="flex-1 px-4 py-2.5 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-xl font-bold transition">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openAddModal() {
    document.getElementById('modalTitle').textContent = 'Tambah Slot Jadwal';
    document.getElementById('formAction').value = 'create';
    document.getElementById('formId').value = '';
    document.getElementById('formDayName').value = 'Senin';
    document.getElementById('formStartTime').value = '';
    document.getElementById('formEndTime').value = '';
    document.getElementById('formIsBreak').checked = false;
    document.getElementById('formSubjectId').value = '';
    document.getElementById('formBreakLabel').value = '';
    document.getElementById('formRoomName').value = '';
    toggleBreakMode();
    document.getElementById('scheduleModal').classList.remove('hidden');
}

function openAddModalWithDay(dayName) {
    openAddModal();
    document.getElementById('formDayName').value = dayName;
}

function openEditModal(slot) {
    document.getElementById('modalTitle').textContent = 'Ubah Slot Jadwal';
    document.getElementById('formAction').value = 'update';
    document.getElementById('formId').value = slot.id;
    document.getElementById('formDayName').value = slot.day_name;
    document.getElementById('formStartTime').value = slot.start_time.substring(0, 5);
    document.getElementById('formEndTime').value = slot.end_time.substring(0, 5);
    
    const isBreak = parseInt(slot.is_break) === 1;
    document.getElementById('formIsBreak').checked = isBreak;
    document.getElementById('formSubjectId').value = slot.subject_id || '';
    document.getElementById('formBreakLabel').value = slot.break_label || '';
    document.getElementById('formRoomName').value = slot.room_name || '';
    
    toggleBreakMode();
    document.getElementById('scheduleModal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('scheduleModal').classList.add('hidden');
}

function toggleBreakMode() {
    const isBreak = document.getElementById('formIsBreak').checked;
    const subjectGroup = document.getElementById('subjectGroup');
    const breakLabelGroup = document.getElementById('breakLabelGroup');
    
    if (isBreak) {
        subjectGroup.classList.add('hidden');
        breakLabelGroup.classList.remove('hidden');
        document.getElementById('formSubjectId').required = false;
        document.getElementById('formBreakLabel').required = true;
    } else {
        subjectGroup.classList.remove('hidden');
        breakLabelGroup.classList.add('hidden');
        document.getElementById('formSubjectId').required = true;
        document.getElementById('formBreakLabel').required = false;
    }
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
