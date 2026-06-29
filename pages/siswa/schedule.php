<?php
require __DIR__ . '/../../config/config.php';
requireRole(['siswa']);
require_once __DIR__ . '/../../config/academic.php';
require_once __DIR__ . '/../../config/school_settings.php';

$title = t('class_schedule') ?? 'Jadwal Pelajaran';

// 1. Create jadwal_pelajaran table if not exists
$pdo->exec("
    CREATE TABLE IF NOT EXISTS jadwal_pelajaran (
        id INT AUTO_INCREMENT PRIMARY KEY,
        class_id INT NOT NULL,
        academic_year_id INT NOT NULL,
        semester_id INT NOT NULL,
        day_name ENUM('Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu') NOT NULL,
        start_time TIME NOT NULL,
        end_time TIME NOT NULL,
        subject_id INT NULL,
        is_break TINYINT(1) DEFAULT 0,
        break_label VARCHAR(100) NULL,
        room_name VARCHAR(50) NULL,
        CONSTRAINT fk_jp_class FOREIGN KEY (class_id) REFERENCES kelas(id) ON DELETE CASCADE,
        CONSTRAINT fk_jp_subject FOREIGN KEY (subject_id) REFERENCES mata_pelajaran(id) ON DELETE SET NULL
    )
");

// 2. Seed lessons if database table is empty
$hasData = (int)$pdo->query("SELECT COUNT(*) FROM jadwal_pelajaran")->fetchColumn();
if ($hasData === 0) {
    $subjects = $pdo->query("SELECT id, name FROM mata_pelajaran")->fetchAll();
    $subMap = [];
    foreach ($subjects as $s) {
        $subMap[strtolower($s['name'])] = (int)$s['id'];
    }
    
    $academic = $pdo->query("
        SELECT ay.id AS year_id, sem.id AS sem_id
        FROM tahun_akademik ay
        JOIN semester sem ON sem.academic_year_id = ay.id
        WHERE ay.is_active = 1 AND sem.is_active = 1
        LIMIT 1
    ")->fetch();
    
    if ($academic) {
        $yearId = (int)$academic['year_id'];
        $semId = (int)$academic['sem_id'];
        $classes = $pdo->query("SELECT id, name FROM kelas")->fetchAll();
        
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
        
        $insertStmt = $pdo->prepare("
            INSERT INTO jadwal_pelajaran (class_id, academic_year_id, semester_id, day_name, start_time, end_time, subject_id, is_break, break_label, room_name)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        foreach ($classes as $c) {
            $classId = (int)$c['id'];
            $className = $c['name'];
            
            foreach ($template as $day => $slots) {
                foreach ($slots as $s) {
                    $subId = null;
                    if ($s['subject'] !== null) {
                        $subId = $subMap[$s['subject']] ?? null;
                    }
                    
                    $room = $s['room'];
                    if ($room === 'Ruang') {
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
                }
            }
        }
    }
}

// 3. Retrieve student and schedule data
$student = $pdo->prepare('
    SELECT s.id, s.name, s.class_id, c.name AS class_name 
    FROM siswa s 
    LEFT JOIN kelas c ON c.id = s.class_id 
    WHERE s.user_id = ?
    LIMIT 1
');
$student->execute([$_SESSION['user']['id']]);
$student = $student->fetch();

$activeYear = getActiveAcademicYear($pdo);
$activeSem = getActiveSemester($pdo);
$yearId = $activeYear ? (int)$activeYear['id'] : 0;
$semId = $activeSem ? (int)$activeSem['id'] : 0;

$daysMapping = [
    'Sunday' => 'Minggu',
    'Monday' => 'Senin',
    'Tuesday' => 'Selasa',
    'Wednesday' => 'Rabu',
    'Thursday' => 'Kamis',
    'Friday' => 'Jumat',
    'Saturday' => 'Sabtu'
];
$todayName = $daysMapping[date('l')] ?? 'Senin';

$selectedDay = $_GET['day'] ?? ($todayName === 'Minggu' ? 'Senin' : $todayName);
if (!in_array($selectedDay, ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'], true)) {
    $selectedDay = 'Senin';
}

$selectedDaySchedule = [];
if ($student) {
    $stmt = $pdo->prepare('
        SELECT jp.*, sub.name AS subject_name, u.name AS teacher_name
        FROM jadwal_pelajaran jp
        LEFT JOIN mata_pelajaran sub ON sub.id = jp.subject_id
        LEFT JOIN penugasan_guru pg ON pg.class_id = jp.class_id AND pg.subject_id = jp.subject_id
        LEFT JOIN pengguna u ON u.id = pg.teacher_id
        WHERE jp.class_id = ? AND jp.academic_year_id = ? AND jp.semester_id = ? AND jp.day_name = ?
        ORDER BY jp.start_time ASC
    ');
    $stmt->execute([$student['class_id'], $yearId, $semId, $selectedDay]);
    $selectedDaySchedule = $stmt->fetchAll();
}

// Flags continuation lessons
$prevSubjectId = null;
$scheduleWithFlags = [];
foreach ($selectedDaySchedule as $slot) {
    $isContinuation = false;
    if ($slot['subject_id'] !== null && $slot['subject_id'] === $prevSubjectId) {
        $isContinuation = true;
    }
    $slot['is_continuation'] = $isContinuation;
    $scheduleWithFlags[] = $slot;
    $prevSubjectId = $slot['subject_id'];
}

// Calculate summary counts
$totalLessons = 0;
$distinctSubjects = [];
$homeTime = '-';

foreach ($selectedDaySchedule as $slot) {
    if ($slot['is_break'] == 0) {
        $totalLessons++;
        if ($slot['subject_id'] !== null) {
            $distinctSubjects[$slot['subject_id']] = true;
        }
    }
    $homeTime = date('H:i', strtotime($slot['end_time']));
}
$mapelCount = count($distinctSubjects);

// Today's schedule for next lesson warning banner
$todaySchedule = [];
if ($student && $todayName !== 'Minggu') {
    $stmt = $pdo->prepare('
        SELECT jp.*, sub.name AS subject_name, u.name AS teacher_name
        FROM jadwal_pelajaran jp
        LEFT JOIN mata_pelajaran sub ON sub.id = jp.subject_id
        LEFT JOIN penugasan_guru pg ON pg.class_id = jp.class_id AND pg.subject_id = jp.subject_id
        LEFT JOIN pengguna u ON u.id = pg.teacher_id
        WHERE jp.class_id = ? AND jp.academic_year_id = ? AND jp.semester_id = ? AND jp.day_name = ?
        ORDER BY jp.start_time ASC
    ');
    $stmt->execute([$student['class_id'], $yearId, $semId, $todayName]);
    $todaySchedule = $stmt->fetchAll();
}

// Next lesson banner calculation
$nextLesson = null;
$minutesLeft = 0;
$nowTime = date('H:i:s');
foreach ($todaySchedule as $slot) {
    if ($slot['is_break'] == 0 && $slot['start_time'] > $nowTime) {
        $diff = strtotime($slot['start_time']) - strtotime($nowTime);
        if ($diff > 0 && $diff <= 15 * 60) {
            $nextLesson = $slot;
            $minutesLeft = round($diff / 60);
            break;
        }
    }
}

// Full week query for grid view
$fullWeekSchedule = [];
if ($student) {
    $stmt = $pdo->prepare('
        SELECT jp.*, sub.name AS subject_name, u.name AS teacher_name
        FROM jadwal_pelajaran jp
        LEFT JOIN mata_pelajaran sub ON sub.id = jp.subject_id
        LEFT JOIN penugasan_guru pg ON pg.class_id = jp.class_id AND pg.subject_id = jp.subject_id
        LEFT JOIN pengguna u ON u.id = pg.teacher_id
        WHERE jp.class_id = ? AND jp.academic_year_id = ? AND jp.semester_id = ?
        ORDER BY jp.day_name, jp.start_time ASC
    ');
    $stmt->execute([$student['class_id'], $yearId, $semId]);
    $fullWeekRaw = $stmt->fetchAll();
    
    // Group by day name
    foreach ($fullWeekRaw as $row) {
        $fullWeekSchedule[$row['day_name']][] = $row;
    }
}

if (!function_exists('indonesianDate')) {
    function indonesianDate($dateStr) {
        $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $months = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $time = strtotime($dateStr);
        $day = $days[date('w', $time)];
        $d = date('j', $time);
        $m = $months[date('n', $time)];
        $y = date('Y', $time);
        return "$day, $d $m $y";
    }
}

if (!function_exists('getSubjectColor')) {
    function getSubjectColor($subjectName) {
        $colors = [
            'bahasa indonesia' => ['bg' => 'bg-teal-50 text-teal-700 border-teal-200 dark:bg-teal-950/20 dark:text-teal-400 dark:border-teal-900/30', 'dot' => 'bg-teal-500'],
            'matematika' => ['bg' => 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/20 dark:text-indigo-400 dark:border-indigo-900/30', 'dot' => 'bg-indigo-500'],
            'ipa' => ['bg' => 'bg-cyan-50 text-cyan-700 border-cyan-200 dark:bg-cyan-950/20 dark:text-cyan-400 dark:border-cyan-900/30', 'dot' => 'bg-cyan-500'],
            'pjok' => ['bg' => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/20 dark:text-amber-400 dark:border-amber-900/30', 'dot' => 'bg-amber-500'],
            'ppkn' => ['bg' => 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-950/20 dark:text-purple-400 dark:border-purple-900/30', 'dot' => 'bg-purple-500'],
            'bahasa inggris' => ['bg' => 'bg-pink-50 text-pink-700 border-pink-200 dark:bg-pink-950/20 dark:text-pink-400 dark:border-pink-900/30', 'dot' => 'bg-pink-500'],
            'ips' => ['bg' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/20 dark:text-emerald-400 dark:border-emerald-900/30', 'dot' => 'bg-emerald-500'],
            'informatika' => ['bg' => 'bg-violet-50 text-violet-700 border-violet-200 dark:bg-violet-950/20 dark:text-violet-400 dark:border-violet-900/30', 'dot' => 'bg-violet-500'],
            'seni budaya' => ['bg' => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/20 dark:text-rose-400 dark:border-rose-900/30', 'dot' => 'bg-rose-500'],
            'prakarya' => ['bg' => 'bg-orange-50 text-orange-700 border-orange-200 dark:bg-orange-950/20 dark:text-orange-400 dark:border-orange-900/30', 'dot' => 'bg-orange-500'],
        ];
        
        $key = strtolower(trim($subjectName));
        return $colors[$key] ?? ['bg' => 'bg-slate-50 text-slate-700 border-slate-200 dark:bg-slate-900/30 dark:text-slate-400 dark:border-slate-800/30', 'dot' => 'bg-slate-500'];
    }
}

ob_start();
?>

<?php if ($student): ?>
<div class="flex items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-extrabold text-slate-900 dark:text-white font-display flex items-center gap-2">
            <span>📅</span> <?php echo t('class_schedule'); ?>
        </h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1 font-medium"><?php echo indonesianDate(date('Y-m-d')); ?></p>
    </div>
    
    <!-- View Switcher Toggle -->
    <div class="flex items-center bg-slate-100 dark:bg-slate-850 p-1 rounded-xl border border-slate-200/40 dark:border-slate-700/40">
        <button id="btn-timeline" onclick="setViewMode('timeline')" class="view-mode-btn px-4 py-1.5 rounded-lg text-xs font-semibold transition-all duration-200">Timeline</button>
        <button id="btn-weekly" onclick="setViewMode('weekly')" class="view-mode-btn px-4 py-1.5 rounded-lg text-xs font-semibold transition-all duration-200">Mingguan</button>
    </div>
</div>

<!-- Summary Bar (3 columns) -->
<div class="grid grid-cols-3 gap-4 mb-6">
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-4 text-center shadow-sm">
        <div class="text-2xl font-extrabold text-blue-600 dark:text-blue-400 font-display"><?php echo $totalLessons; ?></div>
        <div class="text-[10px] sm:text-xs font-medium text-slate-500 dark:text-slate-400 mt-0.5">Jam Pelajaran</div>
    </div>
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-4 text-center shadow-sm">
        <div class="text-2xl font-extrabold text-violet-600 dark:text-violet-400 font-display"><?php echo $mapelCount; ?></div>
        <div class="text-[10px] sm:text-xs font-medium text-slate-500 dark:text-slate-400 mt-0.5">Mata Pelajaran</div>
    </div>
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-4 text-center shadow-sm">
        <div class="text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 font-display"><?php echo $homeTime; ?></div>
        <div class="text-[10px] sm:text-xs font-medium text-slate-500 dark:text-slate-400 mt-0.5">Jam Pulang</div>
    </div>
</div>

<!-- Pelajaran Berikutnya Warning Banner -->
<?php if ($nextLesson): ?>
<div class="mb-6 flex items-center gap-3 p-4 rounded-xl border border-amber-200/50 bg-amber-50 dark:bg-amber-950/20 dark:border-amber-900/30 text-amber-800 dark:text-amber-200 shadow-sm animate-pulse-subtle">
    <span class="text-lg">🔔</span>
    <span class="text-sm font-semibold">
        Pelajaran berikutnya: <b class="font-bold text-slate-900 dark:text-white"><?php echo htmlspecialchars($nextLesson['subject_name']); ?></b> · 
        <span class="text-amber-700 dark:text-amber-300 font-medium"><?php echo $minutesLeft; ?> menit lagi</span> · 
        <span class="text-amber-600 dark:text-amber-400"><?php echo htmlspecialchars($nextLesson['room_name'] ?? '-'); ?></span>
    </span>
</div>
<?php endif; ?>

<!-- TIMELINE VIEW -->
<div id="timelineView" class="view-mode-container space-y-6">
    <!-- Day Navigation Tabs -->
    <div class="flex overflow-x-auto gap-2 pb-2 scrollbar-none border-b border-slate-200 dark:border-slate-850 -mx-4 px-4 sm:mx-0 sm:px-0">
        <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] as $day): 
            $isActiveDay = ($selectedDay === $day);
            $isToday = ($todayName === $day);
            
            if ($isActiveDay) {
                $tabClass = 'bg-blue-600 text-white shadow-md shadow-blue-500/20';
            } else {
                $tabClass = 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-350 hover:bg-slate-200 dark:hover:bg-slate-700';
            }
        ?>
        <a href="?day=<?php echo $day; ?>" class="px-4 py-2 rounded-xl text-xs font-semibold tracking-wide shrink-0 transition-all duration-200 <?php echo $tabClass; ?>">
            <?php echo $day; ?><?php echo $isToday ? ' · Hari ini' : ''; ?>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Timeline Content -->
    <?php if (empty($scheduleWithFlags)): ?>
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-8 text-center text-slate-500 shadow-sm">
        🚫 Tidak ada pelajaran hari ini
    </div>
    <?php else: ?>
    <div class="relative pl-6 sm:pl-8 border-l-2 border-slate-200 dark:border-slate-800 ml-4 py-2 space-y-5">
        <?php foreach ($scheduleWithFlags as $slot): 
            $startTimeStr = date('H:i', strtotime($slot['start_time']));
            $endTimeStr = date('H:i', strtotime($slot['end_time']));
            $durationMin = round((strtotime($slot['end_time']) - strtotime($slot['start_time'])) / 60);
            
            $isActive = false;
            if ($selectedDay === $todayName) {
                $curr = date('H:i:s');
                if ($curr >= $slot['start_time'] && $curr <= $slot['end_time']) {
                    $isActive = true;
                }
            }
            
            if ($slot['is_break']) {
                // Break card styling
                $cardBorder = 'border-dashed border-slate-200 dark:border-slate-750 bg-slate-50/50 dark:bg-slate-900/10';
                $dotColor = 'bg-slate-300 dark:bg-slate-700 ring-slate-100 dark:ring-slate-900';
            } else {
                $theme = getSubjectColor($slot['subject_name']);
                $dotColor = $theme['dot'] . ' ring-white dark:ring-slate-900';
                if ($isActive) {
                    $cardBorder = 'bg-blue-50/70 border-blue-300 dark:bg-blue-950/20 dark:border-blue-800 ring-2 ring-blue-500/10';
                } else {
                    $cardBorder = 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600 transition-colors';
                }
            }
        ?>
        <div class="relative group">
            <!-- Time Indicator (Absolute Left) -->
            <div class="absolute -left-[5.5rem] sm:-left-[6.5rem] top-4 text-right pr-4 shrink-0 select-none">
                <span class="block text-xs font-bold text-slate-900 dark:text-white"><?php echo $startTimeStr; ?></span>
                <span class="block text-[10px] text-slate-400 dark:text-slate-500 font-medium mt-0.5"><?php echo $endTimeStr; ?></span>
            </div>
            
            <!-- Timeline Dot -->
            <span class="absolute -left-[1.95rem] sm:-left-[2.5rem] top-5 h-3.5 w-3.5 rounded-full ring-4 <?php echo $dotColor; ?> transition-transform group-hover:scale-125 duration-200"></span>
            
            <!-- Lesson Card -->
            <div class="border rounded-2xl p-4 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-3 <?php echo $cardBorder; ?>">
                <div>
                    <?php if ($slot['is_break']): ?>
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-bold text-slate-500 dark:text-slate-400">☕ <?php echo htmlspecialchars($slot['break_label']); ?></span>
                            <span class="text-xs text-slate-400 dark:text-slate-500 font-semibold">• <?php echo $durationMin; ?> menit</span>
                        </div>
                    <?php else: ?>
                        <div class="flex flex-wrap items-center gap-2">
                            <h4 class="text-sm font-bold text-slate-800 dark:text-white">
                                <?php echo htmlspecialchars($slot['subject_name']); ?>
                                <?php if ($slot['is_continuation']): ?>
                                    <span class="text-xs font-normal text-slate-400 italic">(lanjutan)</span>
                                <?php endif; ?>
                            </h4>
                            
                            <?php if ($isActive): ?>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-600 text-white animate-pulse">Sedang berlangsung</span>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Teacher and Room Info details -->
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 mt-2 text-xs text-slate-500 dark:text-slate-400">
                            <span class="flex items-center gap-1">
                                <span class="text-slate-400">👤</span> <?php echo htmlspecialchars($slot['teacher_name'] ?? 'Guru Pengampu'); ?>
                            </span>
                            <span class="flex items-center gap-1">
                                <span class="text-slate-400">📍</span> <?php echo htmlspecialchars($slot['room_name'] ?? '-'); ?>
                            </span>
                            <span class="flex items-center gap-1">
                                <span class="text-slate-400">⏱️</span> <?php echo $durationMin; ?> menit
                            </span>
                        </div>
                    <?php endif; ?>
                </div>
                
                <?php if (!$slot['is_break']): 
                    $theme = getSubjectColor($slot['subject_name']);
                ?>
                <div class="shrink-0 flex items-center md:justify-end">
                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider <?php echo $theme['bg']; ?>">
                        <?php echo htmlspecialchars($slot['subject_name']); ?>
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- WEEKLY GRID VIEW -->
<div id="weeklyView" class="view-mode-container hidden overflow-x-auto border border-slate-200 dark:border-slate-700 rounded-2xl shadow-sm bg-white dark:bg-slate-800 p-4">
    <table class="w-full text-xs min-w-[800px] border-collapse">
        <thead>
            <tr class="border-b border-slate-200 dark:border-slate-700 text-slate-450 dark:text-slate-500 font-bold">
                <th class="py-2.5 px-3 w-24 text-left">Jam / Waktu</th>
                <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] as $d): ?>
                    <th class="py-2.5 px-3 text-center border-l border-slate-100 dark:border-slate-750 <?php echo $todayName === $d ? 'text-blue-600 dark:text-blue-400 bg-blue-50/20' : ''; ?>">
                        <?php echo $d; ?>
                    </th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-750">
            <?php 
            // Fetch all time slots from Friday template since it is the most complete set
            $timeSlots = [
                ['start' => '07:00', 'end' => '07:40'],
                ['start' => '07:40', 'end' => '08:20'],
                ['start' => '08:20', 'end' => '09:00'],
                ['start' => '09:00', 'end' => '09:20'],
                ['start' => '09:20', 'end' => '10:00'],
                ['start' => '10:00', 'end' => '10:40'],
                ['start' => '10:40', 'end' => '11:00'],
                ['start' => '11:00', 'end' => '11:45'], // PJOK jumat starts here, adjust mapping logic to closest match
                ['start' => '11:45', 'end' => '12:30'],
                ['start' => '12:30', 'end' => '13:10'],
                ['start' => '13:10', 'end' => '13:40'],
                ['start' => '13:40', 'end' => '14:10'],
            ];
            
            foreach ($timeSlots as $idx => $ts):
                $st = $ts['start'];
                $et = $ts['end'];
            ?>
            <tr class="hover:bg-slate-50/30 dark:hover:bg-slate-800/10 transition-colors">
                <td class="py-3 px-3 font-semibold text-slate-500 dark:text-slate-400">
                    <?php echo $st; ?> - <?php echo $et; ?>
                </td>
                <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] as $d): 
                    $dayLessons = $fullWeekSchedule[$d] ?? [];
                    // Find a lesson starting at or around this slot index
                    $slotData = $dayLessons[$idx] ?? null;
                ?>
                    <td class="p-2 border-l border-slate-100 dark:border-slate-750 text-center <?php echo $todayName === $d ? 'bg-blue-50/10' : ''; ?>">
                        <?php if ($slotData): ?>
                            <?php if ($slotData['is_break']): ?>
                                <span class="text-[10px] text-slate-450 italic font-semibold"><?php echo htmlspecialchars($slotData['break_label']); ?></span>
                            <?php else: 
                                $theme = getSubjectColor($slotData['subject_name']);
                            ?>
                                <div class="p-1.5 rounded-lg border <?php echo $theme['bg']; ?> shadow-sm">
                                    <div class="font-bold text-[10px] leading-tight mb-0.5 truncate"><?php echo htmlspecialchars($slotData['subject_name']); ?></div>
                                    <div class="text-[9px] text-slate-550 dark:text-slate-400 font-medium truncate"><?php echo htmlspecialchars($slotData['room_name'] ?? '-'); ?></div>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-slate-300 dark:text-slate-600">-</span>
                        <?php endif; ?>
                    </td>
                <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<script>
    function setViewMode(mode) {
        document.querySelectorAll('.view-mode-container').forEach(el => el.classList.add('hidden'));
        document.getElementById(mode + 'View').classList.remove('hidden');
        document.querySelectorAll('.view-mode-btn').forEach(btn => {
            btn.classList.remove('bg-blue-600', 'text-white', 'shadow-md', 'shadow-blue-500/20');
            btn.classList.add('bg-transparent', 'text-slate-700', 'dark:text-slate-300', 'hover:bg-slate-200/50', 'dark:hover:bg-slate-800/50');
        });
        const activeBtn = document.getElementById('btn-' + mode);
        if (activeBtn) {
            activeBtn.classList.add('bg-blue-600', 'text-white', 'shadow-md', 'shadow-blue-500/20');
            activeBtn.classList.remove('bg-transparent', 'text-slate-700', 'dark:text-slate-350', 'hover:bg-slate-200/50', 'dark:hover:bg-slate-800/50');
        }
        localStorage.setItem('schedule-view-mode', mode);
    }
    window.addEventListener('DOMContentLoaded', () => {
        const saved = localStorage.getItem('schedule-view-mode') || 'timeline';
        setViewMode(saved);
    });
</script>
<?php else: ?>
<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-6 text-center text-slate-500">
    <?php echo t('student_data_not_found'); ?>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
