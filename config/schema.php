<?php

require_once __DIR__ . '/raport_merdeka.php';

/**
 * Central schema migration control (replaces scattered ensureSchema in pages).
 */
class Schema
{
    public static function migrateAll(PDO $pdo): void
    {
        self::renameTablesIfExist($pdo);
        RaportMerdeka::ensureSchema($pdo);
        self::ensureStudentFields($pdo);
        self::ensureStudentProfileSchema($pdo);
        self::ensureAccountSecuritySchema($pdo);
        self::ensureExtracurricularSchema($pdo);
        self::ensureExecutiveReportSchema($pdo);
    }

    public static function renameTablesIfExist(PDO $pdo): void
    {
        $renameMap = [
            'users' => 'pengguna',
            'classes' => 'kelas',
            'students' => 'siswa',
            'academic_years' => 'tahun_akademik',
            'semesters' => 'semester',
            'enrollments' => 'pendaftaran',
            'subjects' => 'mata_pelajaran',
            'grade_components' => 'komponen_nilai',
            'grades' => 'nilai',
            'attendance' => 'kehadiran',
            'teacher_assignments' => 'penugasan_guru',
            'student_achievements' => 'prestasi_siswa',
            'subject_achievements' => 'prestasi_mapel',
            'student_extracurriculars' => 'ekstrakurikuler_siswa',
            'raport_summaries' => 'ringkasan_raport',
            'p5_projects' => 'proyek_p5',
            'p5_scores' => 'nilai_p5',
            'app_settings' => 'pengaturan_aplikasi',
        ];

        try {
            $existingTables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            return;
        }

        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        foreach ($renameMap as $oldTable => $newTable) {
            if (in_array($oldTable, $existingTables, true) && !in_array($newTable, $existingTables, true)) {
                try {
                    $pdo->exec("RENAME TABLE `{$oldTable}` TO `{$newTable}`");
                } catch (PDOException $e) {
                    // Ignore errors during migration
                }
            }
        }
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    }

    /**
     * Tambah kolom tanggal_lahir, tahun_masuk, tahun_lulus ke siswa jika belum ada.
     * Kolom ini digunakan untuk autentikasi siswa tanpa password biasa.
     */
    public static function ensureStudentFields(PDO $pdo): void
    {
        $existing = [];
        try {
            $rows = $pdo->query('SHOW COLUMNS FROM siswa')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $existing[] = $r['Field'];
            }
        } catch (PDOException $e) {
            return;
        }

        // Migrate data from tanggal_lahir to birth_date if tanggal_lahir exists
        if (in_array('tanggal_lahir', $existing, true)) {
            if (!in_array('birth_date', $existing, true)) {
                $pdo->exec("ALTER TABLE siswa ADD COLUMN birth_date DATE NULL AFTER birth_place");
            }
            $pdo->exec("UPDATE siswa SET birth_date = tanggal_lahir WHERE birth_date IS NULL AND tanggal_lahir IS NOT NULL");
            try {
                $pdo->exec("ALTER TABLE siswa DROP COLUMN tanggal_lahir");
            } catch (PDOException $e) {
                // Ignore if drop fails (e.g. key constraint or column doesn't exist anymore)
            }
        }

