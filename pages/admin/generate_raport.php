<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin', 'kepala_sekolah', 'guru']);
require_once __DIR__ . '/../../config/pdf_generator.php';
require_once __DIR__ . '/../../config/academic.php';
require_once __DIR__ . '/../../templates/student_picker.php';

use App\Services\ClassService;
use App\Services\StudentService;

$title = t('generate_raport');
$message = '';
$error = '';

$period = requireActiveAcademicPeriod($pdo, route('pages/admin/academic.php'));
$activeYear = $period['year'];
$activeSem = $period['sem'];

$studentService = new StudentService($pdo);
$classService = new ClassService($pdo);
$students = $studentService->listWithClassOrderedByName();
$classes = $classService->listWithStudentCounts();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        CSRFProtection::requireVerification();
        
        $action = $_POST['action'] ?? '';
        
        if ($action === 'generate_pdf') {
            $student_id = (int)($_POST['student_id'] ?? 0);
            
            if (!$student_id) {
                throw new InvalidArgumentException(t('student_required'));
            }
            
            $generator = new PDFRaportGenerator($pdo, $student_id, $activeYear['id'], $activeSem['id']);
            streamDownloadFile($generator->generatePDF());

        } elseif ($action === 'generate_pdf_class') {
            $class_id = (int)($_POST['class_id'] ?? 0);

            if (!$class_id) {
                throw new InvalidArgumentException(t('class_required'));
            }

            streamDownloadFile(PDFRaportGenerator::generateClassPDF(
                $pdo,
                $class_id,
                (int) $activeYear['id'],
                (int) $activeSem['id']
            ));

        } elseif ($action === 'generate_zip_class') {
            $class_id = (int)($_POST['class_id'] ?? 0);

            if (!$class_id) {
                throw new InvalidArgumentException(t('class_required'));
            }

            streamDownloadFile(PDFRaportGenerator::generateClassZip(
                $pdo,
                $class_id,
                (int) $activeYear['id'],
                (int) $activeSem['id']
            ), 'application/zip');
            
        } elseif ($action === 'export_students') {
            $exporter = new DataExporter($pdo);
            $filepath = $exporter->exportStudentsToCSV();
            
            $filename = basename($filepath);
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($filepath));
            
            readfile($filepath);
            exit;
            
        } elseif ($action === 'export_grades') {
            $exporter = new DataExporter($pdo);
            $filepath = $exporter->exportGradesToCSV($activeYear['id'], $activeSem['id']);
            
            $filename = basename($filepath);
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($filepath));
            
            readfile($filepath);
            exit;
            
        } elseif ($action === 'export_attendance') {
            $exporter = new DataExporter($pdo);
            $filepath = $exporter->exportAttendanceToCSV($activeYear['id'], $activeSem['id']);
            
            $filename = basename($filepath);
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($filepath));
            
            readfile($filepath);
            exit;
        }
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

ob_start();
?>

<h1 class="text-xl font-semibold mb-4"><?php echo t('generate_raport'); ?></h1>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <?php echo htmlspecialchars($error); ?>
</div>
<?php endif; ?>

<?php if ($message): ?>
<div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
    <?php echo htmlspecialchars($message); ?>
</div>
<?php endif; ?>

