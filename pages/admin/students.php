<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin']);

$defaultPasswordSetting = 'password123';
try {
    $stmtSetting = $pdo->prepare('SELECT setting_value FROM pengaturan_aplikasi WHERE setting_key = ? LIMIT 1');
    $stmtSetting->execute(['default_password']);
    $defaultPasswordSetting = (string)($stmtSetting->fetch()['setting_value'] ?? 'password123');
    if ($defaultPasswordSetting === '') $defaultPasswordSetting = 'password123';
} catch (Throwable $e) {
    // app_settings table may not exist yet
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('pages/admin/students.php');

    if (($_POST['action'] ?? '') === 'gen_nis') {
        // AJAX: return next available NIS for a given year
        $year = (int)($_POST['year'] ?? date('Y'));
        if ($year < 2000 || $year > 2099) $year = (int)date('Y');
        $prefix = (string)$year;
        $row = $pdo->prepare('SELECT nis FROM siswa WHERE nis LIKE ? ORDER BY nis DESC LIMIT 1');
        $row->execute([$prefix . '%']);
        $lastNis = $row->fetchColumn();
        if ($lastNis) {
            $seq = (int)substr($lastNis, 4) + 1;
        } else {
            $seq = 1;
        }
        $nextNis = $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
        header('Content-Type: application/json');
        echo json_encode(['nis' => $nextNis]);
        exit;
    }

    if (($_POST['action'] ?? '') === 'create') {
        $name         = trim($_POST['name'] ?? '');
        $email        = trim($_POST['email'] ?? '');
        $classId      = (int)($_POST['class_id'] ?? 0);
        $password     = $_POST['password'] ?? $defaultPasswordSetting;
        $birthDate    = trim($_POST['birth_date'] ?? '');
        $tahunMasuk   = (int)($_POST['tahun_masuk'] ?? 0);
        $tahunLulus   = (int)($_POST['tahun_lulus'] ?? 0);
        $nisInput     = trim($_POST['nis'] ?? '');
        $nisnInput    = trim($_POST['nisn'] ?? '');
        $gender       = in_array($_POST['gender'] ?? '', ['L', 'P']) ? $_POST['gender'] : null;

        // Auto-generate NIS if not provided
        if ($nisInput === '') {
            $year   = $tahunMasuk ?: (int)date('Y');
            $prefix = (string)$year;
            $row = $pdo->prepare('SELECT nis FROM siswa WHERE nis LIKE ? ORDER BY nis DESC LIMIT 1');
            $row->execute([$prefix . '%']);
            $lastNis = $row->fetchColumn();
            $seq = $lastNis ? (int)substr($lastNis, 4) + 1 : 1;
            $nisInput = $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
        }

        // Auto-generate NISN if not provided (10-digit unique)
        if ($nisnInput === '') {
            do {
                $nisnInput = '0' . str_pad((string)rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
                $chk = $pdo->prepare('SELECT id FROM siswa WHERE nisn = ? LIMIT 1');
                $chk->execute([$nisnInput]);
            } while ($chk->fetch());
        }

        if ($name && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $dup = $pdo->prepare('SELECT id FROM pengguna WHERE email = ? LIMIT 1');
            $dup->execute([$email]);
            if ($dup->fetch()) {
                $_SESSION['flash_error'] = t('email_already_registered');
            } else {
                $stmt = $pdo->prepare('INSERT INTO pengguna(name, email, password_hash, role) VALUES (?,?,?,?)');
                $stmt->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT), 'siswa']);
                $userId = $pdo->lastInsertId();

                $stmt = $pdo->prepare('INSERT INTO siswa(user_id, name, class_id, nis, nisn, gender, birth_date, tahun_masuk, tahun_lulus) VALUES (?,?,?,?,?,?,?,?,?)');
                $stmt->execute([$userId, $name, $classId ?: null, $nisInput, $nisnInput, $gender, $birthDate ?: null, $tahunMasuk ?: null, $tahunLulus ?: null]);
                $_SESSION['flash_success'] = t('student_created');
            }
        }
    } elseif (($_POST['action'] ?? '') === 'bulk_import') {
        $csvData = $_POST['csv_data'] ?? '';
        $defaultClassId = (int)($_POST['default_class_id'] ?? 0);
        $defaultPassword = $_POST['default_password'] ?? $defaultPasswordSetting;
        
        if ($csvData) {
            $lines = explode("\n", trim($csvData));
            $imported = 0;
            $errors = [];
            
            foreach ($lines as $lineNum => $line) {
                $line = trim($line);
                if (empty($line)) continue;
                
                $parts = str_getcsv($line);
                if (count($parts) < 2) {
                    $errors[] = "Baris " . ($lineNum + 1) . ": Format tidak valid (minimal nama dan email)";
                    continue;
                }
                
                $name = trim($parts[0]);
                $email = trim($parts[1]);
                $classId = isset($parts[2]) ? (int)trim($parts[2]) : $defaultClassId;
                $password = isset($parts[3]) ? trim($parts[3]) : $defaultPassword;
                
                if (empty($name) || empty($email)) {
                    $errors[] = "Baris " . ($lineNum + 1) . ": Nama dan email wajib diisi";
                    continue;
                }
                
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = "Baris " . ($lineNum + 1) . ": Format email tidak valid";
                    continue;
                }
                
                // Check if email already exists
                $stmt = $pdo->prepare('SELECT id FROM pengguna WHERE email = ?');
                $stmt->execute([$email]);
                if ($stmt->fetch()) {
                    $errors[] = "Baris " . ($lineNum + 1) . ": Email sudah terdaftar";
                    continue;
                }
                
                try {
                    // Create user account
                    $stmt = $pdo->prepare('INSERT INTO pengguna(name, email, password_hash, role) VALUES (?,?,?,?)');
                    $stmt->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT), 'siswa']);
                    $userId = $pdo->lastInsertId();
                    
                    // Create student record
                    $stmt = $pdo->prepare('INSERT INTO siswa(user_id, name, class_id) VALUES (?,?,?)');
                    $stmt->execute([$userId, $name, $classId ?: null]);
                    
                    $imported++;
                } catch (Exception $e) {
                    $errors[] = "Baris " . ($lineNum + 1) . ": " . $e->getMessage();
                }
            }
            
            $flashMsg = t('students_imported_count', ['count' => $imported]);
            if (!empty($errors)) {
                $flashMsg .= ' ' . implode(', ', $errors);
            }
            $_SESSION['flash_success'] = $flashMsg;
        }
    } elseif (($_POST['action'] ?? '') === 'export') {
        // Export students to CSV
        $students = $pdo->query('SELECT s.name, u.email, c.name AS class_name FROM siswa s LEFT JOIN pengguna u ON u.id = s.user_id LEFT JOIN kelas c ON c.id = s.class_id ORDER BY s.name')->fetchAll();
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="students_export_' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Nama', 'Email', 'Kelas']);
        
        foreach ($students as $student) {
            fputcsv($output, [$student['name'], $student['email'], $student['class_name'] ?? '']);
        }
        
        fclose($output);
        exit;
    } elseif (($_POST['action'] ?? '') === 'update') {
        $id           = (int)($_POST['id'] ?? 0);
        $name         = trim($_POST['name'] ?? '');
        $classId      = (int)($_POST['class_id'] ?? 0);
        $birthDate    = trim($_POST['birth_date'] ?? '');
        $tahunMasuk   = (int)($_POST['tahun_masuk'] ?? 0);
        $tahunLulus   = (int)($_POST['tahun_lulus'] ?? 0);
        $nisInput     = trim($_POST['nis'] ?? '');
        $nisnInput    = trim($_POST['nisn'] ?? '');
        $gender       = in_array($_POST['gender'] ?? '', ['L', 'P']) ? $_POST['gender'] : null;

        if ($id && $name) {
            $stmt = $pdo->prepare('UPDATE siswa SET name=?, class_id=?, nis=?, nisn=?, gender=?, birth_date=?, tahun_masuk=?, tahun_lulus=? WHERE id=?');
            $stmt->execute([$name, $classId ?: null, $nisInput ?: null, $nisnInput ?: null, $gender, $birthDate ?: null, $tahunMasuk ?: null, $tahunLulus ?: null, $id]);
            $_SESSION['flash_success'] = t('student_updated');
        }
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $pdo->prepare('SELECT user_id FROM siswa WHERE id=?');
            $stmt->execute([$id]);
            $student = $stmt->fetch();

            if ($student) {
                $stmt = $pdo->prepare('DELETE FROM siswa WHERE id=?');
                $stmt->execute([$id]);
                $_SESSION['flash_success'] = t('student_deleted');
            }
        }
    }
    if (($_POST['action'] ?? '') !== 'export') {
        header('Location: ' . route('pages/admin/students.php'));
        exit;
    }
}

