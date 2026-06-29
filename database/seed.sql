-- E-Raport SMP: referensi seed SQL (master data dasar)
-- Untuk seeder LENGKAP (nilai, absensi, raport merdeka, ortu, dll) jalankan:
--   php database/seed.php
--
-- Atau via browser (dev): http://localhost/E-raport/database/seed.php

USE eraport_smp;

-- Mata pelajaran
INSERT IGNORE INTO mata_pelajaran (name, kkm) VALUES
('Matematika', 70),
('Bahasa Indonesia', 70),
('Bahasa Inggris', 70),
('IPA', 70),
('IPS', 70),
('PPKn', 70),
('Seni Budaya', 70),
('PJOK', 70),
('Prakarya', 70),
('Informatika', 70);

-- Kelas
INSERT IGNORE INTO kelas (name) VALUES
('VII A'), ('VII B'), ('VII C'), ('VII D'), ('VII E'), ('VII F'), ('VII G'),
('VIII A'), ('VIII B'), ('VIII C'), ('VIII D'), ('VIII E'), ('VIII F'), ('VIII G'),
('IX A'), ('IX B'), ('IX C'), ('IX D'), ('IX E'), ('IX F'), ('IX G');

-- Tahun ajaran (seed.php akan melengkapi semester & data lainnya)
INSERT IGNORE INTO tahun_akademik (name, is_active) VALUES ('2025/2026', 1);
