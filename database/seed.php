<?php
/**
 * Seeder dummy data lengkap untuk E-Raport SMP.
 *
 * Idempotent — aman dijalankan berulang (INSERT IGNORE / ON DUPLICATE KEY UPDATE).
 *
 * Usage (CLI):
 *   php database/seed.php
 *
 * Usage (browser, dev only):
 *   http://localhost/E-raport/database/seed.php
 */

declare(strict_types=1);

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
}

require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/raport_merdeka.php';

$defaultPassword = 'password123';

$subjects = [
    ['Matematika', 70],
    ['Bahasa Indonesia', 70],
    ['Bahasa Inggris', 70],
    ['IPA', 70],
    ['IPS', 70],
    ['PPKn', 70],
    ['Seni Budaya', 70],
    ['PJOK', 70],
    ['Prakarya', 70],
    ['Informatika', 70],
];

$classes = [
    'VII A', 'VII B', 'VII C', 'VII D', 'VII E', 'VII F', 'VII G',
    'VIII A', 'VIII B', 'VIII C', 'VIII D', 'VIII E', 'VIII F', 'VIII G',
    'IX A', 'IX B', 'IX C', 'IX D', 'IX E', 'IX F', 'IX G',
];

$teachers = [
    ['Bu Siti Nurhaliza', 'siti.nurhaliza@sekolah.test', 'Matematika'],
    ['Pak Ahmad Wijaya', 'ahmad.wijaya@sekolah.test', 'Bahasa Indonesia'],
    ['Bu Rina Melati', 'rina.melati@sekolah.test', 'Bahasa Inggris'],
    ['Pak Hendra Pratama', 'hendra.pratama@sekolah.test', 'IPA'],
    ['Bu Dewi Lestari', 'dewi.lestari@sekolah.test', 'IPS'],
    ['Pak Budi Santoso', 'budi.santoso@sekolah.test', 'PJOK'],
    ['Bu Kartika Indah', 'kartika.indah@sekolah.test', 'PPKn'],
    ['Pak Joko Widodo', 'joko.widodo@sekolah.test', 'Seni Budaya'],
    ['Bu Ani Rahayu', 'ani.rahayu@sekolah.test', 'Informatika'],
    ['Pak Rudi Hartono', 'rudi.hartono@sekolah.test', 'Prakarya'],
];

$studentsByClass = [];

$firstNames = ['Ahmad', 'Siti', 'Rizky', 'Dewi', 'Budi', 'Andi', 'Maya', 'Fajar', 'Lina', 'Hendra', 'Putri', 'Rafi', 'Nadia', 'Dimas', 'Eka', 'Gilang', 'Intan', 'Kevin', 'Laras', 'Muhammad', 'Nabila', 'Omar', 'Pratiwi', 'Qori', 'Raka', 'Salsa', 'Taufik', 'Ulya', 'Vina', 'Wahyu', 'Xena', 'Yoga', 'Zaki', 'Farhan', 'Rian', 'Dinda', 'Aulia', 'Amir', 'Tari', 'Joko'];
$lastNames = ['Fauzi', 'Aminah', 'Pratama', 'Kartika', 'Hartono', 'Saputra', 'Sari', 'Nugroho', 'Wulandari', 'Gunawan', 'Anggraini', 'Akbar', 'Rahma', 'Putri', 'Ramadhan', 'Permata', 'Aditya', 'Ayu', 'Iqbal', 'Syifa', 'Hakim', 'Sandria', 'Mahendra', 'Bilqis', 'Hidayat', 'Maharani', 'Oktaviani', 'Setiawan', 'Zulkarnain', 'Lestari', 'Wijaya', 'Sihombing', 'Pane', 'Siregar', 'Lubis', 'Nasution', 'Ginting', 'Sembiring', 'Tarigan', 'Harahap'];

foreach ($classes as $className) {
    $classClean = strtolower(str_replace(' ', '', $className));
    $studentsByClass[$className] = [];
    $usedEmails = [];
    
    for ($i = 1; $i <= 25; $i++) {
        $fnIdx = (crc32($className . $i) % count($firstNames));
        $lnIdx = (crc32($className . $i . 'last') % count($lastNames));
        $name = $firstNames[$fnIdx] . ' ' . $lastNames[$lnIdx];
        $email = strtolower(str_replace(' ', '.', $name)) . '.' . $classClean . '@sekolah.test';
        
        $counter = 1;
        while (in_array($email, $usedEmails, true)) {
            $email = strtolower(str_replace(' ', '.', $name)) . $counter . '.' . $classClean . '@sekolah.test';
            $counter++;
        }
        
        $usedEmails[] = $email;
        $studentsByClass[$className][] = [$name, $email];
    }
}

