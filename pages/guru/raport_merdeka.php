<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin', 'guru', 'kepala_sekolah']);
require_once __DIR__ . '/../../config/academic.php';
require_once __DIR__ . '/../../config/raport_merdeka.php';
require_once __DIR__ . '/../../templates/student_picker.php';

use App\Services\StudentService;

$title = t('merdeka_raport_input');
$message = '';
$error = '';
$role = $_SESSION['user']['role'];
$userId = (int) $_SESSION['user']['id'];
$roleRedirect = in_array($role, ['admin', 'kepala_sekolah'], true)
    ? route('pages/admin/academic.php')
    : route('pages/guru/dashboard.php');
$period = requireActiveAcademicPeriod($pdo, $roleRedirect);
$activeYear = $period['year'];
$activeSem = $period['sem'];
$yearId = (int) $activeYear['id'];
$semId = (int) $activeSem['id'];

$studentService = new StudentService($pdo);
if ($role === 'guru') {
    $students = $studentService->listForTeacher($userId);
} else {
    $students = $studentService->listWithClassOrderedByName();
}

$studentId = (int) ($_GET['student_id'] ?? $_POST['student_id'] ?? 0);
$report = null;
$subjects = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        CSRFProtection::requireVerification();
        $studentId = (int) ($_POST['student_id'] ?? 0);
        if (!$studentId) {
            throw new InvalidArgumentException(t('student_required'));
        }

        $action = $_POST['action'] ?? '';
        if ($action === 'save') {
            RaportMerdeka::saveReportInput($pdo, $studentId, $yearId, $semId, $_POST);
            $message = t('merdeka_raport_saved');
        } elseif ($action === 'submit_raport') {
            $stmt = $pdo->prepare('
                INSERT INTO ringkasan_raport (student_id, academic_year_id, semester_id, status)
                VALUES (?, ?, ?, "submitted")
                ON DUPLICATE KEY UPDATE status = "submitted"
            ');
            $stmt->execute([$studentId, $yearId, $semId]);
            $message = 'Rapor berhasil disubmit untuk approval.';
        } elseif ($action === 'revert_draft') {
            $stmt = $pdo->prepare('UPDATE ringkasan_raport SET status = "draft" WHERE student_id = ? AND academic_year_id = ? AND semester_id = ?');
            $stmt->execute([$studentId, $yearId, $semId]);
            $message = 'Status rapor dikembalikan ke Draft.';
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$status = 'draft';
if ($studentId) {
    $report = RaportMerdeka::getReportData($pdo, $studentId, $yearId, $semId);
    $subjects = $report['subjects'];
    $status = $report['summary']['status'] ?? 'draft';
}

ob_start();
?>
<h1 class="text-xl font-semibold mb-2"><?php echo t('merdeka_raport_input'); ?></h1>
<p class="text-sm text-slate-600 mb-4"><?php echo t('merdeka_raport_input_desc'); ?></p>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-300 text-red-800 px-4 py-3 rounded mb-4"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>
<?php if ($message): ?>
<div class="bg-green-100 border border-green-300 text-green-800 px-4 py-3 rounded mb-4"><?php echo htmlspecialchars($message); ?></div>
<?php endif; ?>

<form method="get" id="studentFilterForm" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl p-4 mb-4">
    <?php echo renderStudentPicker($students, [
        'id' => 'merdekaStudentPicker',
        'selectedId' => $studentId,
        'autoSubmit' => true,
        'formId' => 'studentFilterForm',
        'required' => false,
    ]); ?>
    <p class="text-sm text-slate-600 dark:text-slate-400 mt-3">
        <strong><?php echo t('academic_year'); ?>:</strong> <?php echo htmlspecialchars($activeYear['name']); ?>
        — <strong><?php echo t('semester'); ?>:</strong> <?php echo t($activeSem['name']); ?>
    </p>
</form>

<?php if ($report): 
    $disabled = ($status !== 'draft') ? 'disabled' : '';
?>
<form method="post" class="space-y-4">
    <?php echo CSRFProtection::tokenField(); ?>
    <input type="hidden" name="action" value="save" />
    <input type="hidden" name="student_id" value="<?php echo $studentId; ?>" />

    <div class="bg-white border rounded-xl p-4 flex items-center justify-between">
        <div>
            <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Status Rapor:</span>
            <span class="ml-1.5 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border <?php 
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
        </div>
        <?php if ($status !== 'draft'): ?>
        <span class="text-xs text-slate-500 font-medium">🔒 Data terkunci untuk pengeditan</span>
        <?php endif; ?>
    </div>

    <div class="bg-white border rounded-xl p-4">
        <h2 class="font-semibold mb-3"><?php echo t('merdeka_section_attitude'); ?></h2>
        <div class="grid md:grid-cols-2 gap-4">
            <div class="space-y-2 border rounded-lg p-3">
                <label class="text-sm font-medium"><?php echo t('spiritual_attitude'); ?></label>
                <select name="spiritual_predicate" class="border rounded-md px-3 py-2 w-full" <?php echo $disabled; ?>>
                    <?php foreach (['SB', 'B', 'C', 'K'] as $p): ?>
                    <option value="<?php echo $p; ?>" <?php echo ($report['summary']['spiritual_predicate'] ?? '') === $p ? 'selected' : ''; ?>><?php echo $p; ?></option>
                    <?php endforeach; ?>
                </select>
                <textarea name="spiritual_description" rows="3" class="border rounded-md px-3 py-2 w-full text-sm" <?php echo $disabled; ?>><?php echo htmlspecialchars($report['summary']['spiritual_description'] ?? ''); ?></textarea>
            </div>
            <div class="space-y-2 border rounded-lg p-3">
                <label class="text-sm font-medium"><?php echo t('social_attitude'); ?></label>
                <select name="social_predicate" class="border rounded-md px-3 py-2 w-full" <?php echo $disabled; ?>>
                    <?php foreach (['SB', 'B', 'C', 'K'] as $p): ?>
                    <option value="<?php echo $p; ?>" <?php echo ($report['summary']['social_predicate'] ?? '') === $p ? 'selected' : ''; ?>><?php echo $p; ?></option>
                    <?php endforeach; ?>
                </select>
                <textarea name="social_description" rows="3" class="border rounded-md px-3 py-2 w-full text-sm" <?php echo $disabled; ?>><?php echo htmlspecialchars($report['summary']['social_description'] ?? ''); ?></textarea>
            </div>
        </div>
    </div>

    <div class="bg-white border rounded-xl p-4">
        <h2 class="font-semibold mb-3"><?php echo t('merdeka_section_achievements'); ?></h2>
        <div class="space-y-3">
            <?php foreach ($subjects as $sub): ?>
            <div class="border rounded-lg p-3">
                <div class="flex flex-wrap items-center gap-2 mb-2">
                    <span class="font-medium"><?php echo htmlspecialchars($sub['subject_name']); ?></span>
                    <span class="text-xs bg-slate-100 px-2 py-0.5 rounded">
                        <?php echo t('final_score'); ?>: <?php echo $sub['final_score'] !== null ? (int) $sub['final_score'] : '-'; ?>
                    </span>
                    <select name="achievements[<?php echo (int) $sub['subject_id']; ?>][predicate]" class="border rounded text-sm px-2 py-1" <?php echo $disabled; ?>>
                        <?php foreach (['A', 'B', 'C', 'D'] as $p): ?>
                        <option value="<?php echo $p; ?>" <?php echo $sub['predicate'] === $p ? 'selected' : ''; ?>><?php echo $p; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <textarea name="achievements[<?php echo (int) $sub['subject_id']; ?>][description]" rows="2" class="border rounded-md px-3 py-2 w-full text-sm" <?php echo $disabled; ?>><?php echo htmlspecialchars($sub['description']); ?></textarea>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="bg-white border rounded-xl p-4">
        <h2 class="font-semibold mb-3"><?php echo t('merdeka_section_extracurricular'); ?></h2>
        <div id="ekskul-list" class="space-y-3">
            <?php
            $ekskul = $report['extracurriculars'];
            if (empty($ekskul)) {
                $ekskul = [['activity_name' => '', 'description' => '']];
            }
            foreach ($ekskul as $i => $ex):
            ?>
            <div class="border rounded-lg p-3 ekskul-row">
                <input name="extracurriculars[<?php echo $i; ?>][name]" value="<?php echo htmlspecialchars($ex['activity_name']); ?>" placeholder="<?php echo t('activity_name'); ?>" class="border rounded-md px-3 py-2 w-full mb-2" <?php echo $disabled; ?> />
                <textarea name="extracurriculars[<?php echo $i; ?>][description]" rows="2" placeholder="<?php echo t('activity_description'); ?>" class="border rounded-md px-3 py-2 w-full text-sm" <?php echo $disabled; ?>><?php echo htmlspecialchars($ex['description']); ?></textarea>
            </div>
            <?php endforeach; ?>
        </div>
        <?php if ($status === 'draft'): ?>
        <button type="button" id="add-ekskul" class="mt-2 text-sm text-blue-600 hover:underline">+ <?php echo t('add_extracurricular'); ?></button>
        <?php endif; ?>
    </div>

    <div class="bg-white border rounded-xl p-4">
        <h2 class="font-semibold mb-3"><?php echo t('merdeka_section_notes'); ?></h2>
        <textarea name="homeroom_note" rows="4" class="border rounded-md px-3 py-2 w-full" <?php echo $disabled; ?>><?php echo htmlspecialchars($report['summary']['homeroom_note'] ?? ''); ?></textarea>
        <div class="grid sm:grid-cols-2 gap-3 mt-3">
            <div>
                <label class="text-sm"><?php echo t('height_cm'); ?></label>
                <input type="number" step="0.1" name="height_cm" value="<?php echo htmlspecialchars((string) ($report['summary']['height_cm'] ?? '')); ?>" class="border rounded-md px-3 py-2 w-full" <?php echo $disabled; ?> />
            </div>
            <div>
                <label class="text-sm"><?php echo t('weight_kg'); ?></label>
                <input type="number" step="0.1" name="weight_kg" value="<?php echo htmlspecialchars((string) ($report['summary']['weight_kg'] ?? '')); ?>" class="border rounded-md px-3 py-2 w-full" <?php echo $disabled; ?> />
            </div>
        </div>
    </div>

    <div class="flex flex-wrap gap-2">
        <?php if ($status === 'draft'): ?>
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">Simpan Draft</button>
            <button type="submit" name="action" value="submit_raport" class="px-4 py-2 bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 font-medium" onclick="return confirm('Apakah Anda yakin ingin mengajukan rapor ini untuk approval? Setelah diajukan, Anda tidak dapat mengubah data ini lagi.')">Ajukan Rapor</button>
        <?php else: ?>
            <?php if (in_array($role, ['admin', 'kepala_sekolah'], true)): ?>
                <button type="submit" name="action" value="revert_draft" class="px-4 py-2 bg-amber-600 text-white rounded-lg hover:bg-amber-700 font-medium">Kembalikan ke Draft</button>
            <?php endif; ?>
        <?php endif; ?>
        <a href="<?php echo route('pages/admin/generate_raport.php'); ?>" class="px-4 py-2 bg-slate-700 text-white rounded-lg hover:bg-slate-800 font-medium"><?php echo t('generate_pdf_raport'); ?></a>
    </div>
</form>

<script>
(function () {
    let idx = <?php echo count($ekskul); ?>;
    document.getElementById('add-ekskul')?.addEventListener('click', function () {
        const wrap = document.getElementById('ekskul-list');
        const row = document.createElement('div');
        row.className = 'border rounded-lg p-3 ekskul-row';
        row.innerHTML = `
            <input name="extracurriculars[${idx}][name]" placeholder="<?php echo t('activity_name'); ?>" class="border rounded-md px-3 py-2 w-full mb-2" />
            <textarea name="extracurriculars[${idx}][description]" rows="2" placeholder="<?php echo t('activity_description'); ?>" class="border rounded-md px-3 py-2 w-full text-sm"></textarea>
        `;
        wrap.appendChild(row);
        idx++;
    });
})();
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
