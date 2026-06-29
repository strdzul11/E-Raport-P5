-- E-Raport SMP Schema
CREATE DATABASE IF NOT EXISTS eraport_smp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE eraport_smp;

DROP TABLE IF EXISTS kehadiran;
DROP TABLE IF EXISTS nilai;
DROP TABLE IF EXISTS komponen_nilai;
DROP TABLE IF EXISTS mata_pelajaran;
DROP TABLE IF EXISTS penugasan_guru;
DROP TABLE IF EXISTS siswa;
DROP TABLE IF EXISTS kelas;
DROP TABLE IF EXISTS pendaftaran;
DROP TABLE IF EXISTS semester;
DROP TABLE IF EXISTS tahun_akademik;
DROP TABLE IF EXISTS pengguna;

CREATE TABLE pengguna (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','kepala_sekolah','guru','siswa') NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE kelas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL,
  homeroom_teacher_id INT NULL,
  CONSTRAINT fk_kelas_guru FOREIGN KEY (homeroom_teacher_id) REFERENCES pengguna(id) ON DELETE SET NULL
);

CREATE TABLE siswa (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNIQUE,
  name VARCHAR(100) NOT NULL,
  class_id INT NULL,
  CONSTRAINT fk_siswa_user FOREIGN KEY (user_id) REFERENCES pengguna(id) ON DELETE CASCADE,
  CONSTRAINT fk_siswa_kelas FOREIGN KEY (class_id) REFERENCES kelas(id) ON DELETE SET NULL
);

-- Academic structure
CREATE TABLE tahun_akademik (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(20) NOT NULL UNIQUE, -- e.g. 2025/2026
  is_active TINYINT(1) NOT NULL DEFAULT 0
);

CREATE TABLE semester (
  id INT AUTO_INCREMENT PRIMARY KEY,
  academic_year_id INT NOT NULL,
  name ENUM('Ganjil','Genap') NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uniq_year_sem (academic_year_id, name),
  CONSTRAINT fk_sem_year FOREIGN KEY (academic_year_id) REFERENCES tahun_akademik(id) ON DELETE CASCADE
);

-- Enrollment snapshot per year for archiving and promotions
CREATE TABLE pendaftaran (
  id INT AUTO_INCREMENT PRIMARY KEY,
  academic_year_id INT NOT NULL,
  student_id INT NOT NULL,
  class_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_year_student (academic_year_id, student_id),
  CONSTRAINT fk_enr_year FOREIGN KEY (academic_year_id) REFERENCES tahun_akademik(id) ON DELETE CASCADE,
  CONSTRAINT fk_enr_student FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE,
  CONSTRAINT fk_enr_class FOREIGN KEY (class_id) REFERENCES kelas(id) ON DELETE CASCADE
);

CREATE TABLE mata_pelajaran (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  kkm INT NOT NULL DEFAULT 70,
  weight_uh INT NOT NULL DEFAULT 30,
  weight_pts INT NOT NULL DEFAULT 30,
  weight_pas INT NOT NULL DEFAULT 40
);

-- Components per semester/year
CREATE TABLE komponen_nilai (
  student_id INT NOT NULL,
  subject_id INT NOT NULL,
  academic_year_id INT NOT NULL,
  semester_id INT NOT NULL,
  uh INT NOT NULL DEFAULT 0,
  pts INT NOT NULL DEFAULT 0,
  pas INT NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (student_id, subject_id, academic_year_id, semester_id),
  CONSTRAINT fk_gc_student FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE,
  CONSTRAINT fk_gc_subject FOREIGN KEY (subject_id) REFERENCES mata_pelajaran(id) ON DELETE CASCADE,
  CONSTRAINT fk_gc_year FOREIGN KEY (academic_year_id) REFERENCES tahun_akademik(id) ON DELETE CASCADE,
  CONSTRAINT fk_gc_sem FOREIGN KEY (semester_id) REFERENCES semester(id) ON DELETE CASCADE
);

CREATE TABLE nilai (
  student_id INT NOT NULL,
  subject_id INT NOT NULL,
  academic_year_id INT NOT NULL,
  semester_id INT NOT NULL,
  final_score INT NOT NULL,
  teacher_id INT NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (student_id, subject_id, academic_year_id, semester_id),
  CONSTRAINT fk_grades_student FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE,
  CONSTRAINT fk_grades_subject FOREIGN KEY (subject_id) REFERENCES mata_pelajaran(id) ON DELETE CASCADE,
  CONSTRAINT fk_grades_year FOREIGN KEY (academic_year_id) REFERENCES tahun_akademik(id) ON DELETE CASCADE,
  CONSTRAINT fk_grades_sem FOREIGN KEY (semester_id) REFERENCES semester(id) ON DELETE CASCADE,
  CONSTRAINT fk_grades_teacher FOREIGN KEY (teacher_id) REFERENCES pengguna(id) ON DELETE CASCADE
);

