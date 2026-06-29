<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin']);

$action = $_GET['action'] ?? '';
$message = '';
$error = '';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        CSRFProtection::requireVerification();
        
        switch ($_POST['action'] ?? '') {
            case 'create_backup':
                $backup_file = BackupSystem::createDatabaseBackup();
                $message = t('backup_created_successfully');
                break;
                
            case 'restore_backup':
                $backup_file = $_POST['backup_file'] ?? '';
                if (empty($backup_file)) {
                    throw new InvalidArgumentException(t('backup_file_required'));
                }
                BackupSystem::restoreDatabase($backup_file);
                $message = t('backup_restored_successfully');
                break;
                
            case 'clean_backups':
                $deleted = BackupSystem::cleanOldBackups();
                $message = t('backups_cleaned', ['count' => $deleted]);
                break;
                
            case 'clear_errors':
                // Clear error log
                $log_file = __DIR__ . '/../../logs/error.log';
                if (file_exists($log_file)) {
                    file_put_contents($log_file, '');
                }
                $message = t('error_log_cleared');
                break;
        }
    }
} catch (Exception $e) {
    $error = $e->getMessage();
}

// Get data
$backups = BackupSystem::getBackups();
$recent_errors = ErrorHandler::getRecentErrors(20);

$title = t('system_maintenance');
ob_start();
?>

<h1 class="text-xl font-semibold mb-4"><?php echo t('system_maintenance'); ?></h1>

<?php if ($message): ?>
<div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
    <?php echo htmlspecialchars($message); ?>
</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <?php echo htmlspecialchars($error); ?>
</div>
<?php endif; ?>

<div class="grid lg:grid-cols-2 gap-6">
    <!-- Database Backup -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold"><?php echo t('database_backup'); ?></div>
        <div class="p-4">
            <div class="space-y-4">
                <div>
                    <h3 class="font-medium mb-2"><?php echo t('create_backup'); ?></h3>
                    <p class="text-sm text-gray-600 mb-3"><?php echo t('backup_description'); ?></p>
                    <form method="post" class="inline">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="create_backup">
                        <button type="submit" class="px-3 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">
                            <?php echo t('create_backup'); ?>
                        </button>
                    </form>
                </div>
                
                <div>
                    <h3 class="font-medium mb-2"><?php echo t('restore_backup'); ?></h3>
                    <?php if (empty($backups)): ?>
                        <p class="text-sm text-gray-500"><?php echo t('no_backups_available'); ?></p>
                    <?php else: ?>
                        <form method="post" class="space-y-2">
                            <?php echo CSRFProtection::tokenField(); ?>
                            <input type="hidden" name="action" value="restore_backup">
                            <select name="backup_file" class="border rounded-md px-3 py-2 w-full" required>
                                <option value=""><?php echo t('select_backup'); ?></option>
                                <?php foreach ($backups as $backup): ?>
                                    <option value="<?php echo htmlspecialchars($backup['filepath']); ?>">
                                        <?php echo htmlspecialchars($backup['filename']); ?> 
                                        (<?php echo date('Y-m-d H:i:s', $backup['created']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="px-3 py-2 bg-yellow-600 text-white rounded hover:bg-yellow-700">
                                <?php echo t('restore_backup'); ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
                
                <div>
                    <h3 class="font-medium mb-2"><?php echo t('cleanup'); ?></h3>
                    <p class="text-sm text-gray-600 mb-3"><?php echo t('cleanup_description'); ?></p>
                    <form method="post" class="inline">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="clean_backups">
                        <button type="submit" class="px-3 py-2 bg-red-600 text-white rounded hover:bg-red-700">
                            <?php echo t('clean_old_backups'); ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Error Logs -->
    <div class="bg-white border rounded-md">
        <div class="px-4 py-3 border-b font-semibold"><?php echo t('error_logs'); ?></div>
        <div class="p-4">
            <div class="space-y-4">
                <div class="flex justify-between items-center">
                    <h3 class="font-medium"><?php echo t('recent_errors'); ?></h3>
                    <form method="post" class="inline">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="clear_errors">
                        <button type="submit" class="px-2 py-1 text-xs bg-red-100 text-red-700 rounded hover:bg-red-200">
                            <?php echo t('clear_log'); ?>
                        </button>
                    </form>
                </div>
                
                <?php if (empty($recent_errors)): ?>
                    <p class="text-sm text-gray-500"><?php echo t('no_errors_found'); ?></p>
                <?php else: ?>
                    <div class="max-h-96 overflow-y-auto">
                        <?php foreach ($recent_errors as $error_log): ?>
                            <div class="border rounded-md p-3 mb-2 text-sm">
                                <div class="flex justify-between items-start mb-1">
                                    <span class="font-medium text-red-600"><?php echo htmlspecialchars($error_log['type']); ?></span>
                                    <span class="text-xs text-gray-500"><?php echo htmlspecialchars($error_log['timestamp']); ?></span>
                                </div>
                                <div class="text-gray-700 mb-1"><?php echo htmlspecialchars($error_log['message']); ?></div>
                                <div class="text-xs text-gray-500">
                                    <?php echo htmlspecialchars($error_log['file']); ?>:<?php echo $error_log['line']; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- System Information -->
<div class="mt-6 bg-white border rounded-md">
    <div class="px-4 py-3 border-b font-semibold"><?php echo t('system_information'); ?></div>
    <div class="p-4">
        <div class="grid md:grid-cols-2 gap-4 text-sm">
            <div>
                <strong><?php echo t('php_version'); ?>:</strong> <?php echo PHP_VERSION; ?>
            </div>
            <div>
                <strong><?php echo t('server_time'); ?>:</strong> <?php echo date('Y-m-d H:i:s'); ?>
            </div>
            <div>
                <strong><?php echo t('database_name'); ?>:</strong> <?php echo htmlspecialchars($DB_NAME); ?>
            </div>
            <div>
                <strong><?php echo t('session_id'); ?>:</strong> <?php echo substr(session_id(), 0, 8); ?>...
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
