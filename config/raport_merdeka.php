<?php

require_once __DIR__ . '/barcode.php';
require_once __DIR__ . '/signatory_qr.php';
require_once __DIR__ . '/school_settings.php';

class RaportMerdeka
{
    public static function ensureSchema(PDO $pdo): void
    {
        $cols = [
            'nis' => 'VARCHAR(20) NULL',
            'nisn' => 'VARCHAR(20) NULL',
            'gender' => "ENUM('L','P') NULL",
            'birth_place' => 'VARCHAR(80) NULL',
            'birth_date' => 'DATE NULL',
            'religion' => 'VARCHAR(30) NULL',
            'address' => 'TEXT NULL',
            'parent_name' => 'VARCHAR(100) NULL',
        ];
        foreach ($cols as $col => $def) {
            try {
                $pdo->exec("ALTER TABLE siswa ADD COLUMN {$col} {$def}");
            } catch (PDOException $e) {
                // column exists
            }
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS prestasi_mapel (
              student_id INT NOT NULL,
              subject_id INT NOT NULL,
              academic_year_id INT NOT NULL,
              semester_id INT NOT NULL,
              predicate CHAR(2) NULL,
              description TEXT NOT NULL,
              updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (student_id, subject_id, academic_year_id, semester_id),
              CONSTRAINT fk_sa_student FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE,
              CONSTRAINT fk_sa_subject FOREIGN KEY (subject_id) REFERENCES mata_pelajaran(id) ON DELETE CASCADE,
              CONSTRAINT fk_sa_year FOREIGN KEY (academic_year_id) REFERENCES tahun_akademik(id) ON DELETE CASCADE,
              CONSTRAINT fk_sa_sem FOREIGN KEY (semester_id) REFERENCES semester(id) ON DELETE CASCADE
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS ekstrakurikuler_siswa (
              id INT AUTO_INCREMENT PRIMARY KEY,
              student_id INT NOT NULL,
              academic_year_id INT NOT NULL,
              semester_id INT NOT NULL,
              activity_name VARCHAR(120) NOT NULL,
              description TEXT NOT NULL,
              sort_order INT NOT NULL DEFAULT 0,
              CONSTRAINT fk_ex_student FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE,
              CONSTRAINT fk_ex_year FOREIGN KEY (academic_year_id) REFERENCES tahun_akademik(id) ON DELETE CASCADE,
              CONSTRAINT fk_ex_sem FOREIGN KEY (semester_id) REFERENCES semester(id) ON DELETE CASCADE
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS ringkasan_raport (
              student_id INT NOT NULL,
              academic_year_id INT NOT NULL,
              semester_id INT NOT NULL,
              spiritual_predicate ENUM('SB','B','C','K') NULL,
              spiritual_description TEXT NULL,
              social_predicate ENUM('SB','B','C','K') NULL,
              social_description TEXT NULL,
              homeroom_note TEXT NULL,
              height_cm DECIMAL(5,2) NULL,
              weight_kg DECIMAL(5,2) NULL,
              updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (student_id, academic_year_id, semester_id),
              CONSTRAINT fk_rs_student FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE,
              CONSTRAINT fk_rs_year FOREIGN KEY (academic_year_id) REFERENCES tahun_akademik(id) ON DELETE CASCADE,
              CONSTRAINT fk_rs_sem FOREIGN KEY (semester_id) REFERENCES semester(id) ON DELETE CASCADE
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS proyek_p5 (
              id INT AUTO_INCREMENT PRIMARY KEY,
              academic_year_id INT NOT NULL,
              semester_id INT NOT NULL,
              class_id INT NOT NULL,
              theme VARCHAR(150) NOT NULL,
              title VARCHAR(255) NOT NULL,
              description TEXT NULL,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              CONSTRAINT fk_p5p_year FOREIGN KEY (academic_year_id) REFERENCES tahun_akademik(id) ON DELETE CASCADE,
              CONSTRAINT fk_p5p_sem FOREIGN KEY (semester_id) REFERENCES semester(id) ON DELETE CASCADE,
              CONSTRAINT fk_p5p_class FOREIGN KEY (class_id) REFERENCES kelas(id) ON DELETE CASCADE
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS nilai_p5 (
              id INT AUTO_INCREMENT PRIMARY KEY,
              student_id INT NOT NULL,
              p5_project_id INT NOT NULL,
              dimension VARCHAR(100) NOT NULL,
              score ENUM('BB', 'MB', 'BSH', 'SB') NOT NULL,
              description TEXT NULL,
              updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              UNIQUE KEY uniq_student_project_dim (student_id, p5_project_id, dimension),
              CONSTRAINT fk_p5s_student FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE,
              CONSTRAINT fk_p5s_project FOREIGN KEY (p5_project_id) REFERENCES proyek_p5(id) ON DELETE CASCADE
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS prestasi_siswa (
              id INT AUTO_INCREMENT PRIMARY KEY,
              student_id INT NOT NULL,
              academic_year_id INT NOT NULL,
              semester_id INT NOT NULL,
              achievement_type VARCHAR(100) NOT NULL,
              description TEXT NOT NULL,
              created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              CONSTRAINT fk_sach_student FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE,
              CONSTRAINT fk_sach_year FOREIGN KEY (academic_year_id) REFERENCES tahun_akademik(id) ON DELETE CASCADE,
              CONSTRAINT fk_sach_sem FOREIGN KEY (semester_id) REFERENCES semester(id) ON DELETE CASCADE
            )
        ");

        try {
            $pdo->exec("ALTER TABLE ringkasan_raport ADD COLUMN status ENUM('draft', 'submitted', 'verified', 'approved', 'published') NOT NULL DEFAULT 'draft'");
        } catch (PDOException $e) {
            // column already exists
        }
    }

    public static function getSetting(PDO $pdo, string $key, string $default = ''): string
    {
        try {
            $stmt = $pdo->prepare('SELECT setting_value FROM pengaturan_aplikasi WHERE setting_key = ? LIMIT 1');
            $stmt->execute([$key]);
            $row = $stmt->fetch();
            return (string) ($row['setting_value'] ?? $default);
        } catch (Throwable $e) {
            return $default;
        }
    }

    public static function getSchoolInfo(PDO $pdo): array
    {
        $branding = SchoolSettings::getBranding($pdo);

        return [
            'name' => $branding['name'],
            'address' => $branding['address'],
            'city' => $branding['city'],
            'npsn' => $branding['npsn'],
            'principal_title' => $branding['principal_title'],
            'logo_url' => $branding['logo_url'],
            'logo_path' => $branding['logo_path'],
        ];
    }

    public static function scoreToPredicate(?int $score): string
    {
        if ($score === null || $score <= 0) {
            return '-';
        }
        if ($score >= 86) {
            return 'A';
        }
        if ($score >= 71) {
            return 'B';
        }
        if ($score >= 56) {
            return 'C';
        }

        return 'D';
    }

    public static function defaultAchievementDescription(string $subject, ?int $score): string
    {
        $pred = self::scoreToPredicate($score);
        if ($pred === '-') {
            return 'Belum ada capaian penilaian pada mata pelajaran ' . $subject . '.';
        }

        $templates = [
            'A' => 'Menunjukkan penguasaan yang sangat baik pada capaian pembelajaran %s. Siswa konsisten, mandiri, dan mampu menganalisis materi dengan tepat.',
            'B' => 'Menunjukkan penguasaan yang baik pada capaian pembelajaran %s. Siswa memahami materi dengan baik dan memerlukan sedikit bimbingan pada materi tertentu.',
            'C' => 'Menunjukkan penguasaan yang cukup pada capaian pembelajaran %s. Siswa perlu meningkatkan ketekunan dan latihan agar capaian lebih optimal.',
            'D' => 'Perlu peningkatan pada capaian pembelajaran %s. Disarankan pendampingan intensif dan evaluasi berkala bersama orang tua.',
        ];

        return sprintf($templates[$pred] ?? $templates['C'], $subject);
    }

    public static function getReportData(PDO $pdo, int $studentId, int $yearId, int $semId): array
    {
        $stmt = $pdo->prepare('
            SELECT s.*, c.name AS class_name, u.email
            FROM siswa s
            LEFT JOIN kelas c ON c.id = s.class_id
            LEFT JOIN pengguna u ON u.id = s.user_id
            WHERE s.id = ?
        ');
        $stmt->execute([$studentId]);
        $student = $stmt->fetch() ?: [];

        $stmt = $pdo->prepare('
            SELECT ay.name AS academic_year, sem.name AS semester
            FROM tahun_akademik ay
            JOIN semester sem ON sem.academic_year_id = ay.id
            WHERE ay.id = ? AND sem.id = ?
        ');
        $stmt->execute([$yearId, $semId]);
        $academic = $stmt->fetch() ?: [];

        $stmt = $pdo->prepare('
            SELECT sub.id AS subject_id, sub.name AS subject_name, sub.kkm,
                   gc.uh, gc.pts, gc.pas, g.final_score,
                   sa.predicate, sa.description AS achievement_description
            FROM mata_pelajaran sub
            LEFT JOIN komponen_nilai gc ON gc.subject_id = sub.id
                AND gc.student_id = ? AND gc.academic_year_id = ? AND gc.semester_id = ?
            LEFT JOIN nilai g ON g.subject_id = sub.id
                AND g.student_id = ? AND g.academic_year_id = ? AND g.semester_id = ?
            LEFT JOIN prestasi_mapel sa ON sa.subject_id = sub.id
                AND sa.student_id = ? AND sa.academic_year_id = ? AND sa.semester_id = ?
            ORDER BY sub.name
        ');
        $stmt->execute([
            $studentId, $yearId, $semId,
            $studentId, $yearId, $semId,
            $studentId, $yearId, $semId,
        ]);
        $subjects = [];
        foreach ($stmt->fetchAll() as $row) {
            $score = $row['final_score'] !== null ? (int) $row['final_score'] : null;
            $desc = trim((string) ($row['achievement_description'] ?? ''));
            if ($desc === '') {
                $desc = self::defaultAchievementDescription((string) $row['subject_name'], $score);
            }
            $subjects[] = [
                'subject_id' => (int) $row['subject_id'],
                'subject_name' => $row['subject_name'],
                'final_score' => $score,
                'predicate' => $row['predicate'] ?: self::scoreToPredicate($score),
                'description' => $desc,
                'kkm' => (int) $row['kkm'],
            ];
        }

        $stmt = $pdo->prepare('
            SELECT activity_name, description
            FROM ekstrakurikuler_siswa
            WHERE student_id = ? AND academic_year_id = ? AND semester_id = ?
            ORDER BY sort_order, id
        ');
        $stmt->execute([$studentId, $yearId, $semId]);
        $extracurriculars = $stmt->fetchAll();

        $stmt = $pdo->prepare('
            SELECT * FROM ringkasan_raport
            WHERE student_id = ? AND academic_year_id = ? AND semester_id = ?
        ');
        $stmt->execute([$studentId, $yearId, $semId]);
        $summary = $stmt->fetch() ?: [];

        $stmt = $pdo->prepare('
            SELECT
                SUM(CASE WHEN status = "sakit" THEN 1 ELSE 0 END) AS sick,
                SUM(CASE WHEN status = "izin" THEN 1 ELSE 0 END) AS permission,
                SUM(CASE WHEN status = "alfa" THEN 1 ELSE 0 END) AS absent
            FROM kehadiran
            WHERE student_id = ? AND academic_year_id = ? AND semester_id = ?
        ');
        $stmt->execute([$studentId, $yearId, $semId]);
        $attendance = $stmt->fetch() ?: ['sick' => 0, 'permission' => 0, 'absent' => 0];

        // Fetch P5 projects and scores
        $p5_data = [];
        if (!empty($student['class_id'])) {
            $stmt = $pdo->prepare('
                SELECT p.id AS project_id, p.theme, p.title, p.description AS project_desc
                FROM proyek_p5 p
                WHERE p.class_id = ? AND p.academic_year_id = ? AND p.semester_id = ?
                ORDER BY p.id ASC
            ');
            $stmt->execute([(int)$student['class_id'], $yearId, $semId]);
            $p5_projects = $stmt->fetchAll();

            foreach ($p5_projects as $proj) {
                $stmtScore = $pdo->prepare('
                    SELECT dimension, score, description
                    FROM nilai_p5
                    WHERE student_id = ? AND p5_project_id = ?
                ');
                $stmtScore->execute([$studentId, (int)$proj['project_id']]);
                $scores_list = $stmtScore->fetchAll();

                $project_scores = [];
                foreach ($scores_list as $sc) {
                    $project_scores[$sc['dimension']] = [
                        'score' => $sc['score'],
                        'description' => $sc['description']
                    ];
                }

                $p5_data[] = [
                    'project' => $proj,
                    'scores' => $project_scores
                ];
            }
        }

        // Fetch student achievements
        $stmt = $pdo->prepare('
            SELECT achievement_type, description
            FROM prestasi_siswa
            WHERE student_id = ? AND academic_year_id = ? AND semester_id = ?
            ORDER BY id ASC
        ');
        $stmt->execute([$studentId, $yearId, $semId]);
        $achievements = $stmt->fetchAll();

        return [
            'student' => $student,
            'academic' => $academic,
            'school' => self::getSchoolInfo($pdo),
            'subjects' => $subjects,
            'extracurriculars' => $extracurriculars,
            'summary' => $summary,
            'attendance' => $attendance,
            'p5_data' => $p5_data,
            'achievements' => $achievements,
        ];
    }

    public static function saveReportInput(
        PDO $pdo,
        int $studentId,
        int $yearId,
        int $semId,
        array $input
    ): void {
        $spiritualPred = $input['spiritual_predicate'] ?? null;
        $socialPred = $input['social_predicate'] ?? null;
        if (!in_array($spiritualPred, ['SB', 'B', 'C', 'K', null, ''], true)) {
            $spiritualPred = null;
        }
        if (!in_array($socialPred, ['SB', 'B', 'C', 'K', null, ''], true)) {
            $socialPred = null;
        }

        $stmt = $pdo->prepare('
            INSERT INTO ringkasan_raport (
                student_id, academic_year_id, semester_id,
                spiritual_predicate, spiritual_description,
                social_predicate, social_description,
                homeroom_note, height_cm, weight_kg
            ) VALUES (?,?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE
                spiritual_predicate = VALUES(spiritual_predicate),
                spiritual_description = VALUES(spiritual_description),
                social_predicate = VALUES(social_predicate),
                social_description = VALUES(social_description),
                homeroom_note = VALUES(homeroom_note),
                height_cm = VALUES(height_cm),
                weight_kg = VALUES(weight_kg)
        ');
        $stmt->execute([
            $studentId, $yearId, $semId,
            $spiritualPred ?: null,
            trim((string) ($input['spiritual_description'] ?? '')),
            $socialPred ?: null,
            trim((string) ($input['social_description'] ?? '')),
            trim((string) ($input['homeroom_note'] ?? '')),
            ($input['height_cm'] ?? '') !== '' ? (float) $input['height_cm'] : null,
            ($input['weight_kg'] ?? '') !== '' ? (float) $input['weight_kg'] : null,
        ]);

        $achievements = $input['achievements'] ?? [];
        if (is_array($achievements)) {
            $stmt = $pdo->prepare('
                INSERT INTO prestasi_mapel (student_id, subject_id, academic_year_id, semester_id, predicate, description)
                VALUES (?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE predicate = VALUES(predicate), description = VALUES(description)
            ');
            foreach ($achievements as $subjectId => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $desc = trim((string) ($row['description'] ?? ''));
                if ($desc === '') {
                    continue;
                }
                $pred = $row['predicate'] ?? null;
                $stmt->execute([
                    $studentId,
                    (int) $subjectId,
                    $yearId,
                    $semId,
                    in_array($pred, ['A', 'B', 'C', 'D'], true) ? $pred : null,
                    $desc,
                ]);
            }
        }

        $pdo->prepare('
            DELETE FROM ekstrakurikuler_siswa
            WHERE student_id = ? AND academic_year_id = ? AND semester_id = ?
        ')->execute([$studentId, $yearId, $semId]);

        $extracurriculars = $input['extracurriculars'] ?? [];
        if (is_array($extracurriculars)) {
            $stmt = $pdo->prepare('
                INSERT INTO ekstrakurikuler_siswa (student_id, academic_year_id, semester_id, activity_name, description, sort_order)
                VALUES (?,?,?,?,?,?)
            ');
            $order = 0;
            foreach ($extracurriculars as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $name = trim((string) ($row['name'] ?? ''));
                $desc = trim((string) ($row['description'] ?? ''));
                if ($name === '' || $desc === '') {
                    continue;
                }
                $stmt->execute([$studentId, $yearId, $semId, $name, $desc, $order++]);
            }
        }
    }

    public static function formatGender(?string $gender): string
    {
        return $gender === 'L' ? 'Laki-laki' : ($gender === 'P' ? 'Perempuan' : '-');
    }

    public static function formatBirth(?string $place, ?string $date): string
    {
        if (!$place && !$date) {
            return '-';
        }
        $formatted = $place ?: '';
        if ($date) {
            $ts = strtotime($date);
            $formatted .= ($formatted ? ', ' : '') . ($ts ? date('d F Y', $ts) : $date);
        }

        return $formatted ?: '-';
    }

    public static function reportStylesheet(bool $isPdf = false): string
    {
        if ($isPdf) {
            return <<<'CSS'
            * { box-sizing: border-box; }
            body {
                font-family: 'Times New Roman', Times, serif;
                font-size: 9.5pt;
                color: #000000;
                margin: 0;
                line-height: 1.2;
                background-color: #ffffff;
            }
            .raport-wrapper {
                width: 100%;
                margin: 0;
                padding: 0;
                background-color: #ffffff;
            }
            .raport-page {
                background-color: #ffffff;
                padding: 0;
                border: none;
            }
            .kop {
                text-align: center;
                border-bottom: 2px solid #000000;
                padding-bottom: 4px;
                margin-bottom: 8px;
            }
            .kop-logo {
                max-height: 50px;
                max-width: 90px;
                margin: 0 auto 4px;
                display: block;
            }
            .kop h1 { font-size: 12pt; margin: 0 0 2px; text-transform: uppercase; }
            .kop p { margin: 1px 0; font-size: 8.5pt; }
            .title-box { text-align: center; margin: 6px 0 8px; }
            .title-box h3 { margin: 0; font-size: 10.5pt; text-decoration: underline; }
            .title-box p { margin: 2px 0 0; font-size: 9.5pt; }
            
            table.raport-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; table-layout: fixed; }
            table.raport-table th { border: 1px solid #000000; padding: 4px 6px; vertical-align: top; background-color: #f5f5f5; text-align: center; font-weight: bold; font-size: 9pt; }
            table.raport-table td { border: 1px solid #000000; padding: 4px 6px; vertical-align: top; font-size: 9pt; }
            
            table.identity-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
            table.identity-table td { border: none; padding: 1.5px 0; vertical-align: top; font-size: 9pt; }
            table.identity-table td.label { width: 30%; }
            table.identity-table td.sep { width: 3%; }
            table.identity-table td.value { width: 67%; }
            
            .section-title {
                font-weight: bold;
                margin: 8px 0 4px;
                text-transform: uppercase;
                font-size: 9.5pt;
            }
            .desc { text-align: justify; font-size: 9pt; line-height: 1.25; }
            
            table.attendance-compact { width: 50%; border-collapse: collapse; margin-bottom: 8px; }
            table.attendance-compact td { border: 1px solid #000000; padding: 4px 6px; font-size: 9pt; }
            
            table.note-box { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
            table.note-box td { border: 1px solid #000000; padding: 6px; min-height: 30px; font-size: 9pt; }
            
            .p5-project-box {
                margin-bottom: 12px;
                border: 1px solid #000000;
                padding: 8px;
            }
            
            table.signature-table { width: 100%; margin-top: 12px; }
            table.signature-table td { border: none; text-align: center; width: 50%; padding: 6px 8px 0; vertical-align: top; font-size: 9pt; }
            .signature-barcode img { width: 75px; height: 75px; }
            .signature-name { font-weight: bold; margin-top: 2px; text-decoration: underline; }
            .signature-hint { font-size: 7pt; color: #555; margin-top: 1px; }
            
            .text-center { text-align: center; }
            .place-date { margin-top: 10px; text-align: right; padding-right: 8px; font-size: 9pt; }
            .footer-note {
                font-size: 7.5pt;
                margin-top: 10px;
                text-align: center;
                color: #555;
                border-top: 1px solid #ddd;
                padding-top: 6px;
            }
CSS;
        }

        return <<<'CSS'
        @page { size: A4; margin: 15mm 18mm; }
        * { box-sizing: border-box; }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 11pt;
            color: #111;
            margin: 0;
            line-height: 1.45;
            background: #eef1f4;
        }
        .raport-wrapper {
            max-width: 210mm;
            margin: 24px auto;
            padding: 0 16px 32px;
        }
        .raport-page {
            background: #fff;
            padding: 18mm 20mm 22mm;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
            border: 1px solid #d8dde3;
        }
        .kop {
            text-align: center;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
            margin-bottom: 16px;
        }
        .kop-logo {
            max-height: 72px;
            max-width: 120px;
            margin: 0 auto 10px;
            display: block;
            object-fit: contain;
        }
        .kop h1 { font-size: 14pt; margin: 0 0 6px; text-transform: uppercase; letter-spacing: 0.5px; }
        .kop p { margin: 3px 0; font-size: 10pt; }
        .title-box { text-align: center; margin: 18px 0 20px; }
        .title-box h3 { margin: 0; font-size: 12pt; text-decoration: underline; }
        .title-box p { margin: 6px 0 0; font-size: 11pt; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; table-layout: fixed; }
        th, td { border: 1px solid #000; padding: 7px 10px; vertical-align: top; word-wrap: break-word; }
        th { background: #f5f5f5; text-align: center; font-weight: bold; }
        table.identity-table { margin-bottom: 16px; table-layout: auto; }
        table.identity-table td {
            border: none;
            padding: 5px 8px;
            vertical-align: top;
        }
        table.identity-table td.label { width: 32%; padding-left: 0; }
        table.identity-table td.sep { width: 3%; padding-left: 0; padding-right: 4px; }
        table.identity-table td.value { padding-right: 0; }
        .section-title {
            font-weight: bold;
            margin: 18px 0 8px;
            text-transform: uppercase;
            font-size: 11pt;
        }
        .desc { text-align: justify; font-size: 10.5pt; line-height: 1.5; }
        table.attendance-compact { width: 55%; margin-left: 0; table-layout: auto; }
        table.note-box td { min-height: 48px; }
        .signature-table { width: 100%; margin-top: 28px; border: none; table-layout: auto; }
        .signature-table td { border: none; text-align: center; width: 50%; padding: 12px 16px 0; vertical-align: top; }
        .signature-barcode img { width: 95px; height: 95px; }
        .signature-name { font-weight: bold; margin-top: 6px; text-decoration: underline; }
        .signature-hint { font-size: 8pt; color: #555; margin-top: 2px; }
        .text-center { text-align: center; }
        .place-date { margin-top: 24px; text-align: right; padding-right: 8px; }
        .footer-note {
            font-size: 9pt;
            margin-top: 20px;
            text-align: center;
            color: #555;
            border-top: 1px solid #ddd;
            padding-top: 10px;
        }
        .p5-project-box {
            margin-bottom: 20px;
            border: 1px solid #000;
            padding: 12px;
            border-radius: 6px;
        }
        @media print {
            body { background: #fff; }
            .raport-wrapper { max-width: none; margin: 0; padding: 0; }
            .raport-page { box-shadow: none; border: none; padding: 0; }
        }
CSS;
    }

    public static function classBundleStylesheet(): string
    {
        return <<<'CSS'
        .report-bundle-toolbar {
            position: sticky;
            top: 0;
            z-index: 20;
            background: #1e293b;
            color: #fff;
            padding: 12px 20px;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
        }
        .report-bundle-toolbar button {
            background: #0891b2;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 8px 16px;
            font-size: 13px;
            cursor: pointer;
        }
        .report-bundle-toolbar button:hover { background: #0e7490; }
        .report-bundle-page {
            margin-bottom: 32px;
        }
        .report-bundle-page:last-child {
            margin-bottom: 0;
        }
        @media print {
            .report-bundle-toolbar { display: none !important; }
            .report-bundle-page {
                page-break-after: always;
                break-after: page;
                margin-bottom: 0;
            }
            .report-bundle-page:last-child {
                page-break-after: auto;
                break-after: auto;
            }
        }
CSS;
    }

    public static function buildClassBundleHtml(array $htmlPages, string $titleLabel): string
    {
        $body = '';
        foreach ($htmlPages as $html) {
            if (preg_match('/<body[^>]*>(.*)<\/body>/is', $html, $matches)) {
                $body .= '<div class="report-bundle-page">' . trim($matches[1]) . '</div>';
            }
        }

        $title = htmlspecialchars($titleLabel, ENT_QUOTES, 'UTF-8');
        $printLabel = getCurrentLanguage() === 'en' ? 'Print / Save as PDF' : 'Cetak / Simpan PDF';

        return '<!DOCTYPE html>'
            . '<html lang="' . htmlspecialchars(getCurrentLanguage()) . '">'
            . '<head><meta charset="UTF-8"><title>' . $title . '</title>'
            . '<style>' . self::reportStylesheet() . self::classBundleStylesheet() . '</style>'
            . '</head><body>'
            . '<div class="report-bundle-toolbar">'
            . '<span><strong>' . $title . '</strong> — ' . count($htmlPages) . ' raport</span>'
            . '<button type="button" onclick="window.print()">' . htmlspecialchars($printLabel) . '</button>'
            . '</div>'
            . $body
            . '</body></html>';
    }

    public static function renderReportHtml(
        array $data,
        array $signatures,
        string $wkBarcode,
        string $ksBarcode,
        string $scanHint,
        bool $isEnglish = false,
        bool $isPdf = false
    ): string {
        $student = $data['student'];
        $school = $data['school'];
        $academic = $data['academic'];
        $summary = $data['summary'];
        $subjects = $data['subjects'];
        $extracurriculars = $data['extracurriculars'];
        $attendance = $data['attendance'];
        $p5_data = $data['p5_data'] ?? [];
        $achievements = $data['achievements'] ?? [];
        $homeroom = $signatures['homeroom'];
        $principal = $signatures['principal'];

        $semLabel = $academic['semester'] ?? '';
        $reportPhase = $semLabel === 'Genap'
            ? ($isEnglish ? 'End Semester Report' : 'Raport Akhir Semester')
            : ($isEnglish ? 'Mid Semester Report' : 'Raport Tengah Semester');

        ob_start();
        include __DIR__ . '/raport_merdeka_template.php';

        return (string) ob_get_clean();
    }
}
