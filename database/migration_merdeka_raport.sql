-- Kurikulum Merdeka / format raport dinas
USE eraport_smp;

ALTER TABLE siswa
  ADD COLUMN IF NOT EXISTS nis VARCHAR(20) NULL AFTER name,
  ADD COLUMN IF NOT EXISTS nisn VARCHAR(20) NULL AFTER nis,
  ADD COLUMN IF NOT EXISTS gender ENUM('L','P') NULL AFTER nisn,
  ADD COLUMN IF NOT EXISTS birth_place VARCHAR(80) NULL AFTER gender,
  ADD COLUMN IF NOT EXISTS birth_date DATE NULL AFTER birth_place,
  ADD COLUMN IF NOT EXISTS religion VARCHAR(30) NULL AFTER birth_date,
  ADD COLUMN IF NOT EXISTS address TEXT NULL AFTER religion,
  ADD COLUMN IF NOT EXISTS parent_name VARCHAR(100) NULL AFTER address;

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
);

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
);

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
);