/** @var array<string, int> */
$subjectIds = [];
/** @var array<string, int> */
$classIds = [];
/** @var array<string, int> */
$teacherIds = [];

$stats = [
    'subjects' => 0,
    'classes' => 0,
    'teachers' => 0,
    'students' => 0,
    'homeroom' => 0,
    'assignments' => 0,
    'enrollments' => 0,
    'grade_components' => 0,
    'grades' => 0,
    'attendance' => 0,
    'raport_summaries' => 0,
    'achievements' => 0,
    'extracurriculars' => 0,
    'settings' => 0,
];

function out(string $msg): void
{
    echo $msg . PHP_EOL;
}

function ensureUser(PDO $pdo, string $name, string $email, string $role, string $password): int
{
    $stmt = $pdo->prepare('SELECT id FROM pengguna WHERE email = ?');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    if ($row) {
        $pdo->prepare('UPDATE pengguna SET name = ?, role = ? WHERE id = ?')->execute([$name, $role, (int) $row['id']]);
        return (int) $row['id'];
    }

    $stmt = $pdo->prepare('INSERT INTO pengguna (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
    $stmt->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT), $role]);

    return (int) $pdo->lastInsertId();
}

function ensureSubject(PDO $pdo, string $name, int $kkm): int
{
    $stmt = $pdo->prepare('SELECT id FROM mata_pelajaran WHERE name = ?');
    $stmt->execute([$name]);
    $row = $stmt->fetch();
    if ($row) {
        return (int) $row['id'];
    }

    $stmt = $pdo->prepare('INSERT INTO mata_pelajaran (name, kkm) VALUES (?, ?)');
    $stmt->execute([$name, $kkm]);

    return (int) $pdo->lastInsertId();
}

function ensureClass(PDO $pdo, string $name): int
{
    $stmt = $pdo->prepare('SELECT id FROM kelas WHERE name = ?');
    $stmt->execute([$name]);
    $row = $stmt->fetch();
    if ($row) {
        return (int) $row['id'];
    }

    $stmt = $pdo->prepare('INSERT INTO kelas (name) VALUES (?)');
    $stmt->execute([$name]);

    return (int) $pdo->lastInsertId();
}

function ensureStudent(PDO $pdo, string $name, string $email, int $classId, string $password): int
{
    $stmt = $pdo->prepare('SELECT s.id FROM siswa s JOIN pengguna u ON u.id = s.user_id WHERE u.email = ?');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    if ($row) {
        $studentId = (int) $row['id'];
        $pdo->prepare('UPDATE siswa SET name = ?, class_id = ? WHERE id = ?')->execute([$name, $classId, $studentId]);
        return $studentId;
    }

    $userId = ensureUser($pdo, $name, $email, 'siswa', $password);
    $stmt = $pdo->prepare('INSERT INTO siswa (user_id, name, class_id) VALUES (?, ?, ?)');
    $stmt->execute([$userId, $name, $classId]);

    return (int) $pdo->lastInsertId();
}

function ensureAcademicYears(PDO $pdo): array
{
    $years = [
        ['2024/2025', 0],
        ['2025/2026', 1],
    ];

    $yearIds = [];
    foreach ($years as [$name, $active]) {
        $stmt = $pdo->prepare('SELECT id FROM tahun_akademik WHERE name = ?');
        $stmt->execute([$name]);
        $row = $stmt->fetch();
        if ($row) {
            $yearIds[$name] = (int) $row['id'];
        } else {
            $stmt = $pdo->prepare('INSERT INTO tahun_akademik (name, is_active) VALUES (?, ?)');
            $stmt->execute([$name, $active]);
            $yearIds[$name] = (int) $pdo->lastInsertId();
        }
    }

    $pdo->exec('UPDATE tahun_akademik SET is_active = 0');
    $pdo->prepare('UPDATE tahun_akademik SET is_active = 1 WHERE name = ?')->execute(['2025/2026']);

    $activeYearId = $yearIds['2025/2026'];
    $prevYearId = $yearIds['2024/2025'];

    $semIds = [];
    foreach ([$prevYearId => '2024/2025', $activeYearId => '2025/2026'] as $yearId => $label) {
        foreach (['Ganjil', 'Genap'] as $semName) {
            $stmt = $pdo->prepare('SELECT id FROM semester WHERE academic_year_id = ? AND name = ?');
            $stmt->execute([$yearId, $semName]);
            $row = $stmt->fetch();
            if ($row) {
                $semIds[$label][$semName] = (int) $row['id'];
            } else {
                $stmt = $pdo->prepare('INSERT INTO semester (academic_year_id, name, is_active) VALUES (?, ?, 0)');
                $stmt->execute([$yearId, $semName]);
                $semIds[$label][$semName] = (int) $pdo->lastInsertId();
            }
        }
    }

    $pdo->exec('UPDATE semester SET is_active = 0');
    $stmt = $pdo->prepare('UPDATE semester SET is_active = 1 WHERE id = ?');
    $stmt->execute([$semIds['2025/2026']['Ganjil']]);

    return [
        'year_id' => $activeYearId,
        'semester_id' => $semIds['2025/2026']['Ganjil'],
        'prev_year_id' => $prevYearId,
        'prev_semester_id' => $semIds['2024/2025']['Genap'],
    ];
}