$classes = $pdo->query('SELECT id, name FROM kelas ORDER BY name')->fetchAll();

// ── Search & filter params ──────────────────────────────────
$searchQ       = trim($_GET['q'] ?? '');
$filterClass   = (int)($_GET['class_id'] ?? 0);
$filterGender  = in_array($_GET['gender'] ?? '', ['L', 'P']) ? $_GET['gender'] : '';

// Build dynamic WHERE
$whereParts = [];
$whereParams = [];

if ($searchQ !== '') {
    $whereParts[]  = '(s.name LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ? OR u.email LIKE ?)';
    $like = '%' . $searchQ . '%';
    $whereParams = array_merge($whereParams, [$like, $like, $like, $like]);
}
if ($filterClass > 0) {
    $whereParts[]  = 's.class_id = ?';
    $whereParams[] = $filterClass;
}
if ($filterGender !== '') {
    $whereParts[]  = 's.gender = ?';
    $whereParams[] = $filterGender;
}

$whereSQL = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

// Total count with filter
$countStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM siswa s LEFT JOIN pengguna u ON u.id = s.user_id ' . $whereSQL
);
$countStmt->execute($whereParams);
$totalStudents = (int) $countStmt->fetchColumn();

$perPage = 10;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$totalPages = max(1, (int) ceil($totalStudents / $perPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $perPage;

$studentsStmt = $pdo->prepare(
    'SELECT s.id, s.name, s.class_id, c.name AS class_name, u.email,
            s.nis, s.nisn, s.gender,
            s.birth_date, s.tahun_masuk, s.tahun_lulus
     FROM siswa s
     LEFT JOIN kelas c ON c.id = s.class_id
     LEFT JOIN pengguna u ON u.id = s.user_id
     ' . $whereSQL . '
     ORDER BY s.name
     LIMIT ? OFFSET ?'
);
// Bind WHERE params first, then LIMIT/OFFSET as integers
$paramIndex = 1;
foreach ($whereParams as $val) {
    $studentsStmt->bindValue($paramIndex++, $val);
}
$studentsStmt->bindValue($paramIndex++, $perPage, PDO::PARAM_INT);
$studentsStmt->bindValue($paramIndex,   $offset,  PDO::PARAM_INT);
$studentsStmt->execute();
$students = $studentsStmt->fetchAll();

$buildPageUrl = static function (int $page) use ($searchQ, $filterClass, $filterGender): string {
    $params = [];
    if ($searchQ !== '')    $params['q']        = $searchQ;
    if ($filterClass > 0)   $params['class_id'] = $filterClass;
    if ($filterGender !== '') $params['gender']  = $filterGender;
    if ($page > 1)          $params['page']     = $page;
    $qs = $params ? ('?' . http_build_query($params)) : '';
    return route('pages/admin/students.php') . $qs;
};

$title = 'Kelola Siswa';
ob_start();
?>
<h1 class="text-xl font-semibold mb-4">Kelola Siswa</h1>

<!-- Bulk Import Section -->
<div class="bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-md p-4 mb-6">
    <h3 class="font-semibold text-blue-800 dark:text-blue-200 mb-3">📥 Impor Massal Siswa</h3>
    <div class="text-sm text-blue-700 dark:text-blue-300 mb-3">
        <p class="mb-2">Impor banyak siswa sekaligus dengan format CSV:</p>
        <div class="bg-white dark:bg-slate-800 p-3 rounded border border-slate-200 dark:border-slate-700 text-xs font-mono text-slate-800 dark:text-slate-200">
            <strong>Format:</strong> Nama, Email, ID Kelas (opsional), Kata Sandi (opsional)<br>
            <strong>ID Kelas:</strong> 
            <?php foreach ($classes as $c): ?>
                <?php echo $c['name'] . '=' . $c['id']; ?><?php echo $c !== end($classes) ? ', ' : ''; ?>
            <?php endforeach; ?><br>
            <strong>Contoh:</strong><br>
            Budi Santoso, budi@example.com, 1, <?php echo htmlspecialchars($defaultPasswordSetting); ?><br>
            Siti Aminah, siti@example.com, 1, <?php echo htmlspecialchars($defaultPasswordSetting); ?><br>
            Ahmad Rizki, ahmad@example.com, 2, <?php echo htmlspecialchars($defaultPasswordSetting); ?>
        </div>
    </div>
    
    <form method="post" class="space-y-3">
        <?php echo CSRFProtection::tokenField(); ?>
        <input type="hidden" name="action" value="bulk_import" />
        <div>
            <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Data CSV</label>
            <textarea name="csv_data" rows="6" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-2 w-full font-mono text-sm bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" 
                      placeholder="Budi Santoso, budi@example.com, 1, <?php echo htmlspecialchars($defaultPasswordSetting); ?>&#10;Siti Aminah, siti@example.com, 1, <?php echo htmlspecialchars($defaultPasswordSetting); ?>&#10;Ahmad Rizki, ahmad@example.com, 2, <?php echo htmlspecialchars($defaultPasswordSetting); ?>"></textarea>
        </div>
        <div class="grid sm:grid-cols-2 gap-3">
            <div>
                <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Kelas Default (jika tidak diisi)</label>
                <select name="default_class_id" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-2 w-full bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100">
                    <option value="">Tanpa Kelas</option>
                    <?php foreach ($classes as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Kata Sandi Default (jika tidak diisi)</label>
                <input name="default_password" type="text" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-2 w-full bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" value="<?php echo htmlspecialchars($defaultPasswordSetting); ?>" />
            </div>
        </div>
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">
            📥 Impor Siswa
        </button>
    </form>
</div>

<!-- Export Section -->
<div class="bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-md p-4 mb-6">
    <h3 class="font-semibold text-green-800 dark:text-green-200 mb-3">📤 Ekspor Siswa</h3>
    <div class="text-sm text-green-700 dark:text-green-300 mb-3">
        <p>Ekspor semua siswa ke file CSV untuk cadangan atau penggunaan eksternal.</p>
    </div>
    <form method="post" class="inline">
        <?php echo CSRFProtection::tokenField(); ?>
        <input type="hidden" name="action" value="export" />
        <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded hover:bg-green-700">
            📤 Ekspor ke CSV
        </button>
    </form>
</div>

<!-- Single Add Section -->
<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md p-4 mb-6">
    <h3 class="font-semibold text-slate-900 dark:text-slate-100 mb-3"><?php echo t('add_single_student'); ?></h3>
    <form method="post" id="formTambahSiswa" class="grid gap-3">
        <?php echo CSRFProtection::tokenField(); ?>
        <input type="hidden" name="action" value="create" />

        <!-- Nama & Email -->
        <div class="grid sm:grid-cols-2 gap-3">
            <div class="grid gap-2">
                <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Nama Siswa <span class="text-red-500">*</span></label>
                <input name="name" id="addName" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" required />
            </div>
            <div class="grid gap-2">
                <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Email <span class="text-red-500">*</span></label>
                <input name="email" id="addEmail" type="email" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" required />
            </div>
        </div>

        <!-- NIS & NISN -->
        <div class="grid sm:grid-cols-2 gap-3">
            <div class="grid gap-2">
                <label class="text-sm font-medium text-slate-700 dark:text-slate-300">
                    NIS
                    <span class="ml-1 text-xs font-normal text-blue-600 dark:text-blue-400">(otomatis)</span>
                </label>
                <div class="relative">
                    <input name="nis" id="addNis" type="text" maxlength="20"
                           placeholder="Dibuat otomatis…"
                           class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 pr-20 w-full bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" />
                    <button type="button" onclick="refreshNIS()"
                            class="absolute right-1 top-1/2 -translate-y-1/2 px-2 py-0.5 text-xs bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 rounded hover:bg-slate-200 dark:hover:bg-slate-600">
                        🔄 Refresh
                    </button>
                </div>
                <p class="text-xs text-slate-500">Format: TahunMasuk + urutan (mis: 20240012). Kosongkan = generate otomatis.</p>
            </div>
            <div class="grid gap-2">
                <label class="text-sm font-medium text-slate-700 dark:text-slate-300">
                    NISN
                    <span class="ml-1 text-xs font-normal text-blue-600 dark:text-blue-400">(otomatis)</span>
                </label>
                <div class="relative">
                    <input name="nisn" id="addNisn" type="text" maxlength="20"
                           placeholder="Dibuat otomatis…"
                           class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 pr-20 w-full bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" />
                    <button type="button" onclick="refreshNISN()"
                            class="absolute right-1 top-1/2 -translate-y-1/2 px-2 py-0.5 text-xs bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 rounded hover:bg-slate-200 dark:hover:bg-slate-600">
                        🔄 Refresh
                    </button>
                </div>
                <p class="text-xs text-slate-500">10 digit dari Dapodik. Kosongkan = generate sementara.</p>
            </div>
        </div>

        <!-- Kelas & Jenis Kelamin -->
        <div class="grid sm:grid-cols-2 gap-3">
            <div class="grid gap-2">
                <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Kelas</label>
                <select name="class_id" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100">
                    <option value="">Tanpa Kelas</option>
                    <?php foreach ($classes as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid gap-2">
                <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Jenis Kelamin <span class="text-red-500">*</span></label>
                <div class="flex gap-4 mt-1">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="gender" value="L" class="accent-blue-600" required />
                        <span class="text-sm text-slate-700 dark:text-slate-300">👦 Laki-laki</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="gender" value="P" class="accent-pink-500" />
                        <span class="text-sm text-slate-700 dark:text-slate-300">👧 Perempuan</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Tanggal Lahir & Tahun Masuk / Lulus -->
        <div class="grid sm:grid-cols-3 gap-3">
            <div class="grid gap-2">
                <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Tanggal Lahir</label>
                <input name="birth_date" id="addTanggalLahir" type="date"
                       class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" />
                <p class="text-xs text-slate-500">Digunakan sebagai bagian password (DDMM)</p>
            </div>
            <div class="grid gap-2">
                <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Tahun Masuk</label>
                <input name="tahun_masuk" id="addTahunMasuk" type="number" min="2000" max="2099"
                       placeholder="misal: <?php echo date('Y'); ?>"
                       class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" />
            </div>
            <div class="grid gap-2">
                <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Tahun Lulus</label>
                <input name="tahun_lulus" id="addTahunLulus" type="number" min="2000" max="2099"
                       placeholder="misal: <?php echo date('Y') + 3; ?>"
                       class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" />
            </div>
        </div>

        <!-- Password preview -->
        <div class="rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 p-3 text-xs text-amber-800 dark:text-amber-200">
            💡 <strong>Format password login siswa:</strong> <code class="font-mono">DDMM</code> + <code class="font-mono">tahun masuk (2 digit)</code> + <code class="font-mono">tahun lulus (2 digit)</code><br>
            Contoh: lahir <strong>26 Nov</strong>, masuk <strong>2023</strong>, lulus <strong>2026</strong> → password: <strong class="font-mono">26112326</strong>
            <span id="addPwdBox" class="hidden"> &nbsp;|&nbsp; Password siswa ini: <strong id="addPwdText" class="font-mono"></strong></span>
        </div>

        <button class="rounded-md bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 w-full sm:w-auto font-medium"><?php echo t('add_student'); ?></button>
    </form>
</div>

<div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-md">

    <!-- Search Bar -->
    <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700">
        <form method="get" id="searchForm" class="flex flex-wrap gap-2 items-end">
            <!-- Keyword -->
            <div class="flex-1 min-w-[180px]">
                <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Cari Siswa</label>
                <div class="relative">
                    <span class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">🔍</span>
                    <input type="text" name="q" id="searchQ" value="<?php echo htmlspecialchars($searchQ); ?>"
                           placeholder="Nama, NIS, NISN, atau email…"
                           class="w-full pl-8 pr-3 py-1.5 text-sm border border-slate-300 dark:border-slate-600 rounded-md bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500" />
                </div>
            </div>
            <!-- Filter Kelas -->
            <div class="min-w-[130px]">
                <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Kelas</label>
                <select name="class_id" class="w-full py-1.5 px-2 text-sm border border-slate-300 dark:border-slate-600 rounded-md bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">Semua Kelas</option>
                    <?php foreach ($classes as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>" <?php echo $filterClass === (int)$c['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Filter Gender -->
            <div class="min-w-[110px]">
                <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Jenis Kelamin</label>
                <select name="gender" class="w-full py-1.5 px-2 text-sm border border-slate-300 dark:border-slate-600 rounded-md bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">Semua</option>
                    <option value="L" <?php echo $filterGender === 'L' ? 'selected' : ''; ?>>👦 Laki-laki</option>
                    <option value="P" <?php echo $filterGender === 'P' ? 'selected' : ''; ?>>👧 Perempuan</option>
                </select>
            </div>
            <!-- Buttons -->
            <div class="flex gap-2">
                <button type="submit" class="px-3 py-1.5 text-sm bg-blue-600 hover:bg-blue-700 text-white rounded-md font-medium transition-colors">Cari</button>
                <?php if ($searchQ !== '' || $filterClass > 0 || $filterGender !== ''): ?>
                <a href="<?php echo route('pages/admin/students.php'); ?>" class="px-3 py-1.5 text-sm bg-slate-200 dark:bg-slate-700 hover:bg-slate-300 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-300 rounded-md font-medium transition-colors">✕ Reset</a>
                <?php endif; ?>
            </div>
        </form>
        <!-- Active filter badges & result count -->
        <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500">
            <?php if ($searchQ !== '' || $filterClass > 0 || $filterGender !== ''): ?>
                <span class="font-medium text-slate-700 dark:text-slate-300">Filter aktif:</span>
                <?php if ($searchQ !== ''): ?>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-blue-100 dark:bg-blue-900/40 text-blue-700 dark:text-blue-300">
                    🔍 "<?php echo htmlspecialchars($searchQ); ?>"
                </span>
                <?php endif; ?>
                <?php if ($filterClass > 0): ?>
                    <?php $activeClass = array_filter($classes, fn($c) => (int)$c['id'] === $filterClass); $activeClass = reset($activeClass); ?>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-purple-100 dark:bg-purple-900/40 text-purple-700 dark:text-purple-300">
                        🏫 <?php echo htmlspecialchars($activeClass['name'] ?? ''); ?>
                    </span>
                <?php endif; ?>
                <?php if ($filterGender !== ''): ?>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-pink-100 dark:bg-pink-900/40 text-pink-700 dark:text-pink-300">
                    <?php echo $filterGender === 'L' ? '👦 Laki-laki' : '👧 Perempuan'; ?>
                </span>
                <?php endif; ?>
                <span class="text-slate-400">— ditemukan <?php echo $totalStudents; ?> siswa</span>
            <?php else: ?>
                <span>Total <?php echo $totalStudents; ?> siswa terdaftar</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="px-4 py-2 border-b border-slate-200 dark:border-slate-700 font-semibold flex flex-wrap items-center justify-between gap-2 text-slate-900 dark:text-slate-100">
        <span>Daftar Siswa</span>
        <?php if ($totalStudents > 0): ?>
        <span class="text-sm font-normal text-slate-500">
            Menampilkan <?php echo $offset + 1; ?>–<?php echo min($offset + $perPage, $totalStudents); ?> dari <?php echo $totalStudents; ?>
        </span>
        <?php endif; ?>
    </div>
    <div class="overflow-x-auto">
    <table class="w-full">
        <thead>
            <tr class="text-left border-b border-slate-200 dark:border-slate-700">
                <th class="px-3 py-2 text-slate-900 dark:text-slate-100">Nama</th>
                <th class="px-3 py-2 text-slate-900 dark:text-slate-100">NIS</th>
                <th class="px-3 py-2 text-slate-900 dark:text-slate-100">NISN</th>
                <th class="px-3 py-2 text-slate-900 dark:text-slate-100">L/P</th>
                <th class="px-3 py-2 text-slate-900 dark:text-slate-100">Kelas</th>
                <th class="px-3 py-2 text-slate-900 dark:text-slate-100">Tgl Lahir</th>
                <th class="px-3 py-2 text-slate-900 dark:text-slate-100">Masuk</th>
                <th class="px-3 py-2 text-slate-900 dark:text-slate-100">Password Login</th>
                <th class="px-3 py-2 text-slate-900 dark:text-slate-100">Aksi</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($students)): ?>
            <tr>
                <td colspan="4" class="px-3 py-8 text-center text-slate-500">Tidak ada siswa.</td>
            </tr>
        <?php endif; ?>
        <?php foreach ($students as $s): ?>
            <?php
                $pwdPreview = '';
                if ($s['birth_date'] && $s['tahun_masuk'] && $s['tahun_lulus']) {
                    $pwdPreview = date('d', strtotime($s['birth_date']))
                               . date('m', strtotime($s['birth_date']))
                               . substr((string)$s['tahun_masuk'], -2)
                               . substr((string)$s['tahun_lulus'], -2);
                }
            ?>
            <tr class="border-b border-slate-200 dark:border-slate-700">
                <td class="px-3 py-2 text-slate-900 dark:text-slate-100">
                    <?php echo htmlspecialchars($s['name']); ?>
                    <div class="text-xs text-slate-400"><?php echo htmlspecialchars($s['email']); ?></div>
                </td>
                <td class="px-3 py-2 font-mono text-sm text-slate-700 dark:text-slate-300"><?php echo htmlspecialchars($s['nis'] ?? '-'); ?></td>
                <td class="px-3 py-2 font-mono text-sm text-slate-700 dark:text-slate-300"><?php echo htmlspecialchars($s['nisn'] ?? '-'); ?></td>
                <td class="px-3 py-2 text-center">
                    <?php if ($s['gender'] === 'L'): ?>
                        <span class="text-blue-600 font-bold">L</span>
                    <?php elseif ($s['gender'] === 'P'): ?>
                        <span class="text-pink-500 font-bold">P</span>
                    <?php else: ?>
                        <span class="text-slate-300">-</span>
                    <?php endif; ?>
                </td>
                <td class="px-3 py-2 text-slate-900 dark:text-slate-100"><?php echo htmlspecialchars($s['class_name'] ?? '-'); ?></td>
                <td class="px-3 py-2 text-slate-600 dark:text-slate-400 text-sm"><?php echo $s['birth_date'] ? date('d/m/Y', strtotime($s['birth_date'])) : '-'; ?></td>
                <td class="px-3 py-2 text-slate-600 dark:text-slate-400 text-sm"><?php echo $s['tahun_masuk'] ?? '-'; ?></td>
                <td class="px-3 py-2">
                    <?php if ($pwdPreview): ?>
                    <span class="font-mono text-xs bg-emerald-100 dark:bg-emerald-900/30 text-emerald-800 dark:text-emerald-200 px-2 py-1 rounded"><?php echo htmlspecialchars($pwdPreview); ?></span>
                    <?php else: ?>
                    <span class="text-xs text-slate-400 italic">Belum diset</span>
                    <?php endif; ?>
                </td>
                <td class="px-3 py-2">
                    <div class="flex gap-2">
                        <button onclick="editStudent(<?php echo htmlspecialchars(json_encode($s)); ?>)" class="px-2 py-1 text-xs bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-200 rounded hover:bg-blue-200 dark:hover:bg-blue-800">Ubah</button>
                        <form method="post" data-confirm="Apakah Anda yakin ingin menghapus siswa ini?" class="inline">
                            <?php echo CSRFProtection::tokenField(); ?>
                            <input type="hidden" name="action" value="delete" />
                            <input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>" />
                            <button class="px-2 py-1 text-xs bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-200 rounded hover:bg-red-200 dark:hover:bg-red-800">Hapus</button>
                        </form>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-3">
        <div class="text-sm text-slate-600 dark:text-slate-400">
            Halaman <?php echo $currentPage; ?> dari <?php echo $totalPages; ?>
        </div>
        <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
            <?php if ($currentPage > 1): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($currentPage - 1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-700">← Sebelumnya</a>
            <?php else: ?>
            <span class="px-3 py-1.5 rounded border border-slate-200 dark:border-slate-700 text-sm text-slate-400 cursor-not-allowed">← Sebelumnya</span>
            <?php endif; ?>

            <?php
            $windowStart = max(1, $currentPage - 2);
            $windowEnd = min($totalPages, $currentPage + 2);
            if ($windowStart > 1): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl(1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-700">1</a>
            <?php if ($windowStart > 2): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
            <?php endif; ?>

            <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
            <?php if ($p === $currentPage): ?>
            <span class="px-3 py-1.5 rounded bg-blue-600 text-white text-sm font-medium"><?php echo $p; ?></span>
            <?php else: ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($p)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-700"><?php echo $p; ?></a>
            <?php endif; ?>
            <?php endfor; ?>

            <?php if ($windowEnd < $totalPages): ?>
            <?php if ($windowEnd < $totalPages - 1): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($totalPages)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-700"><?php echo $totalPages; ?></a>
            <?php endif; ?>

            <?php if ($currentPage < $totalPages): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($currentPage + 1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-700">Berikutnya →</a>
            <?php else: ?>
            <span class="px-3 py-1.5 rounded border border-slate-200 dark:border-slate-700 text-sm text-slate-400 cursor-not-allowed">Berikutnya →</span>
            <?php endif; ?>
        </nav>
    </div>
    <?php endif; ?>
</div>

<!-- Edit Modal -->
<div id="editModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white dark:bg-slate-800 rounded-lg p-6 w-full max-w-md border border-slate-200 dark:border-slate-700">
            <h3 class="text-lg font-semibold mb-4 text-slate-900 dark:text-slate-100">Ubah Data Siswa</h3>
            <form method="post" id="editForm">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" value="update" />
                <input type="hidden" name="id" id="editId" />
                <div class="grid gap-3">
                    <!-- Nama -->
                    <div>
                        <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Nama <span class="text-red-500">*</span></label>
                        <input name="name" id="editName" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 w-full bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" required />
                    </div>
                    <!-- NIS & NISN -->
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300">NIS</label>
                            <input name="nis" id="editNis" type="text" maxlength="20"
                                   class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 w-full font-mono bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" />
                        </div>
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300">NISN</label>
                            <input name="nisn" id="editNisn" type="text" maxlength="20"
                                   class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 w-full font-mono bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" />
                        </div>
                    </div>
                    <!-- Kelas & Jenis Kelamin -->
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Kelas</label>
                            <select name="class_id" id="editClass" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 w-full bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100">
                                <option value="">Tanpa Kelas</option>
                                <?php foreach ($classes as $c): ?>
                                <option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Jenis Kelamin</label>
                            <div class="flex gap-4 mt-2">
                                <label class="flex items-center gap-1.5 cursor-pointer">
                                    <input type="radio" name="gender" id="editGenderL" value="L" class="accent-blue-600" />
                                    <span class="text-sm text-slate-700 dark:text-slate-300">L</span>
                                </label>
                                <label class="flex items-center gap-1.5 cursor-pointer">
                                    <input type="radio" name="gender" id="editGenderP" value="P" class="accent-pink-500" />
                                    <span class="text-sm text-slate-700 dark:text-slate-300">P</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <!-- Tanggal Lahir -->
                    <div>
                        <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Tanggal Lahir</label>
                        <input name="birth_date" id="editTanggalLahir" type="date" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 w-full bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" />
                    </div>
                    <!-- Tahun Masuk / Lulus -->
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Tahun Masuk</label>
                            <input name="tahun_masuk" id="editTahunMasuk" type="number" min="2000" max="2099" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 w-full bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" />
                        </div>
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Tahun Lulus</label>
                            <input name="tahun_lulus" id="editTahunLulus" type="number" min="2000" max="2099" class="border border-slate-300 dark:border-slate-600 rounded-md px-3 py-1.5 w-full bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100" />
                        </div>
                    </div>
                    <div id="editPwdPreview" class="hidden rounded bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-700 p-2 text-xs text-emerald-800 dark:text-emerald-200">
                        🔑 Password login siswa: <strong id="editPwdPreviewText" class="font-mono"></strong>
                    </div>
                </div>
                <div class="flex gap-2 mt-4">
                    <button type="submit" class="px-3 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">Simpan</button>
                    <button type="button" onclick="closeEditModal()" class="px-3 py-2 bg-gray-300 dark:bg-slate-600 text-slate-700 dark:text-slate-300 rounded hover:bg-gray-400 dark:hover:bg-slate-500">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// ──────────────────────────────────────────
// Password preview helper
// ──────────────────────────────────────────
function calcPwd(tglLahir, masuk, lulus) {
    if (!tglLahir || !masuk || !lulus) return '';
    var d = new Date(tglLahir);
    if (isNaN(d)) return '';
    var dd = String(d.getDate()).padStart(2, '0');
    var mm = String(d.getMonth() + 1).padStart(2, '0');
    var yy_masuk = String(masuk).slice(-2);
    var yy_lulus = String(lulus).slice(-2);
    return dd + mm + yy_masuk + yy_lulus;
}

// ──────────────────────────────────────────
// Edit modal: password preview
// ──────────────────────────────────────────
function updatePwdPreview() {
    var tgl   = document.getElementById('editTanggalLahir').value;
    var masuk = document.getElementById('editTahunMasuk').value;
    var lulus = document.getElementById('editTahunLulus').value;
    var pwd   = calcPwd(tgl, masuk, lulus);
    var box   = document.getElementById('editPwdPreview');
    var txt   = document.getElementById('editPwdPreviewText');
    if (pwd) {
        txt.textContent = pwd;
        box.classList.remove('hidden');
    } else {
        box.classList.add('hidden');
    }
}

function editStudent(student) {
    document.getElementById('editId').value = student.id;
    document.getElementById('editName').value = student.name;
    document.getElementById('editNis').value  = student.nis  || '';
    document.getElementById('editNisn').value = student.nisn || '';
    document.getElementById('editClass').value = student.class_id || '';
    document.getElementById('editTanggalLahir').value = student.birth_date || '';
    document.getElementById('editTahunMasuk').value = student.tahun_masuk || '';
    document.getElementById('editTahunLulus').value = student.tahun_lulus || '';
    // gender radios
    document.getElementById('editGenderL').checked = (student.gender === 'L');
    document.getElementById('editGenderP').checked = (student.gender === 'P');
    updatePwdPreview();
    document.getElementById('editModal').classList.remove('hidden');
    document.getElementById('editModal').scrollTop = 0;
}

function closeEditModal() {
    document.getElementById('editModal').classList.add('hidden');
}

['editTanggalLahir', 'editTahunMasuk', 'editTahunLulus'].forEach(function(id) {
    var el = document.getElementById(id);
    if (el) el.addEventListener('input', updatePwdPreview);
});

// ──────────────────────────────────────────
// Add form: password preview
// ──────────────────────────────────────────
function updateAddPwdPreview() {
    var tgl   = document.getElementById('addTanggalLahir').value;
    var masuk = document.getElementById('addTahunMasuk').value;
    var lulus = document.getElementById('addTahunLulus').value;
    var pwd   = calcPwd(tgl, masuk, lulus);
    var box   = document.getElementById('addPwdBox');
    var txt   = document.getElementById('addPwdText');
    if (pwd && box && txt) {
        txt.textContent = pwd;
        box.classList.remove('hidden');
    } else if (box) {
        box.classList.add('hidden');
    }
}

['addTanggalLahir', 'addTahunMasuk', 'addTahunLulus'].forEach(function(id) {
    var el = document.getElementById(id);
    if (el) el.addEventListener('input', updateAddPwdPreview);
});

// ──────────────────────────────────────────
// NIS auto-generate via AJAX
// ──────────────────────────────────────────
function refreshNIS() {
    var yearEl = document.getElementById('addTahunMasuk');
    var year   = yearEl ? yearEl.value : '';
    if (!year) year = new Date().getFullYear();

    var formData = new FormData();
    formData.append('action', 'gen_nis');
    formData.append('year', year);
    // include CSRF token
    var csrfEl = document.querySelector('#formTambahSiswa input[name="csrf_token"]');
    if (csrfEl) formData.append('csrf_token', csrfEl.value);

    fetch(window.location.href, { method: 'POST', body: formData })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.nis) {
                document.getElementById('addNis').value = data.nis;
            }
        })
        .catch(function() { /* silently fail */ });
}

// ──────────────────────────────────────────
// NISN auto-generate (client-side random)
// ──────────────────────────────────────────
function refreshNISN() {
    var r = '0' + String(Math.floor(Math.random() * 9000000000) + 1000000000);
    document.getElementById('addNisn').value = r.substring(0, 10);
}

// Auto-trigger NIS generation when Tahun Masuk changes
var addTahunMasukEl = document.getElementById('addTahunMasuk');
if (addTahunMasukEl) {
    addTahunMasukEl.addEventListener('change', function() {
        var nisEl = document.getElementById('addNis');
        // Only auto-refresh if currently empty or matches old pattern
        if (nisEl && nisEl.value === '') {
            refreshNIS();
        }
    });
}

// On page load, pre-fill NIS suggestion
window.addEventListener('DOMContentLoaded', function() {
    var nisEl = document.getElementById('addNis');
    if (nisEl && nisEl.value === '') {
        refreshNIS();
    }
    var nisnEl = document.getElementById('addNisn');
    if (nisnEl && nisnEl.value === '') {
        refreshNISN();
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
