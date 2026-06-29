# 🎓 E-Raport SMP & P5 (Kurikulum Merdeka)

Aplikasi manajemen E-Raport tingkat Sekolah Menengah Pertama (SMP) berbasis web yang dirancang sesuai dengan standar **Kurikulum Merdeka**, lengkap dengan penilaian **P5 (Projek Penguatan Profil Pelajar Pancasila)**, sistem keamanan tingkat tinggi (Enterprise-Grade Security), dan Dashboard Analytics yang interaktif.

---

## 🚀 Fitur Utama

Sistem E-Raport ini dikembangkan melalui tiga fase utama untuk menghasilkan aplikasi yang aman, kaya fitur, dan berbasis data:

### 1. 🛡️ Keamanan & Stabilitas Tingkat Tinggi (Enterprise-Grade Security)
* **CSRF Protection System:** Perlindungan otomatis untuk semua request POST menggunakan token berbasis session. Diimplementasikan di [CSRFProtection](file:///c:/xampp/htdocs/E-raport/config/security.php).
* **Input Validation & Sanitization:** Validasi ketat (format email, kekuatan password minimal 8 karakter dengan kombinasi huruf besar/kecil/angka/karakter khusus) dan sanitasi output untuk mencegah serangan XSS. Diimplementasikan di [InputValidator](file:///c:/xampp/htdocs/E-raport/config/security.php).
* **Rate Limiting System:** Pencegahan serangan brute-force dengan pembatasan percobaan login (maksimal 5 kali dalam 15 menit). Diimplementasikan di [RateLimiter](file:///c:/xampp/htdocs/E-raport/config/security.php).
* **Backup & Restore Otomatis:** Utilitas backup database MySQL otomatis (`mysqldump`) dengan rotasi 30 hari yang dapat dikelola langsung dari panel admin. Diimplementasikan di [BackupSystem](file:///c:/xampp/htdocs/E-raport/config/security.php).
* **Session Security:** Regenerasi ID session saat login, auto-timeout setelah 8 jam, dan pembersihan cookie yang aman.
* **Security Headers & File Protection:** Konfigurasi [htaccess](file:///c:/xampp/htdocs/E-raport/.htaccess) untuk mencegah directory listing dan melindungi file sensitif (.env, .log, .sql).

### 2. 🎓 Manajemen Akademik & Ekspor Data
* **📄 PDF Raport Generator:** Pembuatan dokumen raport resmi secara otomatis dengan layout profesional, dilengkapi QR Code tanda tangan dan dukungan sistem fallback HTML. Dikelola oleh [pdf_generator.php](file:///c:/xampp/htdocs/E-raport/config/pdf_generator.php) dan halaman [generate_raport.php](file:///c:/xampp/htdocs/E-raport/pages/admin/generate_raport.php).
* **📥 Bulk Import Tools:** Fitur import data siswa dan nilai secara massal langsung dari file CSV dengan validasi data otomatis. Terletak di [bulk_import.php](file:///c:/xampp/htdocs/E-raport/pages/admin/bulk_import.php).
* **📊 Data Export System:** Ekspor data siswa, nilai, dan rekap kehadiran ke format CSV yang kompatibel dengan Excel atau Google Sheets. Diatur dalam [academic_features.php](file:///c:/xampp/htdocs/E-raport/config/academic_features.php).
* **🔔 Real-time Notifications:** Notifikasi langsung (bell badge) untuk pembaruan nilai, absensi, dan status sistem. Terintegrasi melalui [notification_bell.php](file:///c:/xampp/htdocs/E-raport/templates/notification_bell.php) dan [notifications.php](file:///c:/xampp/htdocs/E-raport/pages/notifications.php).
* **🔍 Data Validation & Consistency Engine:** Pendeteksi otomatis ketidakkonsistenan data (siswa tanpa kelas, siswa tanpa akun user, nilai tanpa komponen) beserta tombol auto-fix. Dikelola oleh `DataValidationSystem` di [academic_features.php](file:///c:/xampp/htdocs/E-raport/config/academic_features.php).

### 3. 📊 Dashboard Analytics & Visualisasi Data
* **📈 Key Performance Indicators (KPIs):** Informasi ringkas mengenai total siswa, rata-rata nilai sekolah, tingkat kelulusan, dan persentase kehadiran seluruh sekolah.
* **📉 Grafik Interaktif (Chart.js):**
  * *Grade Distribution:* Grafik doughnut untuk melihat sebaran nilai A-E.
  * *Attendance Trends:* Grafik garis untuk memantau tren kehadiran selama 30 hari terakhir.
  * *Subject Performance:* Grafik batang perbandingan rata-rata nilai antar mata pelajaran.
  * *Class Comparison:* Grafik perbandingan nilai rata-rata dan jumlah siswa antar kelas.
  Dibuat secara dinamis melalui [dashboard_analytics.php](file:///c:/xampp/htdocs/E-raport/config/dashboard_analytics.php) dan ditampilkan pada halaman [analytics.php](file:///c:/xampp/htdocs/E-raport/pages/admin/analytics.php).
* **👨‍🏫 Teacher Analytics Dashboard:** Halaman analitik khusus guru untuk memantau kelas wali, melacak progress siswa, serta mendeteksi siswa yang membutuhkan perhatian khusus. Halaman: [guru/analytics.php](file:///c:/xampp/htdocs/E-raport/pages/guru/analytics.php).

---

## 🛠️ Arsitektur & Struktur Folder

* [config/](file:///c:/xampp/htdocs/E-raport/config) — Pengaturan database, modul keamanan, bootstrap skema, dan utility helper.
* [src/Services/](file:///c:/xampp/htdocs/E-raport/src/Services) — Reusable business logic layer ([ClassService.php](file:///c:/xampp/htdocs/E-raport/src/Services/ClassService.php), [StudentService.php](file:///c:/xampp/htdocs/E-raport/src/Services/StudentService.php), [ExecutiveReportService.php](file:///c:/xampp/htdocs/E-raport/src/Services/ExecutiveReportService.php), dll.).
* [pages/](file:///c:/xampp/htdocs/E-raport/pages) — Route controller dan tampilan antarmuka terbagi berdasarkan role (Admin, Guru, Kepsek, Siswa).
* [templates/](file:///c:/xampp/htdocs/E-raport/templates) — Layout utama, navbar, sidebar, dan komponen notifikasi.
* [database/](file:///c:/xampp/htdocs/E-raport/database) — Skema database SQL, file migrasi, dan seed data sampel.
* [public/](file:///c:/xampp/htdocs/E-raport/public) — Asset statis (CSS Tailwind terkompilasi, logo, dll.).
* [doc/](file:///c:/xampp/htdocs/E-raport/doc) — Dokumen detail perkembangan fase sistem.

---

## 📋 Persyaratan Sistem

* **PHP 8.0** atau versi lebih baru.
* **MySQL/MariaDB** (disarankan menggunakan bundle XAMPP).
* **Composer** (untuk dependensi PDF via TCPDF).
* Browser modern (Chrome, Edge, Firefox, Safari).

---

## 🔧 Instalasi & Setup Lokal

1. **Unduh/Pindahkan Proyek:**
   Letakkan folder proyek di dalam direktori root server lokal Anda (misalnya `C:/xampp/htdocs/E-raport`).
2. **Aktifkan Web Server:**
   Jalankan modul Apache dan MySQL melalui XAMPP Control Panel.
3. **Instal Dependensi PHP:**
   Jalankan perintah berikut di terminal proyek:
   ```bash
   composer install
   ```
4. **Migrasi Database:**
   Buat database baru di MySQL, lalu jalankan script migrasi otomatis:
   ```bash
   php database/migrate.php
   ```
   *Alternatif:* Anda dapat mengimpor file [schema.sql](file:///c:/xampp/htdocs/E-raport/database/schema.sql) langsung melalui phpMyAdmin.
5. **Seed Data Sampel (Sangat Direkomendasikan):**
   Untuk mengisi data awal berupa siswa, guru, kelas, mata pelajaran, dan admin:
   ```bash
   php database/seed.php
   ```
6. **Konfigurasi Environment (`.env`):**
   Salin `.env.example` menjadi `.env` jika diperlukan, lalu sesuaikan koneksi database Anda:
   ```ini
   DB_HOST=localhost
   DB_NAME=e_raport
   DB_USER=root
   DB_PASS=
   APP_DEBUG=1
   APP_SCHEMA_AUTO=0
   ```
7. **Jalankan Aplikasi:**
   Akses melalui browser di alamat: [http://localhost/E-raport/](http://localhost/E-raport/)

---

## 🔑 Akun Uji Coba Default

Setelah menjalankan `php database/seed.php`, Anda dapat menggunakan akun-akun simulasi berikut untuk menguji sistem:

| Role | Username / Email | Password |
|------|------------------|----------|
| **Administrator** | `admin@example.com` | `password123` |
| **Kepala Sekolah** | `kepsek@example.com` | `password123` |
| **Guru Wali Kelas** | `siti.nurhaliza@sekolah.test` | `password123` |
| **Siswa** | `ahmad.fauzi.viia@sekolah.test` | `password123` |
| **Orang Tua Siswa** | `ortu.ahmad@sekolah.test` | `password123` |

---

## 🌐 Dukungan Multi-Bahasa

Sistem ini mendukung transisi bahasa secara real-time antara **Bahasa Indonesia** dan **Bahasa Inggris** untuk mempermudah operasional sekolah dengan standar internasional.

---

## 📝 Catatan Rilis & Pengembangan Selanjutnya

Detail roadmap pengembangan, log perbaikan bug, dan rincian fase dapat dilihat pada folder [doc/](file:///c:/xampp/htdocs/E-raport/doc):
* [Fase 1: Keamanan & Stabilitas](file:///c:/xampp/htdocs/E-raport/doc/FASE1_SECURITY_COMPLETE.md)
* [Fase 2: Fitur Akademik & Ekspor](file:///c:/xampp/htdocs/E-raport/doc/FASE2_ACADEMIC_FEATURES_COMPLETE.md)
* [Fase 3: Analitik & Visualisasi](file:///c:/xampp/htdocs/E-raport/doc/FASE3_ANALYTICS_COMPLETE.md)
* [Refactor Roadmap](file:///c:/xampp/htdocs/E-raport/doc/REFACTOR_ROADMAP.md)
* [Troubleshooting Fixed](file:///c:/xampp/htdocs/E-raport/doc/TROUBLESHOOTING_FIXED.md)