function ensureAppSettings(PDO $pdo): int
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS pengaturan_aplikasi (
            setting_key VARCHAR(100) PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");

    $settings = [
        'school_name' => 'SMP Negeri 1 Contoh',
        'school_address' => 'Jl. Pendidikan No. 1, Kelurahan Harapan',
        'school_city' => 'Kota Contoh',
        'school_npsn' => '20301234',
        'default_password' => 'password123',
        'school_principal_title' => 'Kepala Sekolah',
    ];

    $count = 0;
    $stmt = $pdo->prepare('INSERT INTO pengaturan_aplikasi (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    foreach ($settings as $key => $value) {
        $stmt->execute([$key, $value]);
        $count += $stmt->rowCount() > 0 ? 1 : 0;
    }

    return $count;
}

function demoScore(int $studentId, int $subjectId, int $component): int
{
    $base = (($studentId * 17 + $subjectId * 13 + $component * 7) % 36) + 60;
    return min(98, max(55, $base));
}

function calcFinal(int $uh, int $pts, int $pas, int $wUh = 30, int $wPts = 30, int $wPas = 40): int
{
    $sum = max(1, $wUh + $wPts + $wPas);
    return (int) round(($uh * $wUh + $pts * $wPts + $pas * $wPas) / $sum);
}