<div class="grid lg:grid-cols-2 gap-6">
    <!-- PDF Raport Generation -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-visible">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 font-semibold text-slate-800 dark:text-slate-100"><?php echo t('pdf_raport_generation'); ?></div>
        <div class="p-4 overflow-visible">
            <div class="flex flex-wrap gap-2 mb-4 p-1 bg-slate-100 dark:bg-slate-900/60 rounded-lg border border-slate-200 dark:border-slate-700">
                <button type="button" data-gen-mode="student" class="gen-mode-btn flex-1 min-w-[120px] px-3 py-2 rounded-md text-sm font-medium transition-colors bg-white dark:bg-slate-800 text-cyan-700 dark:text-cyan-300 shadow-sm">
                    <?php echo t('per_student'); ?>
                </button>
                <button type="button" data-gen-mode="class" class="gen-mode-btn flex-1 min-w-[120px] px-3 py-2 rounded-md text-sm font-medium transition-colors text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-200">
                    <?php echo t('per_class'); ?>
                </button>
            </div>

            <form method="post" id="pdfRaportForm" class="space-y-4 overflow-visible">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" id="pdfRaportAction" value="generate_pdf">

                <div id="studentGeneratePanel">
                    <?php echo renderStudentPicker($students, [
                        'id' => 'pdfStudentPicker',
                        'showClassFilter' => true,
                        'required' => true,
                        'autoSubmit' => false,
                    ]); ?>
                </div>

                <div id="classGeneratePanel" class="hidden space-y-3">
                    <div>
                        <label for="classSelect" class="text-sm font-medium text-slate-700 dark:text-slate-300 block mb-1.5"><?php echo t('select_class'); ?></label>
                        <select name="class_id" id="classSelect" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 px-3 py-2.5 text-sm bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-cyan-500/40 focus:border-cyan-500">
                            <option value=""><?php echo t('choose_class'); ?></option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo (int) $class['id']; ?>" data-count="<?php echo (int) $class['student_count']; ?>">
                                <?php echo htmlspecialchars($class['name']); ?> (<?php echo t('students_in_class', ['count' => (int) $class['student_count']]); ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <p id="classStudentHint" class="text-xs text-slate-500 dark:text-slate-400 mt-1.5 hidden"></p>
                    </div>
                    <p class="text-sm text-slate-600 dark:text-slate-400 rounded-lg bg-cyan-50 dark:bg-cyan-950/30 px-3 py-2 border border-cyan-100 dark:border-cyan-900/50">
                        <?php echo t('pdf_class_instruction'); ?>
                    </p>
                </div>
                
                <div class="text-sm text-slate-600 dark:text-slate-400 space-y-0.5 rounded-lg bg-slate-50 dark:bg-slate-900/50 px-3 py-2.5 border border-slate-100 dark:border-slate-700">
                    <p><strong class="text-slate-700 dark:text-slate-300"><?php echo t('academic_year'); ?>:</strong> <?php echo htmlspecialchars($activeYear['name']); ?></p>
                    <p><strong class="text-slate-700 dark:text-slate-300"><?php echo t('semester'); ?>:</strong> <?php echo t($activeSem['name']); ?></p>
                </div>
                
                <div id="studentSubmitWrap">
                    <button type="submit" class="w-full px-4 py-2.5 bg-gradient-to-r from-blue-600 to-cyan-600 text-white rounded-lg hover:from-blue-700 hover:to-cyan-700 font-medium shadow-sm transition-colors">
                        <?php echo t('generate_pdf_raport'); ?>
                    </button>
                </div>

                <div id="classSubmitWrap" class="hidden grid gap-2 sm:grid-cols-2">
                    <button type="submit" formaction="" onclick="document.getElementById('pdfRaportAction').value='generate_pdf_class';" class="w-full px-4 py-2.5 bg-gradient-to-r from-blue-600 to-cyan-600 text-white rounded-lg hover:from-blue-700 hover:to-cyan-700 font-medium shadow-sm transition-colors">
                        <?php echo t('generate_pdf_class'); ?>
                    </button>
                    <button type="submit" formaction="" onclick="document.getElementById('pdfRaportAction').value='generate_zip_class';" class="w-full px-4 py-2.5 bg-gradient-to-r from-indigo-600 to-violet-600 text-white rounded-lg hover:from-indigo-700 hover:to-violet-700 font-medium shadow-sm transition-colors">
                        <?php echo t('generate_zip_class'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Data Export -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 font-semibold text-slate-800 dark:text-slate-100"><?php echo t('data_export'); ?></div>
        <div class="p-4">
            <div class="space-y-4">
                <div>
                    <h3 class="font-medium text-slate-800 dark:text-slate-100 mb-2"><?php echo t('export_options'); ?></h3>
                    <p class="text-sm text-slate-600 dark:text-slate-400 mb-3"><?php echo t('export_description'); ?></p>
                </div>
                
                <div class="grid gap-3">
                    <!-- Export Students -->
                    <form method="post" class="inline">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="export_students">
                        <button type="submit" class="w-full px-3 py-2.5 bg-green-600 text-white rounded-lg hover:bg-green-700 font-medium transition-colors">
                            <?php echo t('export_students_csv'); ?>
                        </button>
                    </form>
                    
                    <!-- Export Grades -->
                    <form method="post" class="inline">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="export_grades">
                        <button type="submit" class="w-full px-3 py-2.5 bg-amber-500 text-white rounded-lg hover:bg-amber-600 font-medium transition-colors">
                            <?php echo t('export_grades_csv'); ?>
                        </button>
                    </form>
                    
                    <!-- Export Attendance -->
                    <form method="post" class="inline">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="export_attendance">
                        <button type="submit" class="w-full px-3 py-2.5 bg-purple-600 text-white rounded-lg hover:bg-purple-700 font-medium transition-colors">
                            <?php echo t('export_attendance_csv'); ?>
                        </button>
                    </form>
                </div>
                
                <div class="text-sm text-slate-600 dark:text-slate-400 rounded-lg bg-slate-50 dark:bg-slate-900/50 px-3 py-2.5 border border-slate-100 dark:border-slate-700">
                    <p><strong class="text-slate-700 dark:text-slate-300"><?php echo t('current_period'); ?>:</strong></p>
                    <p><?php echo htmlspecialchars($activeYear['name']); ?> - <?php echo t($activeSem['name']); ?></p>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="mt-4">
    <a href="<?php echo route('pages/guru/raport_merdeka.php'); ?>" class="inline-flex px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 text-sm">
        <?php echo t('merdeka_raport_input'); ?> →
    </a>
</div>

<!-- Instructions -->
<div class="mt-6 bg-gradient-to-br from-cyan-50 to-blue-50 dark:from-cyan-950/40 dark:to-blue-950/30 border border-cyan-200 dark:border-cyan-800/50 rounded-xl p-4">
    <h3 class="font-medium text-cyan-900 dark:text-cyan-200 mb-2"><?php echo t('instructions'); ?></h3>
    <ul class="text-sm text-cyan-800 dark:text-cyan-300/90 space-y-1">
        <li>• <?php echo t('pdf_instruction_1'); ?></li>
        <li>• <?php echo t('pdf_instruction_2'); ?></li>
        <li>• <?php echo t('pdf_class_instruction'); ?></li>
        <li>• <?php echo t('csv_instruction_1'); ?></li>
        <li>• <?php echo t('csv_instruction_2'); ?></li>
    </ul>
</div>

<script>
(function () {
    var modeButtons = document.querySelectorAll('.gen-mode-btn');
    var studentPanel = document.getElementById('studentGeneratePanel');
    var classPanel = document.getElementById('classGeneratePanel');
    var studentSubmit = document.getElementById('studentSubmitWrap');
    var classSubmit = document.getElementById('classSubmitWrap');
    var actionInput = document.getElementById('pdfRaportAction');
    var studentValue = document.getElementById('pdfStudentPickerValue');
    var classSelect = document.getElementById('classSelect');
    var classHint = document.getElementById('classStudentHint');
    var activeClass = 'bg-white dark:bg-slate-800 text-cyan-700 dark:text-cyan-300 shadow-sm';
    var inactiveClass = 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-200';

    function setMode(mode) {
        var isStudent = mode === 'student';
        studentPanel.classList.toggle('hidden', !isStudent);
        classPanel.classList.toggle('hidden', isStudent);
        studentSubmit.classList.toggle('hidden', !isStudent);
        classSubmit.classList.toggle('hidden', isStudent);
        actionInput.value = isStudent ? 'generate_pdf' : 'generate_pdf_class';

        if (studentValue) {
            if (isStudent) studentValue.setAttribute('required', 'required');
            else studentValue.removeAttribute('required');
        }
        if (classSelect) {
            if (isStudent) classSelect.removeAttribute('required');
            else classSelect.setAttribute('required', 'required');
        }

        modeButtons.forEach(function (btn) {
            var active = btn.getAttribute('data-gen-mode') === mode;
            btn.className = 'gen-mode-btn flex-1 min-w-[120px] px-3 py-2 rounded-md text-sm font-medium transition-colors ' + (active ? activeClass : inactiveClass);
        });
    }

    modeButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            setMode(btn.getAttribute('data-gen-mode'));
        });
    });

    if (classSelect && classHint) {
        classSelect.addEventListener('change', function () {
            var opt = classSelect.options[classSelect.selectedIndex];
            var count = opt ? parseInt(opt.getAttribute('data-count') || '0', 10) : 0;
            if (count > 0) {
                classHint.textContent = opt.textContent;
                classHint.classList.remove('hidden');
            } else {
                classHint.classList.add('hidden');
            }
        });
    }

    setMode('student');
})();
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
