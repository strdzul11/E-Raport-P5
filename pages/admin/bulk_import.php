<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin']);
require_once __DIR__ . '/../../config/academic_features.php';

$title = t('bulk_import_tools');
$message = '';
$error = '';

// Initialize systems
$notificationSystem = new NotificationSystem($pdo);
$bulkImportSystem = new BulkImportSystem($pdo);
$validationSystem = new DataValidationSystem($pdo);

// Create notification table if not exists
$notificationSystem->createNotificationTable();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        CSRFProtection::requireVerification();
        
        $action = $_POST['action'] ?? '';
        
        if ($action === 'import_students') {
            if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException(t('file_upload_error'));
            }
            
            $file = $_FILES['csv_file'];
            $upload_dir = __DIR__ . '/../../uploads/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            $filepath = $upload_dir . 'import_' . time() . '.csv';
            if (!move_uploaded_file($file['tmp_name'], $filepath)) {
                throw new InvalidArgumentException(t('file_upload_failed'));
            }
            
            $results = $bulkImportSystem->importStudentsFromCSV($filepath);
            
            if ($results['success'] > 0) {
                $message = t('import_success', ['count' => $results['success']]);
                $notificationSystem->sendSystemNotification(
                    t('bulk_import_completed'),
                    t('students_imported', ['count' => $results['success']]),
                    'success'
                );
            }
            
            if (!empty($results['errors'])) {
                $error = t('import_errors') . '<br>' . implode('<br>', $results['errors']);
            }
            
            // Clean up file
            unlink($filepath);
            
        } elseif ($action === 'import_grades') {
            if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException(t('file_upload_error'));
            }
            
            $file = $_FILES['csv_file'];
            $upload_dir = __DIR__ . '/../../uploads/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            $filepath = $upload_dir . 'grades_import_' . time() . '.csv';
            if (!move_uploaded_file($file['tmp_name'], $filepath)) {
                throw new InvalidArgumentException(t('file_upload_failed'));
            }
            
            $academic_year_id = (int)($_POST['academic_year_id'] ?? 0);
            $semester_id = (int)($_POST['semester_id'] ?? 0);
            
            if (!$academic_year_id || !$semester_id) {
                throw new InvalidArgumentException(t('academic_period_required'));
            }
            
            $results = $bulkImportSystem->importGradesFromCSV($filepath, $academic_year_id, $semester_id);
            
            if ($results['success'] > 0) {
                $message = t('grades_import_success', ['count' => $results['success']]);
            }
            
            if (!empty($results['errors'])) {
                $error = t('import_errors') . '<br>' . implode('<br>', $results['errors']);
            }
            
            // Clean up file
            unlink($filepath);
            
        } elseif ($action === 'validate_data') {
            $issues = $validationSystem->validateDataConsistency();
            if (empty($issues)) {
                $message = t('no_data_issues_found');
            } else {
                $error = t('data_issues_found', ['count' => count($issues)]);
                foreach ($issues as $issue) {
                    $error .= '<br>• ' . $issue['message'] . ' (' . $issue['count'] . ')';
                }
            }
            
        } elseif ($action === 'fix_data') {
            $fixed = $validationSystem->fixDataIssues();
            if (!empty($fixed)) {
                $message = t('data_fixes_applied') . '<br>' . implode('<br>', $fixed);
            } else {
                $message = t('no_fixes_needed');
            }
        }
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Get academic periods for dropdown
$academic_periods = $pdo->query('
    SELECT ay.id as year_id, ay.name as year_name, s.id as sem_id, s.name as sem_name
    FROM tahun_akademik ay
    JOIN semester s ON s.academic_year_id = ay.id
    ORDER BY ay.name, s.name
')->fetchAll();

ob_start();
?>

<h1 class="text-xl font-semibold mb-4"><?php echo t('bulk_import_tools'); ?></h1>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <?php echo $error; ?>
</div>
<?php endif; ?>

<?php if ($message): ?>
<div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
    <?php echo $message; ?>
</div>
<?php endif; ?>

<div class="grid lg:grid-cols-2 gap-6">
    <!-- Bulk Import Students -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold"><?php echo t('import_students'); ?></div>
        <div class="p-4">
            <form method="post" enctype="multipart/form-data" class="space-y-4">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" value="import_students">
                
                <div>
                    <label class="block text-sm font-medium mb-2"><?php echo t('csv_file'); ?></label>
                    <input type="file" name="csv_file" accept=".csv" class="border rounded-md px-3 py-2 w-full" required>
                    <p class="text-xs text-gray-500 mt-1"><?php echo t('csv_format_students'); ?></p>
                </div>
                
                <button type="submit" class="w-full px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">
                    <?php echo t('import_students'); ?>
                </button>
            </form>
        </div>
    </div>

    <!-- Bulk Import Grades -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold"><?php echo t('import_grades'); ?></div>
        <div class="p-4">
            <form method="post" enctype="multipart/form-data" class="space-y-4">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" value="import_grades">
                
                <div>
                    <label class="block text-sm font-medium mb-2"><?php echo t('academic_period'); ?></label>
                    <select name="academic_year_id" class="border rounded-md px-3 py-2 w-full mb-2" required>
                        <option value=""><?php echo t('select_academic_year'); ?></option>
                        <?php foreach ($academic_periods as $period): ?>
                            <option value="<?php echo $period['year_id']; ?>">
                                <?php echo htmlspecialchars($period['year_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <select name="semester_id" class="border rounded-md px-3 py-2 w-full" required>
                        <option value=""><?php echo t('select_semester'); ?></option>
                        <?php foreach ($academic_periods as $period): ?>
                            <option value="<?php echo $period['sem_id']; ?>">
                                <?php echo t($period['sem_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label class="block text-sm font-medium mb-2"><?php echo t('csv_file'); ?></label>
                    <input type="file" name="csv_file" accept=".csv" class="border rounded-md px-3 py-2 w-full" required>
                    <p class="text-xs text-gray-500 mt-1"><?php echo t('csv_format_grades'); ?></p>
                </div>
                
                <button type="submit" class="w-full px-4 py-2 bg-green-600 text-white rounded hover:bg-green-700">
                    <?php echo t('import_grades'); ?>
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Data Validation -->
<div class="mt-6 bg-white border rounded-md">
    <div class="px-4 py-3 border-b font-semibold"><?php echo t('data_validation'); ?></div>
    <div class="p-4">
        <div class="grid md:grid-cols-2 gap-4">
            <div>
                <h3 class="font-medium mb-2"><?php echo t('validate_data_consistency'); ?></h3>
                <p class="text-sm text-gray-600 mb-3"><?php echo t('validation_description'); ?></p>
                <form method="post" class="inline">
                    <?php echo CSRFProtection::tokenField(); ?>
                    <input type="hidden" name="action" value="validate_data">
                    <button type="submit" class="px-4 py-2 bg-yellow-600 text-white rounded hover:bg-yellow-700">
                        <?php echo t('validate_data'); ?>
                    </button>
                </form>
            </div>
            
            <div>
                <h3 class="font-medium mb-2"><?php echo t('fix_data_issues'); ?></h3>
                <p class="text-sm text-gray-600 mb-3"><?php echo t('fix_description'); ?></p>
                <form method="post" class="inline">
                    <?php echo CSRFProtection::tokenField(); ?>
                    <input type="hidden" name="action" value="fix_data">
                    <button type="submit" class="px-4 py-2 bg-red-600 text-white rounded hover:bg-red-700">
                        <?php echo t('fix_data'); ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Instructions -->
<div class="mt-6 bg-blue-50 border border-blue-200 rounded-md p-4">
    <h3 class="font-medium text-blue-900 mb-2"><?php echo t('import_instructions'); ?></h3>
    <div class="text-sm text-blue-800 space-y-2">
        <div>
            <strong><?php echo t('students_csv_format'); ?>:</strong>
            <code>name, email, class_name, password</code>
        </div>
        <div>
            <strong><?php echo t('grades_csv_format'); ?>:</strong>
            <code>student_name, subject_name, uh, pts, pas, final_score</code>
        </div>
        <div>
            <strong><?php echo t('important_notes'); ?>:</strong>
            <ul class="list-disc list-inside mt-1">
                <li><?php echo t('csv_utf8_encoding'); ?></li>
                <li><?php echo t('csv_comma_separated'); ?></li>
                <li><?php echo t('csv_first_row_header'); ?></li>
            </ul>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