function seedGrades(PDO $pdo, int $yearId, int $semId, array &$stats): void
{
    $rows = $pdo->query('
        SELECT s.id AS student_id, ta.subject_id, ta.teacher_id
        FROM siswa s
        INNER JOIN penugasan_guru ta ON ta.class_id = s.class_id
        WHERE s.class_id IS NOT NULL
    ')->fetchAll();

    $compStmt = $pdo->prepare('
        INSERT INTO komponen_nilai (student_id, subject_id, academic_year_id, semester_id, uh, pts, pas)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE uh = VALUES(uh), pts = VALUES(pts), pas = VALUES(pas)
    ');
    $gradeStmt = $pdo->prepare('
        INSERT INTO nilai (student_id, subject_id, academic_year_id, semester_id, final_score, teacher_id)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE final_score = VALUES(final_score), teacher_id = VALUES(teacher_id)
    ');
    $weightStmt = $pdo->prepare('SELECT weight_uh, weight_pts, weight_pas FROM mata_pelajaran WHERE id = ?');

    foreach ($rows as $row) {
        $studentId = (int) $row['student_id'];
        $subjectId = (int) $row['subject_id'];
        $teacherId = (int) $row['teacher_id'];

        $uh = demoScore($studentId, $subjectId, 1);
        $pts = demoScore($studentId, $subjectId, 2);
        $pas = demoScore($studentId, $subjectId, 3);

        $weightStmt->execute([$subjectId]);
        $w = $weightStmt->fetch() ?: ['weight_uh' => 30, 'weight_pts' => 30, 'weight_pas' => 40];
        $final = calcFinal($uh, $pts, $pas, (int) $w['weight_uh'], (int) $w['weight_pts'], (int) $w['weight_pas']);

        $compStmt->execute([$studentId, $subjectId, $yearId, $semId, $uh, $pts, $pas]);
        $stats['grade_components'] += $compStmt->rowCount() > 0 ? 1 : 0;

        $gradeStmt->execute([$studentId, $subjectId, $yearId, $semId, $final, $teacherId]);
        $stats['grades'] += $gradeStmt->rowCount() > 0 ? 1 : 0;
    }
}

function seedAttendance(PDO $pdo, int $yearId, int $semId, array &$stats): void
{
    $students = $pdo->query('
        SELECT s.id, s.class_id, c.homeroom_teacher_id
        FROM siswa s
        LEFT JOIN kelas c ON c.id = s.class_id
        WHERE s.class_id IS NOT NULL
    ')->fetchAll();

    $fallbackTeacher = (int) $pdo->query("SELECT id FROM pengguna WHERE role = 'guru' ORDER BY id LIMIT 1")->fetchColumn();

    $attStmt = $pdo->prepare('
        INSERT INTO kehadiran (student_id, class_id, date, status, teacher_id, academic_year_id, semester_id)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE status = VALUES(status), teacher_id = VALUES(teacher_id)
    ');

    $statusPool = ['hadir', 'hadir', 'hadir', 'hadir', 'hadir', 'izin', 'sakit', 'alfa'];
    $days = 0;
    $date = new DateTime('today');

    while ($days < 30) {
        $date->modify('-1 day');
        $dow = (int) $date->format('N');
        if ($dow >= 6) {
            continue;
        }
        $dateStr = $date->format('Y-m-d');
        $days++;

        foreach ($students as $student) {
            $teacherId = (int) ($student['homeroom_teacher_id'] ?: $fallbackTeacher);
            if (!$teacherId) {
                continue;
            }
            $idx = ((int) $student['id'] + $days) % count($statusPool);
            $status = $statusPool[$idx];

            $attStmt->execute([
                (int) $student['id'],
                (int) $student['class_id'],
                $dateStr,
                $status,
                $teacherId,
                $yearId,
                $semId,
            ]);
            $stats['attendance'] += $attStmt->rowCount() > 0 ? 1 : 0;
        }
    }
}

function seedStudentProfiles(PDO $pdo): int
{
    $students = $pdo->query('SELECT id, name, class_id FROM siswa ORDER BY id')->fetchAll();
    $count = 0;

    // Update siswa
    $stmt = $pdo->prepare('
        UPDATE siswa SET
            nis = ?, nisn = ?, gender = ?, birth_place = ?, birth_date = ?,
            religion = ?, address = ?, parent_name = ?, phone = ?, status = ?, previous_school = ?
        WHERE id = ?
    ');

    // Insert orang tua
    $ortuStmt = $pdo->prepare('
        INSERT INTO orang_tua (
            student_id, father_name, father_job, father_phone,
            mother_name, mother_job, mother_phone,
            guardian_name, guardian_job, guardian_phone, guardian_relation
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            father_name = VALUES(father_name), father_job = VALUES(father_job), father_phone = VALUES(father_phone),
            mother_name = VALUES(mother_name), mother_job = VALUES(mother_job), mother_phone = VALUES(mother_phone),
            guardian_name = VALUES(guardian_name), guardian_job = VALUES(guardian_job), guardian_phone = VALUES(guardian_phone),
            guardian_relation = VALUES(guardian_relation)
    ');

    // Insert riwayat kelas
    $riwayatStmt = $pdo->prepare('
        INSERT INTO riwayat_kelas (
            student_id, class_name, academic_year, homeroom_teacher, average_score, previous_school
        ) VALUES (?, ?, ?, ?, ?, ?)
    ');

    // Clear riwayat_kelas for re-seeding safety
    $pdo->exec('DELETE FROM riwayat_kelas');

    foreach ($students as $i => $student) {
        $id = (int) $student['id'];
        $gender = $i % 2 === 0 ? 'L' : 'P';
        $nis = sprintf('2024%04d', $id);
        $nisn = sprintf('01234567%02d', $id);
        $birthYear = 2011 + ($id % 3);
        $birthDate = sprintf('%d-0%d-%02d', $birthYear, ($id % 9) + 1, ($id % 27) + 1);
        $phone = sprintf('0812-3456-78%02d', $id);
        $status = 'Aktif';
        $sdOrigin = 'SDN 1 Contoh';

        // Update siswa
        $stmt->execute([
            $nis,
            $nisn,
            $gender,
            'Bandung',
            $birthDate,
            'Islam',
            'Jl. Mawar No. ' . ($id + 10) . ', Bandung',
            'Fauzi Ramdan', // parent_name (legacy column)
            $phone,
            $status,
            $sdOrigin,
            $id,
        ]);

        // Seed parent details
        $isUsingGuardian = ($id % 5 === 0);
        $ortuStmt->execute([
            $id,
            'Drs. Fauzi Ramdan', // Father
            'PNS',
            '0812-3456-7890',
            'Hj. Siti Aminah, S.Pd', // Mother
            'Guru',
            '0821-9876-5432',
            $isUsingGuardian ? 'Budi Santoso' : null, // Guardian
            $isUsingGuardian ? 'Wiraswasta' : null,
            $isUsingGuardian ? '0813-1122-3344' : null,
            $isUsingGuardian ? 'Paman' : null
        ]);

        // Seed class history timeline
        $classQuery = $pdo->prepare('SELECT name FROM kelas WHERE id = ?');
        $classQuery->execute([$student['class_id']]);
        $activeClassName = $classQuery->fetchColumn() ?: 'VII A';

        // Current active semester/class
        $riwayatStmt->execute([
            $id,
            $activeClassName,
            '2025/2026',
            'Bu Ratna',
            78.3,
            null
        ]);

        // SD graduating class
        $riwayatStmt->execute([
            $id,
            'Kelas VI (SD)',
            '2024/2025',
            'SDN 1 Contoh',
            82.1,
            $sdOrigin
        ]);

        $count++;
    }

    return $count;
}

function seedRaportMerdeka(PDO $pdo, int $yearId, int $semId, array &$stats): void
{
    $predicates = ['SB', 'B', 'C'];
    $spiritualDesc = [
        'Menghargai ajaran agama dan toleransi antar umat beragama.',
        'Berdoa sebelum dan sesudah kegiatan belajar.',
    ];
    $socialDesc = [
        'Sopan, jujur, dan bertanggung jawab dalam kegiatan sekolah.',
        'Berinteraksi baik dengan teman dan guru.',
    ];
    $ekskul = [
        ['Pramuka', 'Mengikuti kegiatan pramuka dengan disiplin dan aktif.'],
        ['Basket', 'Menunjukkan kerja sama tim yang baik dalam latihan.'],
        ['English Club', 'Berpartisipasi aktif dalam kegiatan conversation club.'],
    ];
    $achievementTemplates = [
        'Menunjukkan pemahaman baik pada materi {subject}.',
        'Perlu peningkatan latihan soal {subject} secara rutin.',
        'Sangat antusias dan aktif saat pembelajaran {subject}.',
    ];

    $students = $pdo->query('SELECT id, name FROM siswa ORDER BY id LIMIT 15')->fetchAll();
    $subjects = $pdo->query('SELECT id, name FROM mata_pelajaran ORDER BY name')->fetchAll();

    $summaryStmt = $pdo->prepare('
        INSERT INTO ringkasan_raport (
            student_id, academic_year_id, semester_id,
            spiritual_predicate, spiritual_description,
            social_predicate, social_description,
            homeroom_note, height_cm, weight_kg
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            spiritual_predicate = VALUES(spiritual_predicate),
            spiritual_description = VALUES(spiritual_description),
            social_predicate = VALUES(social_predicate),
            social_description = VALUES(social_description),
            homeroom_note = VALUES(homeroom_note),
            height_cm = VALUES(height_cm),
            weight_kg = VALUES(weight_kg)
    ');

    $achStmt = $pdo->prepare('
        INSERT INTO prestasi_mapel (student_id, subject_id, academic_year_id, semester_id, predicate, description)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE predicate = VALUES(predicate), description = VALUES(description)
    ');

    $exStmt = $pdo->prepare('
        INSERT INTO ekstrakurikuler_siswa (student_id, academic_year_id, semester_id, activity_name, description, sort_order)
        VALUES (?, ?, ?, ?, ?, ?)
    ');

    foreach ($students as $idx => $student) {
        $studentId = (int) $student['id'];
        $height = 145 + ($idx % 15);
        $weight = 38 + ($idx % 12);

        $summaryStmt->execute([
            $studentId, $yearId, $semId,
            $predicates[$idx % 3], $spiritualDesc[$idx % 2],
            $predicates[($idx + 1) % 3], $socialDesc[$idx % 2],
            'Pertahankan semangat belajar dan kedisiplinan.',
            $height, $weight,
        ]);
        $stats['raport_summaries']++;

        foreach ($subjects as $sIdx => $subject) {
            $subjectId = (int) $subject['id'];
            $scoreStmt = $pdo->prepare('
                SELECT final_score FROM nilai
                WHERE student_id = ? AND subject_id = ? AND academic_year_id = ? AND semester_id = ?
            ');
            $scoreStmt->execute([$studentId, $subjectId, $yearId, $semId]);
            $final = $scoreStmt->fetchColumn();
            $predicate = RaportMerdeka::scoreToPredicate($final !== false ? (int) $final : null);
            if ($predicate === '-') {
                $predicate = 'B';
            }

            $tpl = $achievementTemplates[($studentId + $sIdx) % count($achievementTemplates)];
            $desc = str_replace('{subject}', $subject['name'], $tpl);

            $achStmt->execute([$studentId, $subjectId, $yearId, $semId, $predicate, $desc]);
            $stats['achievements']++;
        }

        $pdo->prepare('DELETE FROM ekstrakurikuler_siswa WHERE student_id = ? AND academic_year_id = ? AND semester_id = ?')
            ->execute([$studentId, $yearId, $semId]);

        foreach ($ekskul as $order => [$name, $desc]) {
        }
    }
}

function seedExtracurriculars(PDO $pdo, int $yearId, int $semId, array &$stats): void
{
    // 1. Clear existing extracurricular tables
    $pdo->exec("DELETE FROM prestasi_ekskul");
    $pdo->exec("DELETE FROM absensi_ekskul");
    $pdo->exec("DELETE FROM siswa_ekskul");
    $pdo->exec("DELETE FROM ekskul");

    // 2. Insert master extracurricular activities
    $ekskulList = [
        ['Pramuka', 'wajib', 'Kak Rudi', 'Lapangan Upacara', 'Selasa', '14.00-16.00', 'pramuka'],
        ['Paduan Suara', 'pilihan', 'Bu Anisa', 'Aula Sekolah', 'Sabtu', '08.00-10.00', 'seni'],
        ['Basket', 'pilihan', 'Pak Eko', 'Lapangan Basket', 'Jumat', '15.00-17.00', 'olahraga'],
        ['English Club', 'pilihan', 'Ms. Sarah', 'Lab Bahasa', 'Kamis', '14.00-16.00', 'bahasa'],
        ['Robotic Club', 'pilihan', 'Pak Dani', 'Lab Komputer', 'Rabu', '14.00-16.00', 'teknologi']
    ];

    $ekskulIds = [];
    $stmtEkskul = $pdo->prepare("
        INSERT INTO ekskul (nama, jenis, pembina, lokasi, hari, jam, kategori)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    foreach ($ekskulList as $e) {
        $stmtEkskul->execute($e);
        $ekskulIds[$e[0]] = (int)$pdo->lastInsertId();
    }

    // 3. Find students to register.
    $students = $pdo->query("SELECT id, name FROM siswa")->fetchAll();
    
    // We will search for student named Budi Hartono
    $budiId = null;
    foreach ($students as $s) {
        if (strpos(strtolower($s['name']), 'budi') !== false) {
            $budiId = (int)$s['id'];
            break;
        }
    }
    if (!$budiId && !empty($students)) {
        $budiId = (int)$students[0]['id'];
    }

    // Determine current semester label (Ganjil/Genap)
    $semLabel = 'Ganjil';
    $semRow = $pdo->prepare("SELECT name FROM semester WHERE id = ?");
    $semRow->execute([$semId]);
    $resSem = $semRow->fetchColumn();
    if ($resSem) {
        $semLabel = $resSem;
    }

    // Register Budi Hartono to Pramuka, Paduan Suara, and Basket
    $stmtSiswaEkskul = $pdo->prepare("
        INSERT INTO siswa_ekskul (id_siswa, id_ekskul, nilai, semester)
        VALUES (?, ?, ?, ?)
    ");
    foreach ($students as $s) {
        $sid = (int)$s['id'];
        
        if ($sid === $budiId) {
            // Budi: Pramuka (88)
            $stmtSiswaEkskul->execute([$sid, $ekskulIds['Pramuka'], 88, $semLabel]);
            
            // Budi: Paduan Suara (92)
            $stmtSiswaEkskul->execute([$sid, $ekskulIds['Paduan Suara'], 92, $semLabel]);
            
            // Budi: Basket (85)
            $stmtSiswaEkskul->execute([$sid, $ekskulIds['Basket'], 85, $semLabel]);
        } else {
            // Other students: just Pramuka (wajib) with random score
            $score = 70 + ($sid % 25);
            $stmtSiswaEkskul->execute([$sid, $ekskulIds['Pramuka'], $score, $semLabel]);
            
            // Give them one random pilihan ekskul too for variation
            $choiceKey = ($sid % 2 === 0) ? 'Paduan Suara' : 'Basket';
            if ($sid % 3 === 0) $choiceKey = 'English Club';
            if ($sid % 4 === 0) $choiceKey = 'Robotic Club';
            
            $stmtSiswaEkskul->execute([$sid, $ekskulIds[$choiceKey], 75 + ($sid % 20), $semLabel]);
        }
    }

    // 4. Seed attendance for Budi Hartono:
    // Paduan Suara: 14 meetings (12 Hadir, 1 Izin, 1 Alfa) -> H H H I H H H A H H H H H H
    $padusAttendance = ['H', 'H', 'H', 'I', 'H', 'H', 'H', 'A', 'H', 'H', 'H', 'H', 'H', 'H'];
    $stmtAbsen = $pdo->prepare("
        INSERT INTO absensi_ekskul (id_siswa, id_ekskul, tanggal, status)
        VALUES (?, ?, ?, ?)
    ");
    
    // Generate dates: 14 consecutive Saturdays leading up to today
    $date = new DateTime('today');
    $datesSaturdays = [];
    $currDate = clone $date;
    while (count($datesSaturdays) < 14) {
        if ($currDate->format('N') == 6) { // Saturday
            $datesSaturdays[] = $currDate->format('Y-m-d');
        }
        $currDate->modify('-1 day');
    }
    $datesSaturdays = array_reverse($datesSaturdays);
    for ($i = 0; $i < 14; $i++) {
        $stmtAbsen->execute([$budiId, $ekskulIds['Paduan Suara'], $datesSaturdays[$i], $padusAttendance[$i]]);
    }

    // Basket: 12 meetings (10 Hadir, 2 Izin/Sakit/Alfa) -> H H H I H H H H I H H H
    $basketAttendance = ['H', 'H', 'H', 'I', 'H', 'H', 'H', 'H', 'I', 'H', 'H', 'H'];
    $datesFridays = [];
    $currDate = clone $date;
    while (count($datesFridays) < 12) {
        if ($currDate->format('N') == 5) { // Friday
            $datesFridays[] = $currDate->format('Y-m-d');
        }
        $currDate->modify('-1 day');
    }
    $datesFridays = array_reverse($datesFridays);
    for ($i = 0; $i < 12; $i++) {
        $stmtAbsen->execute([$budiId, $ekskulIds['Basket'], $datesFridays[$i], $basketAttendance[$i]]);
    }

    // Pramuka: 16 meetings (16 Hadir)
    $datesTuesdays = [];
    $currDate = clone $date;
    while (count($datesTuesdays) < 16) {
        if ($currDate->format('N') == 2) { // Tuesday
            $datesTuesdays[] = $currDate->format('Y-m-d');
        }
        $currDate->modify('-1 day');
    }
    $datesTuesdays = array_reverse($datesTuesdays);
    for ($i = 0; $i < 16; $i++) {
        $stmtAbsen->execute([$budiId, $ekskulIds['Pramuka'], $datesTuesdays[$i], 'H']);
    }

    // 5. Seed achievements for Budi:
    $stmtPrestasi = $pdo->prepare("
        INSERT INTO prestasi_ekskul (id_siswa, id_ekskul, nama_lomba, peringkat, tingkat, tanggal)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmtPrestasi->execute([
        $budiId,
        $ekskulIds['Basket'],
        'Lomba Basket',
        'Juara 2',
        'kota',
        '2026-04-15'
    ]);
    $stmtPrestasi->execute([
        $budiId,
        $ekskulIds['Pramuka'],
        'Jambore',
        'Peserta terbaik',
        'kecamatan',
        '2026-03-10'
    ]);
    
    $stats['extracurriculars_seeded'] = count($ekskulList);
}

try {
    Schema::migrateAll($pdo);
    $stats['settings'] = ensureAppSettings($pdo);

    ensureUser($pdo, 'Administrator', 'admin@example.com', 'admin', $defaultPassword);
    ensureUser($pdo, 'Kepala Sekolah', 'kepsek@example.com', 'kepala_sekolah', $defaultPassword);

    foreach ($subjects as [$name, $kkm]) {
        $before = $subjectIds[$name] ?? null;
        $subjectIds[$name] = ensureSubject($pdo, $name, $kkm);
        if (!isset($before)) {
            $stats['subjects']++;
        }
    }

    foreach ($classes as $name) {
        $before = $classIds[$name] ?? null;
        $classIds[$name] = ensureClass($pdo, $name);
        if (!isset($before)) {
            $stats['classes']++;
        }
    }

    foreach ($teachers as [$name, $email, $mainSubject]) {
        $before = $teacherIds[$email] ?? null;
        $teacherIds[$email] = ensureUser($pdo, $name, $email, 'guru', $defaultPassword);
        if (!isset($before)) {
            $stats['teachers']++;
        }

        $teacherId = $teacherIds[$email];
        $subjectId = $subjectIds[$mainSubject] ?? null;
        if ($subjectId) {
            foreach ($classIds as $classId) {
                $stmt = $pdo->prepare(
                    'INSERT IGNORE INTO penugasan_guru (teacher_id, class_id, subject_id) VALUES (?, ?, ?)'
                );
                $stmt->execute([$teacherId, $classId, $subjectId]);
                $stats['assignments'] += $stmt->rowCount();
            }
        }
    }

    $homeroomMap = [];
    $teacherEmails = [
        'siti.nurhaliza@sekolah.test',
        'ahmad.wijaya@sekolah.test',
        'rina.melati@sekolah.test',
        'hendra.pratama@sekolah.test',
        'dewi.lestari@sekolah.test',
        'budi.santoso@sekolah.test',
        'kartika.indah@sekolah.test',
        'joko.widodo@sekolah.test',
        'ani.rahayu@sekolah.test',
        'rudi.hartono@sekolah.test',
    ];
    foreach ($classes as $idx => $className) {
        $homeroomMap[$className] = $teacherEmails[$idx % count($teacherEmails)];
    }

    foreach ($homeroomMap as $className => $teacherEmail) {
        if (!isset($classIds[$className], $teacherIds[$teacherEmail])) {
            continue;
        }
        $tid = $teacherIds[$teacherEmail];
        $stmt = $pdo->prepare('UPDATE kelas SET homeroom_teacher_id = ? WHERE id = ?');
        $stmt->execute([$tid, $classIds[$className]]);
        $stats['homeroom'] += $stmt->rowCount();
    }

    $academic = ensureAcademicYears($pdo);
    $yearId = $academic['year_id'];
    $semId = $academic['semester_id'];
    $prevYearId = $academic['prev_year_id'];

    foreach ($studentsByClass as $className => $students) {
        if (!isset($classIds[$className])) {
            continue;
        }
        $classId = $classIds[$className];

        foreach ($students as [$name, $email]) {
            $stmt = $pdo->prepare('SELECT s.id FROM siswa s JOIN pengguna u ON u.id = s.user_id WHERE u.email = ?');
            $stmt->execute([$email]);
            $exists = (bool) $stmt->fetch();

            $studentId = ensureStudent($pdo, $name, $email, $classId, $defaultPassword);
            if (!$exists) {
                $stats['students']++;
            }

            foreach ([$yearId, $prevYearId] as $yId) {
                $stmt = $pdo->prepare(
                    'INSERT IGNORE INTO pendaftaran (academic_year_id, student_id, class_id) VALUES (?, ?, ?)'
                );
                $stmt->execute([$yId, $studentId, $classId]);
                $stats['enrollments'] += $stmt->rowCount();
            }
        }
    }

    seedGrades($pdo, $yearId, $semId, $stats);
    seedAttendance($pdo, $yearId, $semId, $stats);
    seedStudentProfiles($pdo);

    seedRaportMerdeka($pdo, $yearId, $semId, $stats);
    seedExtracurriculars($pdo, $yearId, $semId, $stats);

    out('=== Seeder Dummy E-Raport (Lengkap) ===');
    out('');
    out('--- Master Data ---');
    out('Pengaturan sekolah   : ' . $stats['settings'] . ' key');
    out('Mata pelajaran baru  : ' . $stats['subjects']);
    out('Kelas baru           : ' . $stats['classes']);
    out('Guru baru            : ' . $stats['teachers']);
    out('Siswa baru           : ' . $stats['students']);
    out('Wali kelas di-set    : ' . $stats['homeroom']);
    out('Penugasan guru baru  : ' . $stats['assignments']);
    out('Enrollment baru      : ' . $stats['enrollments']);
    out('');
    out('--- Akademik ---');
    out('Komponen nilai       : ' . $stats['grade_components'] . ' record');
    out('Nilai akhir          : ' . $stats['grades'] . ' record');
    out('Kehadiran (30 hari)  : ' . $stats['attendance'] . ' record');
    out('');
    out('--- Raport Merdeka ---');
    out('Ringkasan raport     : ' . $stats['raport_summaries']);
    out('Deskripsi capaian    : ' . $stats['achievements']);
    out('Ekstrakurikuler      : ' . $stats['extracurriculars']);
    out('Ekskul Siswa Baru    : ' . ($stats['extracurriculars_seeded'] ?? 0));
    out('');
    out('Password default     : ' . $defaultPassword);
    out('');
    out('--- Akun Login ---');
    out('Admin    : admin@example.com');
    out('Kepsek   : kepsek@example.com');
    out('Guru     : siti.nurhaliza@sekolah.test');
    out('Siswa    : ahmad.fauzi.viia@sekolah.test');
} catch (Throwable $e) {
    out('ERROR: ' . $e->getMessage());
    exit(1);
}