CREATE TABLE kehadiran (
  student_id INT NOT NULL,
  class_id INT NOT NULL,
  date DATE NOT NULL,
  status ENUM('hadir','izin','sakit','alfa') NOT NULL DEFAULT 'hadir',
  teacher_id INT NOT NULL,
  academic_year_id INT NOT NULL,
  semester_id INT NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (student_id, class_id, date, academic_year_id, semester_id),
  CONSTRAINT fk_att_student FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE,
  CONSTRAINT fk_att_class FOREIGN KEY (class_id) REFERENCES kelas(id) ON DELETE CASCADE,
  CONSTRAINT fk_att_teacher FOREIGN KEY (teacher_id) REFERENCES pengguna(id) ON DELETE CASCADE,
  CONSTRAINT fk_att_year FOREIGN KEY (academic_year_id) REFERENCES tahun_akademik(id) ON DELETE CASCADE,
  CONSTRAINT fk_att_sem FOREIGN KEY (semester_id) REFERENCES semester(id) ON DELETE CASCADE
);

-- Teacher assignments for class & subject
CREATE TABLE penugasan_guru (
  id INT AUTO_INCREMENT PRIMARY KEY,
  teacher_id INT NOT NULL,
  class_id INT NOT NULL,
  subject_id INT NOT NULL,
  UNIQUE KEY uniq_assignment (teacher_id, class_id, subject_id),
  CONSTRAINT fk_ta_teacher FOREIGN KEY (teacher_id) REFERENCES pengguna(id) ON DELETE CASCADE,
  CONSTRAINT fk_ta_class FOREIGN KEY (class_id) REFERENCES kelas(id) ON DELETE CASCADE,
  CONSTRAINT fk_ta_subject FOREIGN KEY (subject_id) REFERENCES mata_pelajaran(id) ON DELETE CASCADE
);

-- Seed roles/users
INSERT INTO pengguna (name, email, password_hash, role) VALUES
('Admin', 'admin@example.com', '$2y$10$XoYwzX7YxN3f8l4D6n1QOeX0m1kq5m1qGJ7y3mIYx5fBz8o0V8f9C', 'admin'), -- admin123
('Kepala Sekolah', 'kepsek@example.com', '$2y$10$Q0iGm9J9y1m2n3o4p5q6ruM9h8g7f6d5s4a3z2x1c0v9b8n7m6l5', 'kepala_sekolah'), -- kepsek123 (placeholder)
('Guru', 'guru@example.com', '$2y$10$yV6x0a2b3c4d5e6f7g8h9uK1L2M3N4O5P6Q7R8S9T0U1V2W3X4Y5', 'guru'), -- guru123 (placeholder)
('Siswa Akun', 'siswa@example.com', '$2y$10$Z1X2C3V4B5N6M7L8K9J0hGfEdCbAaZyXwVuTsRqPoNmLkJiHgF', 'siswa'); -- siswa123 (placeholder)

-- For portability, update password hashes at runtime if needed.

INSERT INTO kelas(name) VALUES 
('VII A'), ('VII B'), ('VII C'), ('VII D'), ('VII E'), ('VII F'), ('VII G'),
('VIII A'), ('VIII B'), ('VIII C'), ('VIII D'), ('VIII E'), ('VIII F'), ('VIII G'),
('IX A'), ('IX B'), ('IX C'), ('IX D'), ('IX E'), ('IX F'), ('IX G');

-- Create sample subjects
INSERT INTO mata_pelajaran(name) VALUES ('Matematika'),('Bahasa Indonesia'),('IPA'),('IPS'),('Bahasa Inggris');

-- Link sample student to user siswa@example.com
INSERT INTO siswa(user_id, name, class_id) SELECT id, 'Budi', 1 FROM pengguna WHERE email='siswa@example.com';

-- Seed initial academic year and semesters
INSERT INTO tahun_akademik(name, is_active) VALUES ('2025/2026', 1);
INSERT INTO semester(academic_year_id, name, is_active) SELECT id, 'Ganjil', 1 FROM tahun_akademik WHERE name='2025/2026';
