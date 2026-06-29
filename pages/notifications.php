<?php
require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/academic_features.php';

$title = t('notifications');
$message = '';
$error = '';

$notificationSystem = new NotificationSystem($pdo);

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        CSRFProtection::requireVerification();
        
        $action = $_POST['action'] ?? '';
        
        if ($action === 'mark_read') {
            $notification_id = (int)($_POST['notification_id'] ?? 0);
            if ($notification_id) {
                $notificationSystem->markAsRead($notification_id, $_SESSION['user']['id']);
                $message = t('notification_marked_read');
            }
            
        } elseif ($action === 'mark_all_read') {
            $notificationSystem->markAllAsRead($_SESSION['user']['id']);
            $message = t('all_notifications_marked_read');
        }
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Get notifications
$notifications = $notificationSystem->getUserNotifications($_SESSION['user']['id'], 50);

ob_start();
?>

<h1 class="text-xl font-semibold mb-4"><?php echo t('notifications'); ?></h1>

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

<!-- Actions -->
<div class="mb-6 flex justify-between items-center">
    <div>
        <h2 class="text-lg font-medium"><?php echo t('your_notifications'); ?></h2>
        <p class="text-sm text-gray-600"><?php echo t('notifications_description'); ?></p>
    </div>
    
    <?php if (!empty($notifications)): ?>
    <form method="post" class="inline">
        <?php echo CSRFProtection::tokenField(); ?>
        <input type="hidden" name="action" value="mark_all_read">
        <button type="submit" class="px-3 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">
            <?php echo t('mark_all_read'); ?>
        </button>
    </form>
    <?php endif; ?>
</div>

<!-- Notifications List -->
<?php if (empty($notifications)): ?>
<div class="bg-gray-50 border border-gray-200 rounded-md p-8 text-center">
    <svg class="w-12 h-12 text-gray-400 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-5 5v-5zM4.828 7l2.586 2.586a2 2 0 002.828 0L12 7H4.828zM4 12h16M4 16h16"></path>
    </svg>
    <h3 class="text-lg font-medium text-gray-900 mb-2"><?php echo t('no_notifications'); ?></h3>
    <p class="text-gray-600"><?php echo t('no_notifications_description'); ?></p>
</div>
<?php else: ?>
<div class="space-y-3">
    <?php foreach ($notifications as $notification): ?>
    <div class="bg-white border rounded-md p-4 <?php echo $notification['is_read'] ? 'opacity-75' : 'border-blue-200 bg-blue-50'; ?>">
        <div class="flex justify-between items-start">
            <div class="flex-1">
                <div class="flex items-center gap-2 mb-1">
                    <h3 class="font-medium text-gray-900"><?php echo htmlspecialchars($notification['title']); ?></h3>
                    <?php if (!$notification['is_read']): ?>
                        <span class="bg-blue-500 text-white text-xs px-2 py-1 rounded-full"><?php echo t('new'); ?></span>
                    <?php endif; ?>
                    <span class="text-xs px-2 py-1 rounded-full <?php 
                        echo match($notification['type']) {
                            'success' => 'bg-green-100 text-green-800',
                            'warning' => 'bg-yellow-100 text-yellow-800',
                            'error' => 'bg-red-100 text-red-800',
                            default => 'bg-blue-100 text-blue-800'
                        };
                    ?>">
                        <?php echo t($notification['type']); ?>
                    </span>
                </div>
                <p class="text-gray-700 mb-2"><?php echo htmlspecialchars($notification['message']); ?></p>
                <div class="flex items-center gap-4 text-xs text-gray-500">
                    <span><?php echo t('created_at'); ?>: <?php echo date('d M Y H:i', strtotime($notification['created_at'])); ?></span>
                    <?php if ($notification['read_at']): ?>
                        <span><?php echo t('read_at'); ?>: <?php echo date('d M Y H:i', strtotime($notification['read_at'])); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if (!$notification['is_read']): ?>
            <form method="post" class="ml-4">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" value="mark_read">
                <input type="hidden" name="notification_id" value="<?php echo $notification['id']; ?>">
                <button type="submit" class="text-xs px-2 py-1 bg-gray-200 text-gray-700 rounded hover:bg-gray-300">
                    <?php echo t('mark_read'); ?>
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
