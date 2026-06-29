<?php
require __DIR__ . '/../../config/config.php';
requireRole(['kepala_sekolah', 'admin']);
require_once __DIR__ . '/../../config/academic.php';

$title = 'Approval Rapor';

$selectedGrade = $_REQUEST['grade'] ?? '';
$selectedClass = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;

if (in_array($selectedGrade, ['VII', 'VIII', 'IX'], true)) {
    $classesStmt = $pdo->prepare('SELECT id, name FROM kelas WHERE name LIKE ? ORDER BY name');
    $classesStmt->execute([$selectedGrade . '%']);
    $classes = $classesStmt->fetchAll();
} else {
    $classes = $pdo->query('SELECT id, name FROM kelas ORDER BY name')->fetchAll();
}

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
    requireActiveAcademicPeriod($pdo, route('pages/kepsek/dashboard.php'));
}
$viewYearId = $period['year_id'];
$viewSemId = $period['sem_id'];

$message = '';
$error = '';

// Helper to preserve filters during redirects
$redirectQs = http_build_query(array_merge([
    'view_year' => $viewYearId,
    'view_sem' => $viewSemId,
], $selectedGrade !== '' ? ['grade' => $selectedGrade] : []));

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        CSRFProtection::requireVerification();
        $action = $_POST['action'] ?? '';
        $classId = (int)($_POST['class_id'] ?? 0);

        if ($action === 'approve') {
            $studentId = (int)($_POST['student_id'] ?? 0);
            $stmt = $pdo->prepare('
                UPDATE ringkasan_raport 
                SET status = "approved" 
                WHERE student_id = ? AND academic_year_id = ? AND semester_id = ?
            ');
            $stmt->execute([$studentId, $viewYearId, $viewSemId]);
            $_SESSION['flash_success'] = 'Rapor siswa berhasil disetujui.';
            
            $qs = $redirectQs . '&class_id=' . $classId;
            header('Location: ' . route('pages/kepsek/approval.php?' . $qs));
            exit;
        }

        if ($action === 'reject') {
            $studentId = (int)($_POST['student_id'] ?? 0);
            $stmt = $pdo->prepare('
                UPDATE ringkasan_raport 
                SET status = "draft" 
                WHERE student_id = ? AND academic_year_id = ? AND semester_id = ?
            ');
            $stmt->execute([$studentId, $viewYearId, $viewSemId]);
            $_SESSION['flash_success'] = 'Rapor siswa ditolak dan dikembalikan ke Draft.';
            
            $qs = $redirectQs . '&class_id=' . $classId;
            header('Location: ' . route('pages/kepsek/approval.php?' . $qs));
            exit;
        }

        if ($action === 'publish') {
            $studentId = (int)($_POST['student_id'] ?? 0);
            $stmt = $pdo->prepare('
                UPDATE ringkasan_raport 
                SET status = "published" 
                WHERE student_id = ? AND academic_year_id = ? AND semester_id = ?
            ');
            $stmt->execute([$studentId, $viewYearId, $viewSemId]);
            $_SESSION['flash_success'] = 'Rapor siswa berhasil diterbitkan.';
            
            $qs = $redirectQs . '&class_id=' . $classId;
            header('Location: ' . route('pages/kepsek/approval.php?' . $qs));
            exit;
        }

        if ($action === 'approve_all') {
            $stmt = $pdo->prepare('
                UPDATE ringkasan_raport rs
                JOIN siswa s ON s.id = rs.student_id
                SET rs.status = "approved"
                WHERE s.class_id = ? AND rs.academic_year_id = ? AND rs.semester_id = ? AND rs.status = "submitted"
            ');
            $stmt->execute([$classId, $viewYearId, $viewSemId]);
            $_SESSION['flash_success'] = 'Semua rapor yang diajukan berhasil disetujui.';
            
            $qs = $redirectQs . '&class_id=' . $classId;
            header('Location: ' . route('pages/kepsek/approval.php?' . $qs));
            exit;
        }

        if ($action === 'publish_all') {
            $stmt = $pdo->prepare('
                UPDATE ringkasan_raport rs
                JOIN siswa s ON s.id = rs.student_id
                SET rs.status = "published"
                WHERE s.class_id = ? AND rs.academic_year_id = ? AND rs.semester_id = ? AND rs.status = "approved"
            ');
            $stmt->execute([$classId, $viewYearId, $viewSemId]);
            $_SESSION['flash_success'] = 'Semua rapor yang disetujui berhasil diterbitkan.';
            
            $qs = $redirectQs . '&class_id=' . $classId;
            header('Location: ' . route('pages/kepsek/approval.php?' . $qs));
            exit;
        }

    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// Fetch students and status
$students_data = [];
if ($selectedClass) {
    $stmt = $pdo->prepare('
        SELECT s.id, s.name, rs.status, rs.updated_at
        FROM siswa s
        LEFT JOIN ringkasan_raport rs ON rs.student_id = s.id 
            AND rs.academic_year_id = ? AND rs.semester_id = ?
        WHERE s.class_id = ?
        ORDER BY s.name
    ');
    $stmt->execute([$viewYearId, $viewSemId, $selectedClass]);
    $students_data = $stmt->fetchAll();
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
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Persetujuan & Penerbitan Rapor</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Verifikasi dan setujui rekap rapor siswa sebelum dicetak atau diterbitkan.</p>
        </div>
    </div>

    <?php if ($error): ?>
    <div class="bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 text-red-800 dark:text-red-300 px-4 py-3 rounded-lg text-sm"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if ($message): ?>
    <div class="bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800 text-green-800 dark:text-green-300 px-4 py-3 rounded-lg text-sm"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <?php if (!$period['is_active_period']): ?>
    <div class="bg-amber-50 dark:bg-amber-900/30 border border-amber-200 dark:border-amber-800 text-amber-900 dark:text-amber-300 px-4 py-3 rounded-lg text-sm">
        Menampilkan periode <strong><?php echo htmlspecialchars($period['year_name'] . ' — ' . $period['sem_name']); ?></strong> (bukan periode aktif). Aksi approval ditujukan ke periode ini.
    </div>
    <?php endif; ?>

    <!-- Filter Form -->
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
                <option value="<?php echo (int)$c['id']; ?>" <?php echo $selectedClass===$c['id']?'selected':''; ?>><?php echo htmlspecialchars($c['name']); ?></option>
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

    <?php if ($selectedClass): ?>
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-850/50 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <h3 class="font-bold text-slate-800 dark:text-white text-base">Persetujuan Rapor Kelas</h3>
            <div class="flex flex-wrap gap-2">
                <form method="post" class="inline" onsubmit="return confirm('Setujui semua rapor yang berstatus SUBMITTED di kelas ini?')">
                    <?php echo CSRFProtection::tokenField(); ?>
                    <input type="hidden" name="action" value="approve_all" />
                    <input type="hidden" name="class_id" value="<?php echo $selectedClass; ?>" />
                    <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />
                    <button type="submit" class="rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold px-3 py-2 transition-colors shadow-sm">
                        Setujui Semua yang Diajukan
                    </button>
                </form>
                <form method="post" class="inline" onsubmit="return confirm('Terbitkan semua rapor yang berstatus APPROVED di kelas ini?')">
                    <?php echo CSRFProtection::tokenField(); ?>
                    <input type="hidden" name="action" value="publish_all" />
                    <input type="hidden" name="class_id" value="<?php echo $selectedClass; ?>" />
                    <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />
                    <button type="submit" class="rounded-lg bg-purple-600 hover:bg-purple-700 text-white text-xs font-semibold px-3 py-2 transition-colors shadow-sm">
                        Terbitkan Semua yang Disetujui
                    </button>
                </form>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 uppercase tracking-wider text-xs font-semibold bg-slate-50/50 dark:bg-slate-850/20">
                        <th class="px-4 py-3">Nama Siswa</th>
                        <th class="px-4 py-3 text-center">Status Rapor</th>
                        <th class="px-4 py-3">Terakhir Diperbarui</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-850">
                    <?php if (empty($students_data)): ?>
                    <tr>
                        <td colspan="4" class="px-4 py-8 text-center text-slate-500">Tidak ada data siswa di kelas ini.</td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($students_data as $s): 
                        $status = $s['status'] ?: 'draft';
                    ?>
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-850/50">
                        <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">
                            <?php echo htmlspecialchars($s['name']); ?>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border <?php 
                                echo match($status) {
                                    'draft' => 'bg-slate-100 text-slate-800 border-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:border-slate-700',
                                    'submitted' => 'bg-blue-100 text-blue-800 border-blue-200 dark:bg-blue-900/30 dark:text-blue-300 dark:border-blue-800',
                                    'verified' => 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800',
                                    'approved' => 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800',
                                    'published' => 'bg-purple-100 text-purple-800 border-purple-200 dark:bg-purple-900/30 dark:text-purple-300 dark:border-purple-800',
                                    default => 'bg-slate-100 text-slate-800 border-slate-200'
                                };
                            ?>">
                                <?php echo strtoupper($status); ?>
                            </span>
                        </td>
                        <td class="px-4 py-3 text-slate-500 dark:text-slate-400">
                            <?php echo $s['updated_at'] ? date('d/m/Y H:i', strtotime($s['updated_at'])) : '-'; ?>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                <!-- Preview Raport Form (Downloads PDF) -->
                                <form method="post" action="<?php echo route('pages/admin/generate_raport.php'); ?>" target="_blank" class="inline">
                                    <?php echo CSRFProtection::tokenField(); ?>
                                    <input type="hidden" name="action" value="generate_pdf" />
                                    <input type="hidden" name="student_id" value="<?php echo $s['id']; ?>" />
                                    <button type="submit" class="rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold px-2.5 py-1.5 border border-slate-200 dark:border-slate-700 transition-colors">
                                        Preview PDF
                                    </button>
                                </form>

                                <?php if ($status === 'submitted'): ?>
                                <form method="post" class="inline">
                                    <?php echo CSRFProtection::tokenField(); ?>
                                    <input type="hidden" name="action" value="approve" />
                                    <input type="hidden" name="student_id" value="<?php echo $s['id']; ?>" />
                                    <input type="hidden" name="class_id" value="<?php echo $selectedClass; ?>" />
                                    <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />
                                    <button type="submit" class="rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold px-2.5 py-1.5 transition-colors">
                                        Setujui
                                    </button>
                                </form>
                                <form method="post" class="inline" onsubmit="return confirm('Tolak rapor ini dan kembalikan ke Draft untuk direvisi?')">
                                    <?php echo CSRFProtection::tokenField(); ?>
                                    <input type="hidden" name="action" value="reject" />
                                    <input type="hidden" name="student_id" value="<?php echo $s['id']; ?>" />
                                    <input type="hidden" name="class_id" value="<?php echo $selectedClass; ?>" />
                                    <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />
                                    <button type="submit" class="rounded-lg bg-red-50 hover:bg-red-100 text-red-600 dark:bg-red-950/20 dark:hover:bg-red-950/50 text-xs font-semibold px-2.5 py-1.5 transition-colors">
                                        Tolak
                                    </button>
                                </form>
                                <?php endif; ?>

                                <?php if ($status === 'approved'): ?>
                                <form method="post" class="inline">
                                    <?php echo CSRFProtection::tokenField(); ?>
                                    <input type="hidden" name="action" value="publish" />
                                    <input type="hidden" name="student_id" value="<?php echo $s['id']; ?>" />
                                    <input type="hidden" name="class_id" value="<?php echo $selectedClass; ?>" />
                                    <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />
                                    <button type="submit" class="rounded-lg bg-purple-600 hover:bg-purple-700 text-white text-xs font-semibold px-2.5 py-1.5 transition-colors">
                                        Terbitkan
                                    </button>
                                </form>
                                <form method="post" class="inline" onsubmit="return confirm('Kembalikan status rapor ini ke Draft?')">
                                    <?php echo CSRFProtection::tokenField(); ?>
                                    <input type="hidden" name="action" value="reject" />
                                    <input type="hidden" name="student_id" value="<?php echo $s['id']; ?>" />
                                    <input type="hidden" name="class_id" value="<?php echo $selectedClass; ?>" />
                                    <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />
                                    <button type="submit" class="rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold px-2.5 py-1.5 border border-slate-200 dark:border-slate-700 transition-colors">
                                        Revisi
                                    </button>
                                </form>
                                <?php endif; ?>

                                <?php if ($status === 'published'): ?>
                                <span class="text-xs text-purple-600 font-semibold px-2 py-1 bg-purple-50 dark:bg-purple-950/20 rounded">Diterbitkan</span>
                                <form method="post" class="inline" onsubmit="return confirm('Batalkan penerbitan rapor ini dan kembalikan ke Draft?')">
                                    <?php echo CSRFProtection::tokenField(); ?>
                                    <input type="hidden" name="action" value="reject" />
                                    <input type="hidden" name="student_id" value="<?php echo $s['id']; ?>" />
                                    <input type="hidden" name="class_id" value="<?php echo $selectedClass; ?>" />
                                    <input type="hidden" name="grade" value="<?php echo htmlspecialchars($selectedGrade); ?>" />
                                    <button type="submit" class="rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold px-2.5 py-1.5 border border-slate-200 dark:border-slate-700 transition-colors">
                                        Tarik Rapor
                                    </button>
                                </form>
                                <?php endif; ?>

                                <?php if ($status === 'draft'): ?>
                                <span class="text-xs text-slate-400 font-medium px-2 py-1 bg-slate-50 dark:bg-slate-800/40 rounded">Belum diajukan</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
