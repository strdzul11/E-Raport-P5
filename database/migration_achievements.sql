-- Migration for Achievements
USE eraport_smp;

CREATE TABLE IF NOT EXISTS prestasi_siswa (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  academic_year_id INT NOT NULL,
  semester_id INT NOT NULL,
  achievement_type VARCHAR(100) NOT NULL, -- e.g. Akademik, Olahraga, Kesenian, Keagamaan, dll.
  description TEXT NOT NULL, -- e.g. Juara 1 Lomba Pidato tingkat Kota
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sach_student FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE,
  CONSTRAINT fk_sach_year FOREIGN KEY (academic_year_id) REFERENCES tahun_akademik(id) ON DELETE CASCADE,
  CONSTRAINT fk_sach_sem FOREIGN KEY (semester_id) REFERENCES semester(id) ON DELETE CASCADE
);
