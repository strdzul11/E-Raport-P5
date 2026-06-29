## E-Raport SMP (PHP + MySQL + Tailwind)

Prerequisites
- XAMPP (Apache, MySQL)
- PHP 8+
- [Composer](https://getcomposer.org/) (untuk PDF via TCPDF)

Setup
1. Place this folder under `C:/xampp/htdocs/E-raport`.
2. Start Apache and MySQL from XAMPP.
3. Install PHP dependencies:
   ```bash
   composer install
   ```
4. Create database and tables:
   ```bash
   php database/migrate.php
   ```
   Or import `database/schema.sql` in phpMyAdmin, then run migrate for Merdeka/parent tables.
5. Seed sample data:
   ```bash
   php database/seed.php
   ```
6. Optional: copy `.env.example` to `.env` and adjust DB credentials / `APP_BASE_PATH`.
7. Visit `http://localhost/E-raport/`.

Default Users (after `php database/seed.php`)
- Admin: `admin@example.com` / `password123`
- Headmaster: `kepsek@example.com` / `password123`
- Teacher: `siti.nurhaliza@sekolah.test` / `password123`
- Student: `ahmad.fauzi.viia@sekolah.test` / `password123`
- Parent: `ortu.ahmad@sekolah.test` / `password123`

Structure
- `config/` — DB, security, schema bootstrap, domain helpers
- `src/Services/` — reusable business logic (Student, Class, …)
- `public/` — assets (compiled Tailwind CSS)
- `templates/` — layout and partials
- `pages/` — route handlers per role
- `database/` — schema, migrations, seeds
- `doc/REFACTOR_ROADMAP.md` — phased refactor plan

Environment (`.env`)
| Variable | Description |
|----------|-------------|
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` | MySQL connection |
| `APP_BASE_PATH` | URL prefix (auto-detected if empty) |
| `APP_SCHEMA_AUTO` | `1` = DDL on each request (dev only) |
| `APP_DEBUG` | Enable debug admin tools |

Production checklist
- Set `APP_SCHEMA_AUTO=0` and `APP_DEBUG=0`
- Run `php database/migrate.php` once per deploy
- Ensure `downloads/` is writable and not committed to git

Build Tailwind (optional, prebuilt css included)
```bash
npx tailwindcss -i ./public/tailwind.input.css -o ./public/tailwind.css --minify
```
