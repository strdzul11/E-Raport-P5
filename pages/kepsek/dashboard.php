<?php
require __DIR__ . '/../../config/config.php';
requireRole(['kepala_sekolah']);

$title = t('kepala_sekolah_dashboard');

$selectedGrade = $_GET['grade'] ?? '';
$gradeLike = in_array($selectedGrade, ['VII', 'VIII', 'IX'], true) ? ($selectedGrade . ' %') : null;

// 1. Basic Stats Counts
if ($gradeLike) {
    $totalStudents = (int) $pdo->query("SELECT COUNT(*) FROM siswa s JOIN kelas c ON c.id = s.class_id WHERE c.name LIKE '" . $selectedGrade . " %'")->fetchColumn();
    $totalTeachers = (int) $pdo->query("SELECT COUNT(DISTINCT teacher_id) FROM penugasan_guru ta JOIN kelas c ON c.id = ta.class_id WHERE c.name LIKE '" . $selectedGrade . " %'")->fetchColumn();
    $totalClasses = (int) $pdo->query("SELECT COUNT(*) FROM kelas WHERE name LIKE '" . $selectedGrade . " %'")->fetchColumn();
    $stats = [
        'total_students' => $totalStudents,
        'total_teachers' => $totalTeachers,
        'total_classes' => $totalClasses
    ];
} else {
    $stats = $pdo->query('
        SELECT 
          (SELECT COUNT(*) FROM siswa) AS total_students,
          (SELECT COUNT(*) FROM pengguna WHERE role = "guru") AS total_teachers,
          (SELECT COUNT(*) FROM kelas) AS total_classes
    ')->fetch();
}

// 2. Latest Attendance Rate & Breakdown
$latestDate = $pdo->query('SELECT MAX(date) FROM kehadiran')->fetchColumn();
$attendanceBreakdown = [
    'hadir' => 0,
    'izin' => 0,
    'sakit' => 0,
    'alfa' => 0,
    'total' => 0,
    'rate' => 0.0,
    'date' => $latestDate ?: date('Y-m-d')
];

if ($latestDate) {
    if ($gradeLike) {
        $attStats = $pdo->prepare('
            SELECT 
              SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) AS hadir,
              SUM(CASE WHEN a.status = "izin" THEN 1 ELSE 0 END) AS izin,
              SUM(CASE WHEN a.status = "sakit" THEN 1 ELSE 0 END) AS sakit,
              SUM(CASE WHEN a.status = "alfa" THEN 1 ELSE 0 END) AS alfa,
              COUNT(*) AS total
            FROM kehadiran a
            JOIN siswa s ON s.id = a.student_id
            JOIN kelas c ON c.id = s.class_id
            WHERE a.date = ? AND c.name LIKE ?
        ');
        $attStats->execute([$latestDate, $gradeLike]);
    } else {
        $attStats = $pdo->prepare('
            SELECT 
              SUM(CASE WHEN status = "hadir" THEN 1 ELSE 0 END) AS hadir,
              SUM(CASE WHEN status = "izin" THEN 1 ELSE 0 END) AS izin,
              SUM(CASE WHEN status = "sakit" THEN 1 ELSE 0 END) AS sakit,
              SUM(CASE WHEN status = "alfa" THEN 1 ELSE 0 END) AS alfa,
              COUNT(*) AS total
            FROM kehadiran
            WHERE date = ?
        ');
        $attStats->execute([$latestDate]);
    }
    $row = $attStats->fetch();
    if ($row && $row['total'] > 0) {
        $attendanceBreakdown['hadir'] = (int)$row['hadir'];
        $attendanceBreakdown['izin'] = (int)$row['izin'];
        $attendanceBreakdown['sakit'] = (int)$row['sakit'];
        $attendanceBreakdown['alfa'] = (int)$row['alfa'];
        $attendanceBreakdown['total'] = (int)$row['total'];
        $attendanceBreakdown['rate'] = round(($row['hadir'] / $row['total']) * 100, 1);
    }
}

// 3. Active Academic Period Info
$academicPeriod = $pdo->query('
    SELECT ay.name AS year_name, sem.name AS sem_name
    FROM tahun_akademik ay
    JOIN semester sem ON sem.academic_year_id = ay.id
    WHERE ay.is_active = 1 AND sem.is_active = 1
    LIMIT 1
')->fetch();

// 4. Top 5 Students
if ($gradeLike) {
    $topStudentsStmt = $pdo->prepare('
        SELECT s.id, s.name AS student_name, c.name AS class_name, AVG(g.final_score) AS avg_score
        FROM nilai g
        JOIN siswa s ON s.id = g.student_id
        LEFT JOIN kelas c ON c.id = s.class_id
        WHERE c.name LIKE ?
        GROUP BY s.id, s.name, c.name
        ORDER BY avg_score DESC
        LIMIT 5
    ');
    $topStudentsStmt->execute([$gradeLike]);
    $topStudents = $topStudentsStmt->fetchAll();
} else {
    $topStudents = $pdo->query('
        SELECT s.id, s.name AS student_name, c.name AS class_name, AVG(g.final_score) AS avg_score
        FROM nilai g
        JOIN siswa s ON s.id = g.student_id
        LEFT JOIN kelas c ON c.id = s.class_id
        GROUP BY s.id, s.name, c.name
        ORDER BY avg_score DESC
        LIMIT 5
    ')->fetchAll();
}

// 5. Class Performance Average
if ($gradeLike) {
    $classPerformanceStmt = $pdo->prepare('
        SELECT c.name AS class_name, AVG(g.final_score) AS avg_score
        FROM nilai g
        JOIN siswa s ON s.id = g.student_id
        JOIN kelas c ON c.id = s.class_id
        WHERE c.name LIKE ?
        GROUP BY c.id, c.name
        ORDER BY avg_score DESC
        LIMIT 5
    ');
    $classPerformanceStmt->execute([$gradeLike]);
    $classPerformance = $classPerformanceStmt->fetchAll();
} else {
    $classPerformance = $pdo->query('
        SELECT c.name AS class_name, AVG(g.final_score) AS avg_score
        FROM nilai g
        JOIN siswa s ON s.id = g.student_id
        JOIN kelas c ON c.id = s.class_id
        GROUP BY c.id, c.name
        ORDER BY avg_score DESC
        LIMIT 5
    ')->fetchAll();
}

// 6. Subject Performance Average
if ($gradeLike) {
    $subjectPerformanceStmt = $pdo->prepare('
        SELECT sub.name AS subject_name, sub.kkm, AVG(g.final_score) AS avg_score
        FROM nilai g
        JOIN mata_pelajaran sub ON sub.id = g.subject_id
        WHERE g.student_id IN (
            SELECT s2.id 
            FROM siswa s2 
            JOIN kelas c2 ON c2.id = s2.class_id 
            WHERE c2.name LIKE ?
        )
        GROUP BY sub.id, sub.name, sub.kkm
        ORDER BY avg_score DESC
    ');
    $subjectPerformanceStmt->execute([$gradeLike]);
    $subjectPerformance = $subjectPerformanceStmt->fetchAll();
} else {
    $subjectPerformance = $pdo->query('
        SELECT sub.name AS subject_name, sub.kkm, AVG(g.final_score) AS avg_score
        FROM nilai g
        JOIN mata_pelajaran sub ON sub.id = g.subject_id
        GROUP BY sub.id, sub.name, sub.kkm
        ORDER BY avg_score DESC
    ')->fetchAll();
}

// 7. Top 5 Extracurriculars
if ($gradeLike) {
    $topEkskulStmt = $pdo->prepare('
        SELECT e.nama AS ekskul_name, e.jenis, COUNT(se.id_siswa) AS student_count
        FROM ekskul e
        LEFT JOIN siswa_ekskul se ON se.id_ekskul = e.id
        LEFT JOIN siswa s ON s.id = se.id_siswa
        LEFT JOIN kelas c ON c.id = s.class_id
        WHERE c.name LIKE ?
        GROUP BY e.id, e.nama, e.jenis
        ORDER BY student_count DESC
        LIMIT 5
    ');
    $topEkskulStmt->execute([$gradeLike]);
    $topEkskul = $topEkskulStmt->fetchAll();
} else {
    $topEkskul = $pdo->query('
        SELECT e.nama AS ekskul_name, e.jenis, COUNT(se.id_siswa) AS student_count
        FROM ekskul e
        LEFT JOIN siswa_ekskul se ON se.id_ekskul = e.id
        GROUP BY e.id, e.nama, e.jenis
        ORDER BY student_count DESC
        LIMIT 5
    ')->fetchAll();
}

ob_start();
?>

<!-- Filter Bar -->
<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <h2 class="text-slate-800 dark:text-slate-100 font-bold text-lg">Ringkasan Portal</h2>
    <form method="get" class="flex items-center gap-2">
        <label class="text-sm text-slate-600 dark:text-slate-400 font-medium">Filter Tingkat:</label>
        <select name="grade" onchange="this.form.submit()" class="border border-slate-300 dark:border-slate-600 rounded-md px-2.5 py-1.5 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-sm focus:ring-1 focus:ring-blue-500 outline-none">
            <option value="">Semua Tingkat</option>
            <option value="VII" <?php echo ($selectedGrade === 'VII') ? 'selected' : ''; ?>>Kelas VII</option>
            <option value="VIII" <?php echo ($selectedGrade === 'VIII') ? 'selected' : ''; ?>>Kelas VIII</option>
            <option value="IX" <?php echo ($selectedGrade === 'IX') ? 'selected' : ''; ?>>Kelas IX</option>
        </select>
    </form>
</div>


<!-- Welcome Greeting -->
<div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-blue-600 to-indigo-600 p-6 sm:p-8 text-white shadow-lg mb-8">
    <div class="absolute right-0 top-0 translate-x-1/4 -translate-y-1/4 w-80 h-80 rounded-full bg-white/10 blur-3xl pointer-events-none"></div>
    <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-bold font-display"><?php echo t('kepala_sekolah_dashboard'); ?></h1>
            <p class="text-blue-100 mt-2 text-sm max-w-xl leading-relaxed">
                Selamat Datang di Portal Monitoring Akademik. Di sini Anda dapat memantau indikator kehadiran siswa, kinerja rata-rata nilai mata pelajaran, kelas, serta prestasi siswa secara keseluruhan.
            </p>
        </div>
        <div class="shrink-0 flex flex-col items-start md:items-end gap-1.5 p-3.5 bg-white/10 rounded-xl backdrop-blur-md border border-white/20">
            <div class="text-xs text-blue-200 font-medium uppercase tracking-wider">Tahun Pelajaran</div>
            <div class="text-sm font-semibold"><?php echo htmlspecialchars(($academicPeriod['year_name'] ?? '-') . ' (' . ($academicPeriod['sem_name'] ?? '-') . ')'); ?></div>
            <div class="text-[11px] text-blue-300 mt-1">Hari ini: <?php echo date('d M Y'); ?></div>
        </div>
    </div>
</div>

<!-- Stat Cards Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
    <!-- Total Students Card -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm hover:shadow-md hover:scale-[1.02] active:scale-100 transition-all duration-200 flex items-center justify-between group">
        <div>
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1"><?php echo t('students'); ?></div>
            <div class="text-3xl font-extrabold text-slate-800 dark:text-slate-100"><?php echo number_format((int)($stats['total_students'] ?? 0)); ?></div>
            <div class="text-[11px] text-slate-400 mt-1">Siswa terdaftar aktif</div>
        </div>
        <div class="h-12 w-12 rounded-xl bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 flex items-center justify-center text-2xl group-hover:bg-blue-600 group-hover:text-white transition-all duration-200 select-none">
            👥
        </div>
    </div>

    <!-- Total Teachers Card -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm hover:shadow-md hover:scale-[1.02] active:scale-100 transition-all duration-200 flex items-center justify-between group">
        <div>
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1"><?php echo t('teachers'); ?></div>
            <div class="text-3xl font-extrabold text-slate-800 dark:text-slate-100"><?php echo number_format((int)($stats['total_teachers'] ?? 0)); ?></div>
            <div class="text-[11px] text-slate-400 mt-1">Tenaga pengajar/guru</div>
        </div>
        <div class="h-12 w-12 rounded-xl bg-violet-50 dark:bg-violet-900/30 text-violet-600 dark:text-violet-400 flex items-center justify-center text-2xl group-hover:bg-violet-600 group-hover:text-white transition-all duration-200 select-none">
            👨‍🏫
        </div>
    </div>

    <!-- Total Classes Card -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm hover:shadow-md hover:scale-[1.02] active:scale-100 transition-all duration-200 flex items-center justify-between group">
        <div>
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1"><?php echo t('classes'); ?></div>
            <div class="text-3xl font-extrabold text-slate-800 dark:text-slate-100"><?php echo number_format((int)($stats['total_classes'] ?? 0)); ?></div>
            <div class="text-[11px] text-slate-400 mt-1">Rombongan belajar</div>
        </div>
        <div class="h-12 w-12 rounded-xl bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-2xl group-hover:bg-emerald-600 group-hover:text-white transition-all duration-200 select-none">
            🏫
        </div>
    </div>

    <!-- Attendance Rate Card -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm hover:shadow-md hover:scale-[1.02] active:scale-100 transition-all duration-200 flex items-center justify-between group">
        <div>
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Tingkat Kehadiran</div>
            <div class="text-3xl font-extrabold text-slate-800 dark:text-slate-100"><?php echo $attendanceBreakdown['total'] > 0 ? $attendanceBreakdown['rate'] . '%' : '-'; ?></div>
            <div class="text-[11px] text-slate-400 mt-1">Hadir pada <?php echo date('d M', strtotime($attendanceBreakdown['date'])); ?></div>
        </div>
        <div class="h-12 w-12 rounded-xl bg-cyan-50 dark:bg-cyan-900/30 text-cyan-600 dark:text-cyan-400 flex items-center justify-center text-2xl group-hover:bg-cyan-600 group-hover:text-white transition-all duration-200 select-none">
            📈
        </div>
    </div>
</div>

<!-- Main Insights Grid -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
    
    <!-- LEFT PANEL (1 Column) -->
    <div class="space-y-8 lg:col-span-1">
        <!-- Attendance breakdown card -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/20 flex items-center justify-between">
                <h3 class="font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                    <span>📊</span> Rincian Kehadiran
                </h3>
                <span class="text-xs font-semibold text-slate-500 bg-slate-100 dark:bg-slate-700 px-2.5 py-0.5 rounded-full"><?php echo htmlspecialchars($attendanceBreakdown['date']); ?></span>
            </div>
            <div class="p-5 space-y-4">
                <?php if ($attendanceBreakdown['total'] > 0): ?>
                    <?php
                        $p_hadir = round(($attendanceBreakdown['hadir'] / $attendanceBreakdown['total']) * 100, 1);
                        $p_izin = round(($attendanceBreakdown['izin'] / $attendanceBreakdown['total']) * 100, 1);
                        $p_sakit = round(($attendanceBreakdown['sakit'] / $attendanceBreakdown['total']) * 100, 1);
                        $p_alfa = round(($attendanceBreakdown['alfa'] / $attendanceBreakdown['total']) * 100, 1);
                    ?>
                    <!-- Hadir progress -->
                    <div>
                        <div class="flex justify-between text-xs font-semibold mb-1">
                            <span class="text-emerald-600 dark:text-emerald-400">Hadir (<?php echo $attendanceBreakdown['hadir']; ?>)</span>
                            <span class="text-slate-600 dark:text-slate-300"><?php echo $p_hadir; ?>%</span>
                        </div>
                        <div class="w-full bg-slate-100 dark:bg-slate-700 h-2 rounded-full overflow-hidden">
                            <div class="bg-emerald-500 h-full rounded-full" style="width: <?php echo $p_hadir; ?>%"></div>
                        </div>
                    </div>
                    <!-- Izin progress -->
                    <div>
                        <div class="flex justify-between text-xs font-semibold mb-1">
                            <span class="text-blue-600 dark:text-blue-400">Izin (<?php echo $attendanceBreakdown['izin']; ?>)</span>
                            <span class="text-slate-600 dark:text-slate-300"><?php echo $p_izin; ?>%</span>
                        </div>
                        <div class="w-full bg-slate-100 dark:bg-slate-700 h-2 rounded-full overflow-hidden">
                            <div class="bg-blue-500 h-full rounded-full" style="width: <?php echo $p_izin; ?>%"></div>
                        </div>
                    </div>
                    <!-- Sakit progress -->
                    <div>
                        <div class="flex justify-between text-xs font-semibold mb-1">
                            <span class="text-amber-600 dark:text-amber-400">Sakit (<?php echo $attendanceBreakdown['sakit']; ?>)</span>
                            <span class="text-slate-600 dark:text-slate-300"><?php echo $p_sakit; ?>%</span>
                        </div>
                        <div class="w-full bg-slate-100 dark:bg-slate-700 h-2 rounded-full overflow-hidden">
                            <div class="bg-amber-500 h-full rounded-full" style="width: <?php echo $p_sakit; ?>%"></div>
                        </div>
                    </div>
                    <!-- Alfa progress -->
                    <div>
                        <div class="flex justify-between text-xs font-semibold mb-1">
                            <span class="text-red-600 dark:text-red-400">Alfa (<?php echo $attendanceBreakdown['alfa']; ?>)</span>
                            <span class="text-slate-600 dark:text-slate-300"><?php echo $p_alfa; ?>%</span>
                        </div>
                        <div class="w-full bg-slate-100 dark:bg-slate-700 h-2 rounded-full overflow-hidden">
                            <div class="bg-red-500 h-full rounded-full" style="width: <?php echo $p_alfa; ?>%"></div>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="text-sm text-slate-500 dark:text-slate-400 text-center py-6">Tidak ada data kehadiran.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Class performance card -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/20">
                <h3 class="font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                    <span>🏆</span> Nilai Rata-rata Kelas Terbaik
                </h3>
            </div>
            <div class="p-5 space-y-4">
                <?php if (!empty($classPerformance)): ?>
                    <?php foreach ($classPerformance as $i => $row): ?>
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold <?php echo $i === 0 ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200' : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300'; ?>">
                                    <?php echo $i + 1; ?>
                                </span>
                                <span class="font-semibold text-sm text-slate-800 dark:text-slate-200"><?php echo htmlspecialchars($row['class_name']); ?></span>
                            </div>
                            <span class="text-sm font-extrabold text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-900/30 px-2.5 py-0.5 rounded-full"><?php echo number_format((float)$row['avg_score'], 1); ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-sm text-slate-500 dark:text-slate-400 text-center py-6">Belum ada data nilai.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Extracurricular participation card -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/20">
                <h3 class="font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                    <span>⚽</span> Partisipasi Ekstrakurikuler Terpopuler
                </h3>
            </div>
            <div class="p-5 space-y-4">
                <?php if (!empty($topEkskul)): ?>
                    <?php foreach ($topEkskul as $i => $row): ?>
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold <?php echo $i === 0 ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200' : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300'; ?>">
                                    <?php echo $i + 1; ?>
                                </span>
                                <span class="font-semibold text-sm text-slate-800 dark:text-slate-200"><?php echo htmlspecialchars($row['ekskul_name']); ?></span>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold <?php echo $row['jenis'] === 'wajib' ? 'bg-rose-500/10 text-rose-500 border border-rose-500/20 dark:border-rose-500/10' : 'bg-blue-500/10 text-blue-500 border border-blue-500/20 dark:border-blue-500/10'; ?>">
                                    <?php echo ucfirst(htmlspecialchars($row['jenis'])); ?>
                                </span>
                            </div>
                            <span class="text-xs font-extrabold text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-900/30 px-2.5 py-0.5 rounded-full"><?php echo number_format((int)$row['student_count']); ?> <span class="text-[10px] font-normal text-slate-500 dark:text-slate-400 font-sans">siswa</span></span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-sm text-slate-500 dark:text-slate-400 text-center py-6">Belum ada data partisipasi.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- RIGHT PANEL (2 Columns) -->
    <div class="space-y-8 lg:col-span-2">
        <!-- Top students card -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/20">
                <h3 class="font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                    <span>👑</span> 5 Siswa dengan Rata-rata Terbaik
                </h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-900/40 text-slate-500 dark:text-slate-400 text-left">
                        <tr>
                            <th class="px-5 py-3 font-semibold w-16 text-center">Rank</th>
                            <th class="px-5 py-3 font-semibold"><?php echo t('student'); ?></th>
                            <th class="px-5 py-3 font-semibold">Kelas</th>
                            <th class="px-5 py-3 font-semibold text-right">Rata-rata</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        <?php if (empty($topStudents)): ?>
                        <tr>
                            <td colspan="4" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400"><?php echo t('no_data'); ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php foreach ($topStudents as $i => $row): ?>
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-700/30 transition-colors">
                            <td class="px-5 py-3 text-center">
                                <span class="inline-flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold <?php echo $i === 0 ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200' : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300'; ?>">
                                    <?php echo $i + 1; ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 font-semibold text-slate-800 dark:text-slate-200"><?php echo htmlspecialchars($row['student_name']); ?></td>
                            <td class="px-5 py-3 text-slate-600 dark:text-slate-400">
                                <span class="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-700 text-xs font-medium"><?php echo htmlspecialchars($row['class_name'] ?? '-'); ?></span>
                            </td>
                            <td class="px-5 py-3 text-right">
                                <span class="text-sm font-extrabold text-indigo-600 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-900/30 px-2.5 py-0.5 rounded-full"><?php echo number_format((float)$row['avg_score'], 2); ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Subject averages & KKM -->
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/20">
                <h3 class="font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                    <span>📖</span> Rata-rata Nilai per Mata Pelajaran & KKM
                </h3>
            </div>
            <div class="p-5 space-y-4">
                <?php if (!empty($subjectPerformance)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <?php foreach ($subjectPerformance as $row): 
                            $kkm = (int)$row['kkm'];
                            $avg = (float)$row['avg_score'];
                            $passed = $avg >= $kkm;
                        ?>
                            <div class="flex items-center justify-between p-3.5 rounded-xl border border-slate-100 dark:border-slate-700/60 bg-slate-50/20 dark:bg-slate-900/10 hover:border-slate-200 dark:hover:border-slate-600 transition-all duration-200">
                                <div class="space-y-1">
                                    <h4 class="font-bold text-sm text-slate-800 dark:text-slate-250"><?php echo htmlspecialchars($row['subject_name']); ?></h4>
                                    <div class="text-[10px] text-slate-400 uppercase tracking-wider font-semibold">KKM Target: <span class="text-slate-600 dark:text-slate-300 font-bold"><?php echo $kkm; ?></span></div>
                                </div>
                                <div class="flex items-center gap-3">
                                    <div class="text-right">
                                        <div class="text-base font-black <?php echo $passed ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'; ?>">
                                            <?php echo number_format($avg, 2); ?>
                                        </div>
                                        <span class="text-[9px] font-medium <?php echo $passed ? 'text-emerald-500' : 'text-rose-500'; ?>"><?php echo $passed ? 'Lolos KKM' : 'Di bawah KKM'; ?></span>
                                    </div>
                                    <span class="flex h-8 w-8 items-center justify-center rounded-full text-xs font-extrabold <?php echo $passed ? 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/30 dark:text-emerald-400' : 'bg-rose-50 text-rose-600 dark:bg-rose-950/30 dark:text-rose-400'; ?>">
                                        <?php echo $passed ? '✓' : '⚠️'; ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-sm text-slate-500 dark:text-slate-400 text-center py-6">Belum ada data nilai mata pelajaran.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';

