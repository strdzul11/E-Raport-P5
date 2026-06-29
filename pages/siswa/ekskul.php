<?php
require __DIR__ . '/../../config/config.php';
requireRole(['siswa']);
require_once __DIR__ . '/../../config/academic.php';
require_once __DIR__ . '/../../config/school_settings.php';

$title = t('ekstrakurikuler');

$activeYear = getActiveAcademicYear($pdo);
$activeSem = getActiveSemester($pdo);

if (!$activeYear || !$activeSem) {
    $_SESSION['flash_error'] = 'Tahun ajaran atau semester aktif belum diatur. Hubungi admin.';
    header('Location: ' . route('index.php'));
    exit;
}

// 1. Get student information
$student = $pdo->prepare('
    SELECT s.id, s.name, c.name AS class_name 
    FROM siswa s 
    LEFT JOIN kelas c ON c.id = s.class_id 
    WHERE s.user_id = ?
    LIMIT 1
');
$student->execute([$_SESSION['user']['id']]);
$student = $student->fetch();

if (!$student) {
    $_SESSION['flash_error'] = t('student_data_not_found');
    header('Location: ' . route('index.php'));
    exit;
}

$studentId = (int)$student['id'];

// 2. Fetch all followed extracurriculars for this student in the active semester
$stmt = $pdo->prepare('
    SELECT se.*, e.nama, e.jenis, e.pembina, e.lokasi, e.hari, e.jam, e.kategori
    FROM siswa_ekskul se
    JOIN ekskul e ON e.id = se.id_ekskul
    WHERE se.id_siswa = ? AND se.semester = ?
    ORDER BY e.nama ASC
');
$stmt->execute([$studentId, $activeSem['name']]);
$followedEkskuls = $stmt->fetchAll();

// Check if enrolled in Pramuka
$hasPramuka = false;
foreach ($followedEkskuls as $ek) {
    if (stripos($ek['nama'], 'pramuka') !== false) {
        $hasPramuka = true;
        break;
    }
}

// 3. Process Extracurricular Statistics, Attendance Logs & Grades
$ekskulStats = [];
$totalAttendancePercentSum = 0;
$totalGradeSum = 0;
$ekskulCountWithGrades = 0;
$lowAttendanceWajibEkskulAlert = false;
$lowAttendanceWajibEkskulName = '';
$lowAttendanceWajibEkskulRate = 0;

foreach ($followedEkskuls as $ek) {
    $ekskulId = (int)$ek['id_ekskul'];
    
    // Fetch all attendance for this ekskul
    $stmtAllAbsen = $pdo->prepare('
        SELECT status 
        FROM absensi_ekskul 
        WHERE id_siswa = ? AND id_ekskul = ?
    ');
    $stmtAllAbsen->execute([$studentId, $ekskulId]);
    $allAbsen = $stmtAllAbsen->fetchAll();
    
    $totalMeetings = count($allAbsen);
    $hadirCount = 0;
    $izinCount = 0;
    $alfaCount = 0;
    foreach ($allAbsen as $ab) {
        if ($ab['status'] === 'H') {
            $hadirCount++;
        } elseif ($ab['status'] === 'I') {
            $izinCount++;
        } elseif ($ab['status'] === 'A') {
            $alfaCount++;
        }
    }
    
    $presentCount = $hadirCount + $izinCount;
    $attendanceRate = $totalMeetings > 0 ? round(($presentCount / $totalMeetings) * 100) : 100;
    $totalAttendancePercentSum += $attendanceRate;
    
    // Fetch last 14 meetings for dot grid (latest first, then reverse for chronological order)
    $stmtLast14 = $pdo->prepare('
        SELECT status, tanggal 
        FROM absensi_ekskul 
        WHERE id_siswa = ? AND id_ekskul = ?
        ORDER BY tanggal DESC
        LIMIT 14
    ');
    $stmtLast14->execute([$studentId, $ekskulId]);
    $last14 = array_reverse($stmtLast14->fetchAll());
    
    // Check warning alert if mandatory ekskul attendance is < 75%
    if ($ek['jenis'] === 'wajib' && $attendanceRate < 75) {
        $lowAttendanceWajibEkskulAlert = true;
        $lowAttendanceWajibEkskulName = $ek['nama'];
        $lowAttendanceWajibEkskulRate = $attendanceRate;
    }
    
    // Grades calculation
    if ($ek['nilai'] > 0) {
        $totalGradeSum += (int)$ek['nilai'];
        $ekskulCountWithGrades++;
    }
    
    $ekskulStats[$ekskulId] = [
        'total_meetings' => $totalMeetings,
        'hadir' => $hadirCount,
        'izin' => $izinCount,
        'alfa' => $alfaCount,
        'rate' => $attendanceRate,
        'logs' => $last14,
    ];
}

// Summary Statistics
$ekskulFollowedCount = count($followedEkskuls);
$avgAttendanceRate = $ekskulFollowedCount > 0 ? round($totalAttendancePercentSum / $ekskulFollowedCount) : 100;
$avgGradeNumeric = $ekskulCountWithGrades > 0 ? ($totalGradeSum / $ekskulCountWithGrades) : 0;

// 4. Fetch achievements list
$stmtPrestasi = $pdo->prepare('
    SELECT pe.*, e.nama AS nama_ekskul
    FROM prestasi_ekskul pe
    JOIN ekskul e ON e.id = pe.id_ekskul
    WHERE pe.id_siswa = ?
    ORDER BY pe.tanggal DESC
');
$stmtPrestasi->execute([$studentId]);
$achievements = $stmtPrestasi->fetchAll();
$totalAchievementsCount = count($achievements);

// Helper Functions (Conditional to avoid redeclarations)
if (!function_exists('getIndonesianTodayDayName')) {
    function getIndonesianTodayDayName(): string {
        $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        return $days[date('w')];
    }
}

if (!function_exists('getEkskulGradeLetter')) {
    function getEkskulGradeLetter(float $score): string {
        if ($score === null || $score <= 0) return '-';
        if ($score >= 90) return 'A';
        if ($score >= 85) return 'A-';
        if ($score >= 80) return 'B+';
        if ($score >= 75) return 'B';
        if ($score >= 70) return 'B-';
        if ($score >= 60) return 'C';
        if ($score >= 50) return 'D';
        return 'E';
    }
}

if (!function_exists('indonesianDate')) {
    function indonesianDate($dateStr) {
        if (!$dateStr) return '-';
        $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $months = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $time = strtotime($dateStr);
        if (!$time) return $dateStr;
        $day = $days[date('w', $time)];
        $d = date('j', $time);
        $m = $months[date('n', $time)];
        $y = date('Y', $time);
        return "$day, $d $m $y";
    }
}

if (!function_exists('getCategoryIcon')) {
    function getCategoryIcon(string $kategori, string $ekskulName): string {
        $kategori = strtolower($kategori);
        $name = strtolower($ekskulName);
        
        if ($kategori === 'pramuka' || strpos($name, 'pramuka') !== false) {
            return '<svg class="w-6 h-6 text-orange-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 2L2 22l10-6 10 6L12 2z"/></svg>';
        }
        if ($kategori === 'seni' || strpos($name, 'musik') !== false || strpos($name, 'suara') !== false || strpos($name, 'tari') !== false) {
            return '<svg class="w-6 h-6 text-purple-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19V6l12-3v13M9 10l12-3M9 19c0 1.657-1.343 3-3 3s-3-1.343-3-3 1.343-3 3-3 3 1.343 3 3zm12-3c0 1.657-1.343 3-3 3s-3-1.343-3-3 1.343-3 3-3 3 1.343 3 3z"/></svg>';
        }
        if ($kategori === 'olahraga' || strpos($name, 'basket') !== false || strpos($name, 'bola') !== false || strpos($name, 'futsal') !== false || strpos($name, 'bulutangkis') !== false) {
            return '<svg class="w-6 h-6 text-blue-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M6.2 6.2a8 8 0 0 1 11.6 0M6.2 17.8a8 8 0 0 0 11.6 0M2 12h20M12 2v20"/></svg>';
        }
        if ($kategori === 'bahasa' || strpos($name, 'english') !== false || strpos($name, 'debat') !== false || strpos($name, 'jurnalistik') !== false) {
            return '<svg class="w-6 h-6 text-emerald-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>';
        }
        if ($kategori === 'teknologi' || strpos($name, 'robot') !== false || strpos($name, 'komputer') !== false || strpos($name, 'coding') !== false) {
            return '<svg class="w-6 h-6 text-pink-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="2" stroke-linecap="round" stroke-linejoin="round"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 9h6v6H9V9zM9 1v3M15 1v3M9 20v3M15 20v3M20 9h3M20 15h3M1 9h3M1 15h3"/></svg>';
        }
        return '<svg class="w-6 h-6 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>';
    }
}

if (!function_exists('getTingkatLabel')) {
    function getTingkatLabel(string $tingkat): string {
        $tingkat = strtolower($tingkat);
        $mapping = [
            'kecamatan' => 'Tingkat Kecamatan',
            'kota' => 'Tingkat Kabupaten/Kota',
            'provinsi' => 'Tingkat Provinsi',
            'nasional' => 'Tingkat Nasional',
            'internasional' => 'Tingkat Internasional'
        ];
        return $mapping[$tingkat] ?? ucfirst($tingkat);
    }
}

// 5. Generate Weekly Schedule
$daysOrder = ['Senin' => 1, 'Selasa' => 2, 'Rabu' => 3, 'Kamis' => 4, 'Jumat' => 5, 'Sabtu' => 6, 'Minggu' => 7];
$schedules = [];
foreach ($followedEkskuls as $ek) {
    $schedules[] = [
        'nama' => $ek['nama'],
        'hari' => $ek['hari'],
        'jam' => $ek['jam'],
        'lokasi' => $ek['lokasi'],
        'pembina' => $ek['pembina'],
        'kategori' => $ek['kategori']
    ];
}
usort($schedules, function($a, $b) use ($daysOrder) {
    $orderA = $daysOrder[$a['hari']] ?? 99;
    $orderB = $daysOrder[$b['hari']] ?? 99;
    return $orderA <=> $orderB;
});

$todayDayName = getIndonesianTodayDayName();

// Start output buffering for layout wrapping
ob_start();
?>

<div class="space-y-6">

    <!-- Header Section -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 pb-5">
        <div>
            <h1 class="text-3xl font-extrabold text-slate-800 dark:text-slate-100 tracking-tight flex items-center gap-2">
                <span>⚽</span> <?php echo htmlspecialchars($title); ?>
            </h1>
            <p class="text-slate-500 dark:text-slate-400 mt-1">
                Kelola & pantau perkembangan kegiatan ekstrakurikuler siswa tahun ajaran <?php echo htmlspecialchars($activeYear['name'] ?? ''); ?> (<?php echo htmlspecialchars($activeSem['name'] ?? ''); ?>)
            </p>
        </div>
    </div>

    <!-- Alert Notifications -->
    <div class="space-y-4">
        <!-- Danger Alert: Not enrolled in Pramuka -->
        <?php if (!$hasPramuka): ?>
            <div class="flex gap-4 p-5 bg-rose-50 dark:bg-rose-950/20 border border-rose-200/50 dark:border-rose-900/30 rounded-2xl text-rose-800 dark:text-rose-350 animate-pulse">
                <span class="text-2xl select-none">⚠️</span>
                <div>
                    <h4 class="font-bold text-sm">Pernyataan Penting (Wajib)</h4>
                    <p class="text-xs mt-1 leading-relaxed">
                        Anda belum terdaftar dalam Ekstrakurikuler Wajib (Pramuka). Berdasarkan kurikulum nasional, seluruh siswa wajib mengikuti Pramuka. Silakan hubungi wali kelas atau pembina untuk pendaftaran.
                    </p>
                </div>
            </div>
        <?php endif; ?>

        <!-- Warning Alert: Mandatory attendance < 75% -->
        <?php if ($lowAttendanceWajibEkskulAlert): ?>
            <div class="flex gap-4 p-5 bg-amber-50 dark:bg-amber-950/20 border border-amber-200/50 dark:border-amber-900/30 rounded-2xl text-amber-800 dark:text-amber-350">
                <span class="text-2xl select-none">⚠️</span>
                <div>
                    <h4 class="font-bold text-sm">Kehadiran Rendah pada Ekskul Wajib</h4>
                    <p class="text-xs mt-1 leading-relaxed">
                        Tingkat kehadiran Anda pada Ekstrakurikuler Wajib (<strong><?php echo htmlspecialchars($lowAttendanceWajibEkskulName); ?></strong>) saat ini berada di bawah batas minimum 75% (yaitu <strong><?php echo $lowAttendanceWajibEkskulRate; ?>%</strong>). Harap lebih aktif berpartisipasi dalam pertemuan selanjutnya demi ketercapaian nilai raport.
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Summary Bar (4 Columns Grid) -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        
        <!-- 1. Count of followed ekskuls -->
        <div class="bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/40 dark:border-slate-800/40 p-5 rounded-2xl shadow-sm hover:shadow transition duration-200">
            <span class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block">Ekskul Diikuti</span>
            <div class="flex items-baseline gap-2 mt-2">
                <span class="text-3xl font-extrabold text-blue-600 dark:text-blue-400"><?php echo $ekskulFollowedCount; ?></span>
                <span class="text-xs text-slate-400">kegiatan</span>
            </div>
        </div>

        <!-- 2. Average attendance rate -->
        <div class="bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/40 dark:border-slate-800/40 p-5 rounded-2xl shadow-sm hover:shadow transition duration-200">
            <span class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block">Rata-rata Kehadiran</span>
            <div class="flex items-baseline gap-2 mt-2">
                <span class="text-3xl font-extrabold text-emerald-600 dark:text-emerald-400"><?php echo $avgAttendanceRate; ?>%</span>
                <span class="text-xs text-slate-400">latihan</span>
            </div>
        </div>

        <!-- 3. Total Achievements -->
        <div class="bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/40 dark:border-slate-800/40 p-5 rounded-2xl shadow-sm hover:shadow transition duration-200">
            <span class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block">Total Prestasi</span>
            <div class="flex items-baseline gap-2 mt-2">
                <span class="text-3xl font-extrabold text-purple-600 dark:text-purple-400"><?php echo $totalAchievementsCount; ?></span>
                <span class="text-xs text-slate-400">penghargaan</span>
            </div>
        </div>

        <!-- 4. Average score (letter format) -->
        <div class="bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/40 dark:border-slate-800/40 p-5 rounded-2xl shadow-sm hover:shadow transition duration-200">
            <span class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block">Rata-rata Nilai</span>
            <div class="flex items-baseline gap-2 mt-2">
                <span class="text-3xl font-extrabold text-pink-600 dark:text-pink-400"><?php echo getEkskulGradeLetter($avgGradeNumeric); ?></span>
                <?php if ($avgGradeNumeric > 0): ?>
                    <span class="text-xs text-slate-400">(<?php echo number_format($avgGradeNumeric, 1); ?>)</span>
                <?php endif; ?>
            </div>
        </div>

    </div>

    <!-- Followed Extracurriculars Section -->
    <div class="space-y-4">
        <h2 class="text-xl font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
            <span>📋</span> Ekstrakurikuler yang Diikuti
        </h2>

        <?php if ($ekskulFollowedCount === 0): ?>
            <div class="bg-white dark:bg-slate-800/40 border border-slate-200 dark:border-slate-700/60 rounded-2xl p-10 text-center text-slate-500 dark:text-slate-455 space-y-3 shadow-sm">
                <div class="flex justify-center">
                    <svg class="w-16 h-16 opacity-30" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                </div>
                <p class="font-semibold text-lg text-slate-700 dark:text-slate-300">Belum Mengikuti Ekstrakurikuler</p>
                <p class="text-sm">Anda belum terdaftar dalam kegiatan ekstrakurikuler apa pun pada semester ini.</p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php foreach ($followedEkskuls as $ek): 
                    $ekskulId = (int)$ek['id_ekskul'];
                    $stats = $ekskulStats[$ekskulId] ?? ['total_meetings' => 0, 'hadir' => 0, 'izin' => 0, 'alfa' => 0, 'rate' => 100, 'logs' => []];
                    
                    // Determine Progress Bar Color
                    // green >=80%, blue 60-79%, red <60%
                    if ($stats['rate'] >= 80) {
                        $progressBarColor = '#1D9E75';
                        $rateBadgeClass = 'bg-emerald-50 dark:bg-emerald-950/20 text-emerald-600 dark:text-emerald-400';
                    } elseif ($stats['rate'] >= 60) {
                        $progressBarColor = '#185FA5';
                        $rateBadgeClass = 'bg-blue-50 dark:bg-blue-950/20 text-blue-600 dark:text-blue-400';
                    } else {
                        $progressBarColor = '#E24B4A';
                        $rateBadgeClass = 'bg-rose-50 dark:bg-rose-950/20 text-rose-600 dark:text-rose-400';
                    }

                    // Dot Grid Array
                    $dots = [];
                    $logsCount = count($stats['logs']);
                    for ($i = 0; $i < 14; $i++) {
                        if ($i < $logsCount) {
                            $status = $stats['logs'][$i]['status'];
                            if ($status === 'H') {
                                $dots[] = ['color' => 'bg-[#1D9E75]', 'title' => 'Hadir - ' . indonesianDate($stats['logs'][$i]['tanggal'])];
                            } elseif ($status === 'I') {
                                $dots[] = ['color' => 'bg-amber-500', 'title' => 'Izin/Sakit - ' . indonesianDate($stats['logs'][$i]['tanggal'])];
                            } else {
                                $dots[] = ['color' => 'bg-[#E24B4A]', 'title' => 'Alfa - ' . indonesianDate($stats['logs'][$i]['tanggal'])];
                            }
                        } else {
                            $dots[] = ['color' => 'bg-slate-200 dark:bg-slate-700/40 border border-slate-300 dark:border-slate-600 border-dashed', 'title' => 'Belum dilaksanakan'];
                        }
                    }
                ?>
                    <div class="bg-white/60 dark:bg-slate-800/40 backdrop-blur-md border border-slate-200/50 dark:border-slate-700/50 rounded-2xl p-6 shadow-sm hover:shadow-md transition duration-300 hover:-translate-y-0.5 flex flex-col justify-between">
                        
                        <!-- Top details -->
                        <div>
                            <!-- Header: Category Icon + Title + Badges -->
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <div class="p-2.5 bg-slate-100 dark:bg-slate-800 rounded-xl">
                                        <?php echo getCategoryIcon($ek['kategori'] ?? '', $ek['nama']); ?>
                                    </div>
                                    <div>
                                        <h3 class="font-bold text-base text-slate-800 dark:text-slate-100 leading-tight"><?php echo htmlspecialchars($ek['nama']); ?></h3>
                                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5"><?php echo htmlspecialchars($ek['hari']); ?>, <?php echo htmlspecialchars($ek['jam']); ?></p>
                                    </div>
                                </div>
                                <div class="flex flex-col gap-1 items-end">
                                    <!-- Status badge (Aktif) -->
                                    <span class="inline-flex h-fit items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/20 dark:text-emerald-400 border border-emerald-200/30 dark:border-emerald-800/30">
                                        Aktif
                                    </span>
                                    <!-- Jenis badge (Wajib / Pilihan) -->
                                    <?php if ($ek['jenis'] === 'wajib'): ?>
                                        <span class="inline-flex h-fit items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-violet-50 text-violet-700 dark:bg-violet-950/20 dark:text-violet-400 border border-violet-200/30 dark:border-violet-800/30">
                                            Wajib
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex h-fit items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-50 text-blue-700 dark:bg-blue-950/20 dark:text-blue-400 border border-blue-200/30 dark:border-blue-800/30">
                                            Pilihan
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Details list -->
                            <div class="mt-4 space-y-2 text-xs text-slate-500 dark:text-slate-400 border-t border-slate-100 dark:border-slate-800 pt-3">
                                <div class="flex justify-between">
                                    <span>Pembina</span>
                                    <span class="font-semibold text-slate-700 dark:text-slate-350"><?php echo htmlspecialchars($ek['pembina']); ?></span>
                                </div>
                                <div class="flex justify-between">
                                    <span>Lokasi</span>
                                    <span class="font-semibold text-slate-700 dark:text-slate-350"><?php echo htmlspecialchars($ek['lokasi']); ?></span>
                                </div>
                            </div>

                            <!-- Grade -->
                            <div class="mt-4 flex items-center justify-between text-xs bg-slate-50 dark:bg-slate-900/50 p-2.5 rounded-xl border border-slate-100 dark:border-slate-800">
                                <span class="text-slate-500 dark:text-slate-400 font-medium">Nilai Berjalan</span>
                                <span class="font-bold text-slate-800 dark:text-slate-200">
                                    <?php echo $ek['nilai']; ?> (<?php echo getEkskulGradeLetter($ek['nilai']); ?>)
                                </span>
                            </div>

                            <!-- Attendance Progress Bar -->
                            <div class="mt-4 space-y-1.5">
                                <div class="flex items-center justify-between text-[11px]">
                                    <span class="text-slate-500 dark:text-slate-400">Kehadiran latihan</span>
                                    <span class="font-bold text-slate-700 dark:text-slate-300"><?php echo ($stats['hadir'] + $stats['izin']); ?> / <?php echo $stats['total_meetings']; ?> (<?php echo $stats['rate']; ?>%)</span>
                                </div>
                                <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-1.5 overflow-hidden">
                                    <div class="h-1.5 rounded-full transition-all duration-300" style="width: <?php echo $stats['rate']; ?>%; background-color: <?php echo $progressBarColor; ?>;"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Bottom: Dot Grid -->
                        <div class="mt-5 pt-4 border-t border-slate-100 dark:border-slate-800/80">
                            <span class="text-[9px] uppercase font-bold text-slate-400 dark:text-slate-500 tracking-wider block mb-2">Kehadiran (14 Latihan Terakhir)</span>
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <?php foreach ($dots as $dot): ?>
                                    <span class="w-3.5 h-3.5 rounded-full inline-block cursor-help transition-all duration-150 hover:scale-125 <?php echo $dot['color']; ?>" title="<?php echo htmlspecialchars($dot['title']); ?>"></span>
                                <?php endforeach; ?>
                            </div>
                        </div>

                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Bottom Panel: Schedules (Left) & Achievements (Right) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 pt-4">
        
        <!-- Schedule Panel -->
        <div class="bg-white/45 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/50 dark:border-slate-700/50 rounded-3xl p-6 shadow-sm flex flex-col justify-between">
            <div>
                <h3 class="text-lg font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2 border-b border-slate-150 dark:border-slate-850 pb-3">
                    <span>📅</span> Jadwal Latihan Minggu Ini
                </h3>

                <?php if (empty($schedules)): ?>
                    <div class="flex flex-col items-center justify-center p-8 text-center text-slate-500 dark:text-slate-455 space-y-2">
                        <svg class="w-12 h-12 opacity-25" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/></svg>
                        <p class="font-semibold text-sm">Tidak Ada Latihan Terjadwal</p>
                        <p class="text-xs">Kamu belum memiliki latihan ekstrakurikuler yang dijadwalkan.</p>
                    </div>
                <?php else: ?>
                    <div class="mt-4 space-y-3.5 max-h-[350px] overflow-y-auto pr-1">
                        <?php foreach ($schedules as $sched): 
                            $isToday = (strtolower($sched['hari']) === strtolower($todayDayName));
                        ?>
                            <div class="p-3.5 rounded-2xl border transition duration-150 relative <?php 
                                echo $isToday 
                                ? 'bg-blue-500/10 border-blue-500/30 dark:bg-blue-500/5 dark:border-blue-500/25 ring-2 ring-blue-500/20 shadow-sm' 
                                : 'bg-slate-50/50 dark:bg-slate-900/30 border-slate-200/50 dark:border-slate-800/40 hover:bg-slate-50 dark:hover:bg-slate-900/50'; 
                            ?>">
                                <?php if ($isToday): ?>
                                    <span class="absolute top-3.5 right-3.5 bg-blue-500 text-white text-[9px] uppercase font-extrabold tracking-wider px-2 py-0.5 rounded-full flex items-center gap-1">
                                        <span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span>
                                        Hari Ini
                                    </span>
                                <?php endif; ?>
                                
                                <div class="flex items-center gap-3">
                                    <div class="p-2 bg-white dark:bg-slate-800 rounded-lg shrink-0">
                                        <?php echo getCategoryIcon($sched['kategori'], $sched['nama']); ?>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-sm text-slate-800 dark:text-slate-200"><?php echo htmlspecialchars($sched['nama']); ?></h4>
                                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                            <strong><?php echo htmlspecialchars($sched['hari']); ?></strong>, pukul <?php echo htmlspecialchars($sched['jam']); ?>
                                        </p>
                                        <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-1 flex items-center gap-1">
                                            <span>📍</span> <?php echo htmlspecialchars($sched['lokasi']); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Achievements Panel -->
        <div class="bg-white/45 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/50 dark:border-slate-700/50 rounded-3xl p-6 shadow-sm flex flex-col justify-between">
            <div>
                <h3 class="text-lg font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2 border-b border-slate-150 dark:border-slate-850 pb-3">
                    <span>🏆</span> Prestasi & Penghargaan
                </h3>

                <?php if (empty($achievements)): ?>
                    <div class="flex flex-col items-center justify-center p-8 text-center text-slate-500 dark:text-slate-455 space-y-2">
                        <svg class="w-12 h-12 opacity-25" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 013 3h-15a3 3 0 013-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.875V10.5h1.5a.75.75 0 100-1.5h-1.5V7.875c0-.621-.503-1.125-1.125-1.125H11.25M10.5 3h3m-3 0a3 3 0 00-3 3v2.625M10.5 3v13.5m0-13.5a3 3 0 013 3v2.625m-3 9h3m-3 0a3 3 0 00-3-3v-2.625M9 7.875c0-.621-.503-1.125-1.125-1.125H7.125M6.375 7.875a3 3 0 003 3v1.875m0-4.875H8.25m1.5 0H9m-2.25 0h.008v.008H6.75V7.875zm0 2.625h.008v.008H6.75V10.5z"/></svg>
                        <p class="font-semibold text-sm">Belum Ada Prestasi</p>
                        <p class="text-xs">Tetap semangat berlatih untuk mencatatkan prestasi terbaikmu semester ini!</p>
                    </div>
                <?php else: ?>
                    <div class="mt-4 space-y-3.5 max-h-[350px] overflow-y-auto pr-1">
                        <?php foreach ($achievements as $ach): ?>
                            <div class="p-4 rounded-2xl bg-gradient-to-br from-amber-500/5 to-yellow-500/5 dark:from-amber-500/10 dark:to-yellow-500/5 border border-amber-500/20 dark:border-amber-500/10 flex items-start gap-3.5 hover:shadow-sm transition">
                                <span class="text-2xl mt-0.5 select-none">🏆</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-bold text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/20 px-2 py-0.5 rounded-lg border border-amber-200/30 dark:border-amber-800/20 shrink-0">
                                            <?php echo htmlspecialchars($ach['peringkat']); ?>
                                        </span>
                                        <span class="text-[10px] text-slate-400 dark:text-slate-500 font-medium">
                                            <?php echo indonesianDate($ach['tanggal']); ?>
                                        </span>
                                    </div>
                                    <h4 class="font-bold text-sm text-slate-800 dark:text-slate-200 mt-2 truncate">
                                        <?php echo htmlspecialchars($ach['nama_lomba']); ?>
                                    </h4>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 flex items-center gap-1.5 flex-wrap">
                                        <span>⚽ <?php echo htmlspecialchars($ach['nama_ekskul']); ?></span>
                                        <span class="text-slate-300 dark:text-slate-700 select-none">•</span>
                                        <span>🌍 <?php echo getTingkatLabel($ach['tingkat']); ?></span>
                                    </p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>

</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
