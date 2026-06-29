-- Migration for P5 (Projek Penguatan Profil Pelajar Pancasila)
USE eraport_smp;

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
);

CREATE TABLE IF NOT EXISTS nilai_p5 (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  p5_project_id INT NOT NULL,
  dimension VARCHAR(100) NOT NULL, -- e.g. beriman, berkebinekaan, gotong_royong, mandiri, bernalar_kritis, kreatif
  score ENUM('BB', 'MB', 'BSH', 'SB') NOT NULL,
  description TEXT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_student_project_dim (student_id, p5_project_id, dimension),
  CONSTRAINT fk_p5s_student FOREIGN KEY (student_id) REFERENCES siswa(id) ON DELETE CASCADE,
  CONSTRAINT fk_p5s_project FOREIGN KEY (p5_project_id) REFERENCES proyek_p5(id) ON DELETE CASCADE
);