        if (!in_array('tahun_masuk', $existing)) {
            $pdo->exec("ALTER TABLE siswa ADD COLUMN tahun_masuk SMALLINT UNSIGNED NULL");
        }
        if (!in_array('tahun_lulus', $existing)) {
            $pdo->exec("ALTER TABLE siswa ADD COLUMN tahun_lulus SMALLINT UNSIGNED NULL");
        }
    }

    /**
     * Pastikan kolom-kolom profil siswa dan tabel penunjang (orang_tua, riwayat_kelas) ada di database.
     */
    public static function ensureStudentProfileSchema(PDO $pdo): void
    {
        // 1. Kolom tambahan di tabel siswa
        $cols = [
            'phone' => 'VARCHAR(20) NULL',
            'status' => "ENUM('Aktif', 'Non-aktif') NOT NULL DEFAULT 'Aktif'",
            'foto_profil' => 'VARCHAR(255) NULL',
            'previous_school' => 'VARCHAR(150) NULL'
        ];

        $existing = [];
        try {
            $rows = $pdo->query('SHOW COLUMNS FROM siswa')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $existing[] = $r['Field'];
            }
        } catch (PDOException $e) {
            return;
        }

        foreach ($cols as $col => $def) {
            if (!in_array($col, $existing, true)) {
                try {
                    $pdo->exec("ALTER TABLE siswa ADD COLUMN {$col} {$def}");
                } catch (PDOException $e) {
                    // Ignore errors if already added
                }
            }
        }

        // 2. Tabel orang_tua
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS orang_tua (
                id INT AUTO_INCREMENT PRIMARY KEY,
                student_id INT UNIQUE NOT NULL,
                father_name VARCHAR(100) NULL,
                father_job VARCHAR(100) NULL,
                father_phone VARCHAR(20) NULL,
                mother_name VARCHAR(100) NULL,
                mother_job VARCHAR(100) NULL,
                mother_phone VARCHAR(20) NULL,
                guardian_name VARCHAR(100) NULL,
                guardian_job VARCHAR(100) NULL,
                guardian_phone VARCHAR(20) NULL,
                guardian_relation VARCHAR(100) NULL,
                parent_email VARCHAR(120) NULL,
                CONSTRAINT fk_ortu_siswa FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // Alter orang_tua if parent_email column is missing
        $existingOrtu = [];
        try {
            $rows = $pdo->query('SHOW COLUMNS FROM orang_tua')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $existingOrtu[] = $r['Field'];
            }
        } catch (PDOException $e) {}
        
        if (!empty($existingOrtu) && !in_array('parent_email', $existingOrtu, true)) {
            try {
                $pdo->exec('ALTER TABLE orang_tua ADD COLUMN parent_email VARCHAR(120) NULL');
            } catch (PDOException $e) {}
        }

        // 3. Tabel riwayat_kelas
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS riwayat_kelas (
                id INT AUTO_INCREMENT PRIMARY KEY,
                student_id INT NOT NULL,
                class_name VARCHAR(50) NOT NULL,
                academic_year VARCHAR(20) NOT NULL,
                homeroom_teacher VARCHAR(100) NULL,
                average_score DECIMAL(5, 2) NULL,
                previous_school VARCHAR(150) NULL,
                CONSTRAINT fk_riwayat_siswa FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    }

    /**
     * Pastikan tabel penunjang modul Keamanan Akun ada di database.
     */
    public static function ensureAccountSecuritySchema(PDO $pdo): void
    {
        // 1. Tabel log_aktivitas
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS log_aktivitas (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                activity_type VARCHAR(50) NOT NULL,
                ip_address VARCHAR(45) NOT NULL,
                user_agent TEXT NOT NULL,
                city VARCHAR(100) NULL,
                session_id VARCHAR(128) NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_log_pengguna FOREIGN KEY (user_id) REFERENCES pengguna(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 2. Tabel notifikasi_siswa
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS notifikasi_siswa (
                student_id INT PRIMARY KEY,
                email_parent_summary TINYINT(1) NOT NULL DEFAULT 0,
                new_device_alert TINYINT(1) NOT NULL DEFAULT 0,
                school_announcements TINYINT(1) NOT NULL DEFAULT 0,
                CONSTRAINT fk_notif_siswa FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 3. Tabel reset_password
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS reset_password (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                token VARCHAR(64) UNIQUE NOT NULL,
                expires_at DATETIME NOT NULL,
                used TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_reset_pengguna FOREIGN KEY (user_id) REFERENCES pengguna(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    }

    /**
     * Pastikan tabel penunjang modul Ekstrakurikuler ada di database.
     */
    public static function ensureExtracurricularSchema(PDO $pdo): void
    {
        // 1. Table: ekskul
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS ekskul (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nama VARCHAR(100) NOT NULL,
                jenis ENUM('wajib', 'pilihan') NOT NULL,
                pembina VARCHAR(100) NOT NULL,
                lokasi VARCHAR(100) NOT NULL,
                hari VARCHAR(20) NOT NULL,
                jam VARCHAR(20) NOT NULL,
                kategori VARCHAR(50) NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 2. Table: siswa_ekskul
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS siswa_ekskul (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT NOT NULL,
                id_ekskul INT NOT NULL,
                nilai INT NOT NULL DEFAULT 0,
                semester VARCHAR(20) NOT NULL,
                CONSTRAINT fk_se_siswa FOREIGN KEY (id_siswa) REFERENCES siswa(id) ON DELETE CASCADE,
                CONSTRAINT fk_se_ekskul FOREIGN KEY (id_ekskul) REFERENCES ekskul(id) ON DELETE CASCADE,
                UNIQUE KEY uniq_siswa_ekskul (id_siswa, id_ekskul, semester)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 3. Table: absensi_ekskul
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS absensi_ekskul (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT NOT NULL,
                id_ekskul INT NOT NULL,
                tanggal DATE NOT NULL,
                status ENUM('H', 'I', 'A') NOT NULL,
                CONSTRAINT fk_ae_siswa FOREIGN KEY (id_siswa) REFERENCES siswa(id) ON DELETE CASCADE,
                CONSTRAINT fk_ae_ekskul FOREIGN KEY (id_ekskul) REFERENCES ekskul(id) ON DELETE CASCADE,
                UNIQUE KEY uniq_absensi_date (id_siswa, id_ekskul, tanggal)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 4. Table: prestasi_ekskul
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS prestasi_ekskul (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT NOT NULL,
                id_ekskul INT NOT NULL,
                nama_lomba VARCHAR(255) NOT NULL,
                peringkat VARCHAR(100) NOT NULL,
                tingkat VARCHAR(100) NOT NULL,
                tanggal DATE NOT NULL,
                CONSTRAINT fk_pe_siswa FOREIGN KEY (id_siswa) REFERENCES siswa(id) ON DELETE CASCADE,
                CONSTRAINT fk_pe_ekskul FOREIGN KEY (id_ekskul) REFERENCES ekskul(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    }

    /**
     * Pastikan tabel log_laporan dan setting default deadline pengisian rapor tersedia di database.
     */
    public static function ensureExecutiveReportSchema(PDO $pdo): void
    {
        // 1. Table log_laporan
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS log_laporan (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_user INT NOT NULL,
                tipe_laporan VARCHAR(100) NOT NULL,
                parameter_filter TEXT NOT NULL,
                format VARCHAR(20) NOT NULL,
                waktu_generate TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                path_file VARCHAR(255) NOT NULL,
                CONSTRAINT fk_log_laporan_user FOREIGN KEY (id_user) REFERENCES pengguna(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 2. Default deadline setting (7 days from 2026-06-13 is 2026-06-20)
        try {
            $stmt = $pdo->prepare("
                INSERT IGNORE INTO pengaturan_aplikasi (setting_key, setting_value) 
                VALUES ('raport_deadline', '2026-06-20')
            ");
            $stmt->execute();
        } catch (Throwable $e) {
            // Ignore if setting table is not created yet
        }
    }

    /** Run DDL at runtime only when APP_SCHEMA_AUTO is enabled (dev/XAMPP). */
    public static function bootstrap(PDO $pdo): void
    {
        self::renameTablesIfExist($pdo);
        if (!app_schema_auto_migrate()) {
            return;
        }
        self::migrateAll($pdo);
    }
}

