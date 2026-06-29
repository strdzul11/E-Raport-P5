# Roadmap Refaktor E-Raport SMP

Dokumen ini melacak perbaikan struktur bertahap tanpa rewrite total.

## Fase 1 — Fondasi (selesai)

| Item | Status | Catatan |
|------|--------|---------|
| Composer + TCPDF | ✅ | `composer install` → PDF asli `.pdf` |
| `APP_BASE_PATH` / auto-detect | ✅ | `config/config.php` → `app_base_path()` |
| Service layer tipis | ✅ | `src/Services/StudentService`, `ClassService` |
| Migrasi terpusat | ✅ | `php database/migrate.php` |
| Schema bootstrap | ✅ | `Schema::bootstrap()` — matikan di prod (`APP_SCHEMA_AUTO=0`) |
| `.gitignore` downloads | ✅ | Artefak generate tidak ikut repo |
| Bersihkan dead code PDF | ✅ | Template lama dihapus dari `pdf_generator.php` |

### Perintah setup setelah pull

```bash
composer install
php database/migrate.php
php database/seed.php
```

Opsional: salin `.env.example` → `.env` dan sesuaikan.

### Produksi

```env
APP_SCHEMA_AUTO=0
APP_DEBUG=0
APP_BASE_PATH=/E-raport
```

Jalankan migrasi sekali saat deploy: `php database/migrate.php`

---

## Fase 2 — Service layer (berikutnya)

- [ ] `GradeService` — input nilai, hitung final
- [ ] `RaportService` — wrap `RaportMerdeka::getReportData` / save
- [ ] `AttendanceService`
- [ ] Halaman guru/admin pakai service, bukan query inline

---

## Fase 3 — Routing & deploy

- [ ] Front controller `public/index.php` (opsional)
- [ ] Semua asset di `public/`
- [ ] Hapus hardcode path di dokumentasi lama

---

## Fase 4 — Kualitas

- [ ] PHPUnit untuk `StudentService`, predikat nilai
- [ ] Audit download path (hanya admin/role terotorisasi)
- [ ] Rotasi log + backup otomatis

---

## Struktur direktori (target)

```
E-raport/
├── config/          # bootstrap, DB, security, schema
├── src/Services/    # logika bisnis reusable
├── pages/           # controller per role (tipis)
├── templates/       # view partials
├── database/        # schema, migrate, seed
├── downloads/       # output generate (gitignored)
├── vendor/          # Composer (TCPDF)
└── doc/             # dokumentasi fase
```
