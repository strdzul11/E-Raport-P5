<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin', 'guru']);
require_once __DIR__ . '/../../config/academic.php';

$title = 'Input Nilai P5';

// Filters
$selectedGrade = isset($_POST['grade']) ? $_POST['grade'] : (isset($_GET['grade']) ? $_GET['grade'] : '');
$selectedClass = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$projectId = isset($_GET['project_id']) ? (int)$_GET['project_id'] : 0;

// Only classes where current teacher has an assignment OR is homeroom teacher, with fallback to all classes
if ($_SESSION['user']['role'] === 'guru') {
    $whereGrade = '';
    $params = [$_SESSION['user']['id'], $_SESSION['user']['id']];
    if (in_array($selectedGrade, ['VII', 'VIII', 'IX'], true)) {
        $whereGrade = 'AND c.name LIKE ?';
        $params[] = $selectedGrade . '%';
    }
    $classesStmt = $pdo->prepare("
        SELECT DISTINCT c.id, c.name 
        FROM kelas c 
        LEFT JOIN penugasan_guru ta ON ta.class_id = c.id AND ta.teacher_id = ?
        WHERE (c.homeroom_teacher_id = ? OR ta.teacher_id IS NOT NULL)
        $whereGrade
        ORDER BY c.name
    ");
    $classesStmt->execute($params);
    $classes = $classesStmt->fetchAll();
} else {
    // Admin can see classes
    if (in_array($selectedGrade, ['VII', 'VIII', 'IX'], true)) {
        $classesStmt = $pdo->prepare("SELECT id, name FROM kelas WHERE name LIKE ? ORDER BY name");
        $classesStmt->execute([$selectedGrade . '%']);
        $classes = $classesStmt->fetchAll();
    } else {
        $classes = $pdo->query('SELECT id, name FROM kelas ORDER BY name')->fetchAll();
    }
}

// Ensure selected class is valid in filtered classes, otherwise reset
$validClass = false;
foreach ($classes as $c) {
    if ((int)$c['id'] === $selectedClass) {
        $validClass = true;
        break;
    }
}
if (!$validClass) {
    $selectedClass = 0;
}

$period = resolveViewPeriod(
    $pdo,
    (int)($_REQUEST['view_year'] ?? 0),
    (int)($_REQUEST['view_sem'] ?? 0)
);
if (!$period) {
    requireActiveAcademicPeriod($pdo, route('pages/guru/dashboard.php'));
}
$viewYearId = $period['year_id'];
$viewSemId = $period['sem_id'];

$message = '';
$error = '';

$p5_themes = [
    'Gaya Hidup Berkelanjutan',
    'Kearifan Lokal',
    'Bhinneka Tunggal Ika',
    'Bangunlah Jiwa dan Raganya',
    'Suara Demokrasi',
    'Rekayasa dan Teknologi',
    'Kewirausahaan'
];

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        CSRFProtection::requireVerification();
        $action = $_POST['action'] ?? '';

        if ($action === 'save_project') {
            $classId = (int)($_POST['class_id'] ?? 0);
            $theme = trim($_POST['theme'] ?? '');
            $p_title = trim($_POST['title'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            $p_id = isset($_POST['id']) && $_POST['id'] !== '' ? (int)$_POST['id'] : null;

            if (!$classId || !$theme || !$p_title) {
                throw new Exception('Kelas, Tema, dan Judul Projek harus diisi.');
            }

            P5Service::saveProject($pdo, $viewYearId, $viewSemId, $classId, $theme, $p_title, $desc, $p_id);
            $_SESSION['flash_success'] = 'Projek P5 berhasil disimpan.';
            
            $qs = http_build_query([
                'class_id' => $classId,
                'view_year' => $viewYearId,
                'view_sem' => $viewSemId,
                'grade' => $selectedGrade,
            ]);
            header('Location: ' . route('pages/guru/p5_input.php?' . $qs));
            exit;
        }

        if ($action === 'delete_project') {
            $p_id = (int)($_POST['project_id'] ?? 0);
            $classId = (int)($_POST['class_id'] ?? 0);
            if ($p_id) {
                P5Service::deleteProject($pdo, $p_id);
                $_SESSION['flash_success'] = 'Projek P5 berhasil dihapus.';
            }
            $qs = http_build_query([
                'class_id' => $classId,
                'view_year' => $viewYearId,
                'view_sem' => $viewSemId,
                'grade' => $selectedGrade,
            ]);
            header('Location: ' . route('pages/guru/p5_input.php?' . $qs));
            exit;
        }

        if ($action === 'save_scores') {
            $p_id = (int)($_POST['project_id'] ?? 0);
            $classId = (int)($_POST['class_id'] ?? 0);
            $scores_input = $_POST['scores'] ?? [];

            if (!$p_id) {
                throw new Exception('Projek tidak valid.');
            }

            P5Service::saveProjectScores($pdo, $p_id, $scores_input);
            $_SESSION['flash_success'] = 'Nilai P5 berhasil disimpan.';

            $qs = http_build_query([
                'class_id' => $classId,
                'project_id' => $p_id,
                'view_year' => $viewYearId,
                'view_sem' => $viewSemId,
                'grade' => $selectedGrade,
            ]);
            header('Location: ' . route('pages/guru/p5_input.php?' . $qs));
            exit;
        }

    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// Fetch data for view
$projects = [];
$students = [];
$project = null;
$scores = [];

if ($selectedClass) {
    $projects = P5Service::getProjects($pdo, $viewYearId, $viewSemId, $selectedClass);
    
    // Fetch students
    $stmt = $pdo->prepare('SELECT id, name FROM siswa WHERE class_id = ? ORDER BY name');
    $stmt->execute([$selectedClass]);
    $students = $stmt->fetchAll();
}

if ($projectId) {
    $project = P5Service::getProject($pdo, $projectId);
    if ($project) {
        $scores = P5Service::getProjectScores($pdo, $projectId);
    }
}

$flash = consumeFlash();
if ($flash) {
    if ($flash['type'] === 'success') {
        $message = $flash['message'];
    } else {
        $error = $flash['message'];
    }
}

ob_start();
?>
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Input Nilai Projek (P5)</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Pengelolaan Projek Penguatan Profil Pelajar Pancasila per Kelas.</p>
        </div>
        <?php if ($projectId && $project): ?>
        <a href="<?php echo route('pages/guru/p5_input.php?class_id=' . $selectedClass . '&view_year=' . $viewYearId . '&view_sem=' . $viewSemId); ?>" class="rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-4 py-2 text-sm font-medium text-slate-700 dark:text-slate-300 shadow-sm hover:bg-slate-50 dark:hover:bg-slate-750 transition-colors">
            ← Kembali ke Daftar Projek
        </a>
        <?php endif; ?>
    </div>

    <?php if ($error): ?>
    <div class="bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 text-red-800 dark:text-red-300 px-4 py-3 rounded-lg text-sm"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if ($message): ?>
    <div class="bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800 text-green-800 dark:text-green-300 px-4 py-3 rounded-lg text-sm"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <?php if (!$period['is_active_period']): ?>
    <div class="bg-amber-50 dark:bg-amber-900/30 border border-amber-200 dark:border-amber-800 text-amber-900 dark:text-amber-300 px-4 py-3 rounded-lg text-sm">
        Menampilkan periode <strong><?php echo htmlspecialchars($period['year_name'] . ' — ' . $period['sem_name']); ?></strong> (bukan periode aktif). Projek dan nilai disimpan ke periode yang ditampilkan.
    </div>
    <?php endif; ?>

    <!-- Filter Form -->
    <?php if (!$projectId): ?>
    <form method="get" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm grid gap-4 sm:grid-cols-5 items-end">
        <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-2">Tingkat Kelas</label>
            <select name="grade" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white" onchange="this.form.submit()">
                <option value="">Semua Tingkat</option>
                <option value="VII" <?php echo $selectedGrade === 'VII' ? 'selected' : ''; ?>>Kelas VII</option>
                <option value="VIII" <?php echo $selectedGrade === 'VIII' ? 'selected' : ''; ?>>Kelas VIII</option>
                <option value="IX" <?php echo $selectedGrade === 'IX' ? 'selected' : ''; ?>>Kelas IX</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-2">Kelas</label>
            <select name="class_id" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white" onchange="this.form.submit()">
                <option value="">Pilih Kelas</option>
                <?php foreach ($classes as $c): ?>
                <option value="<?php echo (int)$c['id']; ?>" <?php echo $selectedClass===(int)$c['id']?'selected':''; ?>><?php echo htmlspecialchars($c['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-2">Tahun Ajaran</label>
            <?php $years = $pdo->query('SELECT id, name FROM tahun_akademik ORDER BY name DESC')->fetchAll(); ?>
            <select name="view_year" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white">
                <?php foreach ($years as $y): ?>
                <option value="<?php echo (int)$y['id']; ?>" <?php echo $viewYearId===(int)$y['id']?'selected':''; ?>><?php echo htmlspecialchars($y['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-2">Semester</label>
            <?php 
            $sems = [];
            if ($viewYearId) {
                $semsStmt = $pdo->prepare('SELECT id, name FROM semester WHERE academic_year_id=?');
                $semsStmt->execute([$viewYearId]);
                $sems = $semsStmt->fetchAll();
            }
            ?>
            <select name="view_sem" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white">
                <?php foreach ($sems as $sm): ?>
                <option value="<?php echo (int)$sm['id']; ?>" <?php echo $viewSemId===(int)$sm['id']?'selected':''; ?>><?php echo htmlspecialchars($sm['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <button class="rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-medium px-4 py-2 text-sm w-full transition-colors">Tampilkan</button>
        </div>
    </form>
    <?php endif; ?>

    <?php if ($selectedClass && !$projectId): ?>
    <div class="grid lg:grid-cols-3 gap-6">
        <!-- Add/Edit Project Form -->
        <div class="lg:col-span-1">
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm">
                <h2 class="font-bold text-lg mb-4 text-slate-800 dark:text-white" id="form-title">Tambah Projek P5 Baru</h2>
                <form method="post" id="project-form">
                    <?php echo CSRFProtection::tokenField(); ?>
                    <input type="hidden" name="action" value="save_project" />
                    <input type="hidden" name="class_id" value="<?php echo $selectedClass; ?>" />
                    <input type="hidden" name="view_year" value="<?php echo $viewYearId; ?>" />
                    <input type="hidden" name="view_sem" value="<?php echo $viewSemId; ?>" />
                    <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />
                    <input type="hidden" name="id" id="project-id" value="" />

                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Tema Projek</label>
                            <select name="theme" id="project-theme" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white" required>
                                <option value="">Pilih Tema</option>
                                <?php foreach ($p5_themes as $t): ?>
                                <option value="<?php echo htmlspecialchars($t); ?>"><?php echo htmlspecialchars($t); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Judul Projek</label>
                            <input type="text" name="title" id="project-title" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white" placeholder="Contoh: Projek Sampahku Tanggung Jawabku" required />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Deskripsi Projek (Opsional)</label>
                            <textarea name="description" id="project-desc" rows="4" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 rounded-lg px-3 py-2 w-full text-sm dark:text-white" placeholder="Penjelasan singkat mengenai projek..."></textarea>
                        </div>
                        <div class="flex gap-2">
                            <button type="submit" class="rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-medium px-4 py-2 text-sm w-full transition-colors">Simpan Projek</button>
                            <button type="button" id="cancel-edit" class="hidden rounded-lg bg-slate-200 hover:bg-slate-300 text-slate-800 font-medium px-4 py-2 text-sm transition-colors">Batal</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Projects List -->
        <div class="lg:col-span-2">
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-850/50">
                    <h3 class="font-bold text-slate-800 dark:text-white text-base">Daftar Projek P5 Semester Ini</h3>
                </div>
                <?php if (empty($projects)): ?>
                <div class="p-8 text-center text-slate-500 dark:text-slate-400">
                    <p class="mb-2">Belum ada projek P5 terdaftar untuk kelas ini.</p>
                    <p class="text-xs">Silakan tambahkan projek baru menggunakan form di sebelah kiri.</p>
                </div>
                <?php else: ?>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    <?php foreach ($projects as $proj): ?>
                    <div class="p-4 flex flex-col md:flex-row md:items-start justify-between gap-4">
                        <div class="space-y-1">
                            <span class="inline-block text-xs bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 px-2 py-0.5 rounded-full font-semibold"><?php echo htmlspecialchars($proj['theme']); ?></span>
                            <h4 class="font-bold text-slate-900 dark:text-white text-base"><?php echo htmlspecialchars($proj['title']); ?></h4>
                            <p class="text-sm text-slate-600 dark:text-slate-400"><?php echo htmlspecialchars($proj['description'] ?: 'Tidak ada deskripsi.'); ?></p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <a href="<?php echo route('pages/guru/p5_input.php?class_id=' . $selectedClass . '&project_id=' . $proj['id'] . '&view_year=' . $viewYearId . '&view_sem=' . $viewSemId); ?>" class="rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-medium px-3 py-1.5 text-xs transition-colors shadow-sm">
                                Input Nilai
                            </a>
                            <button type="button" class="edit-proj-btn rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-medium px-3 py-1.5 text-xs transition-colors border border-slate-200 dark:border-slate-700" 
                                    data-id="<?php echo $proj['id']; ?>"
                                    data-theme="<?php echo htmlspecialchars($proj['theme']); ?>"
                                    data-title="<?php echo htmlspecialchars($proj['title']); ?>"
                                    data-desc="<?php echo htmlspecialchars($proj['description']); ?>">
                                Edit
                            </button>
                            <form method="post" data-confirm="Apakah Anda yakin ingin menghapus projek ini dan semua nilai terkait?" class="inline">
                                <?php echo CSRFProtection::tokenField(); ?>
                                <input type="hidden" name="action" value="delete_project" />
                                <input type="hidden" name="project_id" value="<?php echo $proj['id']; ?>" />
                                <input type="hidden" name="class_id" value="<?php echo $selectedClass; ?>" />
                                <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />
                                <button type="submit" class="rounded-lg bg-red-50 hover:bg-red-100 text-red-600 dark:bg-red-950/20 dark:hover:bg-red-950/50 font-medium px-3 py-1.5 text-xs transition-colors">
                                    Hapus
                                </button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
    (function () {
        const formTitle = document.getElementById('form-title');
        const form = document.getElementById('project-form');
        const projIdInput = document.getElementById('project-id');
        const projTheme = document.getElementById('project-theme');
        const projTitle = document.getElementById('project-title');
        const projDesc = document.getElementById('project-desc');
        const cancelBtn = document.getElementById('cancel-edit');

        document.querySelectorAll('.edit-proj-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const theme = this.getAttribute('data-theme');
                const title = this.getAttribute('data-title');
                const desc = this.getAttribute('data-desc');

                formTitle.textContent = 'Edit Projek P5';
                projIdInput.value = id;
                projTheme.value = theme;
                projTitle.value = title;
                projDesc.value = desc;
                cancelBtn.classList.remove('hidden');
                
                // Scroll to form
                form.scrollIntoView({ behavior: 'smooth' });
            });
        });

        cancelBtn.addEventListener('click', function () {
            formTitle.textContent = 'Tambah Projek P5 Baru';
            projIdInput.value = '';
            form.reset();
            cancelBtn.classList.add('hidden');
        });
    })();
    </script>
    <?php endif; ?>

    <!-- P5 Scores Form -->
    <?php if ($projectId && $project && $students): ?>
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-850/50 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <span class="inline-block text-xs bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 px-2 py-0.5 rounded-full font-semibold mb-1"><?php echo htmlspecialchars($project['theme']); ?></span>
                <h3 class="font-bold text-slate-900 dark:text-white text-lg"><?php echo htmlspecialchars($project['title']); ?></h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1"><?php echo htmlspecialchars($project['description']); ?></p>
            </div>
            <div class="text-right">
                <span class="text-sm font-semibold text-slate-700 dark:text-slate-300">Kelas: <?php echo htmlspecialchars($classes[array_search($selectedClass, array_column($classes, 'id'))]['name'] ?? ''); ?></span>
            </div>
        </div>

        <form method="post" class="p-4">
            <?php echo CSRFProtection::tokenField(); ?>
            <input type="hidden" name="action" value="save_scores" />
            <input type="hidden" name="project_id" value="<?php echo $projectId; ?>" />
            <input type="hidden" name="class_id" value="<?php echo $selectedClass; ?>" />
            <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />
            
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 uppercase tracking-wider text-xs font-semibold">
                            <th class="px-4 py-3 min-w-[200px]">Nama Siswa</th>
                            <?php foreach (P5Service::getDimensions() as $key => $dim): ?>
                            <th class="px-2 py-3 text-center min-w-[150px]">
                                <span class="block truncate max-w-[180px] cursor-help" title="<?php echo htmlspecialchars($dim['id']); ?>">
                                    <?php echo htmlspecialchars($dim['id']); ?>
                                </span>
                            </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-850">
                        <?php foreach ($students as $s): $sid = (int)$s['id']; ?>
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-850/50">
                            <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">
                                <?php echo htmlspecialchars($s['name']); ?>
                            </td>
                            <?php foreach (P5Service::getDimensions() as $dimKey => $dim): 
                                $studentScore = $scores[$sid][$dimKey] ?? ['score' => '', 'description' => ''];
                            ?>
                            <td class="px-2 py-3">
                                <div class="space-y-1.5">
                                    <select name="scores[<?php echo $sid; ?>][<?php echo $dimKey; ?>][score]" class="border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-850 rounded-lg px-2 py-1 text-xs w-full text-slate-800 dark:text-white">
                                        <option value="">- Tanpa Nilai -</option>
                                        <?php foreach (P5Service::getPredicates() as $pKey => $pVal): ?>
                                        <option value="<?php echo $pKey; ?>" <?php echo $studentScore['score'] === $pKey ? 'selected' : ''; ?>><?php echo $pKey; ?> (<?php echo htmlspecialchars($pVal['name']); ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="scores[<?php echo $sid; ?>][<?php echo $dimKey; ?>][description]" value="<?php echo htmlspecialchars($studentScore['description']); ?>" placeholder="Catatan/deskripsi capain..." class="border border-slate-100 dark:border-slate-800 bg-white dark:bg-slate-850 rounded px-2 py-0.5 text-[10px] w-full text-slate-700 dark:text-slate-300" />
                                </div>
                            </td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="mt-6 flex items-center justify-between border-t border-slate-200 dark:border-slate-800 pt-4">
                <span class="text-xs text-slate-500 dark:text-slate-400">
                    * Keterangan Predikat: BB = Belum Berkembang, MB = Mulai Berkembang, BSH = Berkembang Sesuai Harapan, SB = Sangat Berkembang
                </span>
                <button type="submit" class="rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-medium px-5 py-2 text-sm shadow transition-colors">
                    Simpan Nilai Projek
                </button>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
