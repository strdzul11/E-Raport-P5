<?php
// Notification component for header
function renderNotificationBell(): string {
    // Temporarily disabled to prevent errors
    return '';
    
    if (!isLoggedIn()) {
        return '';
    }
    
    try {
        global $pdo;
        $notificationSystem = new NotificationSystem($pdo);
        $unread_count = $notificationSystem->getUnreadCount($_SESSION['user']['id']);
        
        ob_start();
        ?>
        <div class="relative">
            <a href="<?php echo route('pages/notifications.php'); ?>" 
               class="flex items-center gap-2 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800" 
               title="<?php echo t('notifications'); ?>">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-5 5v-5zM4.828 7l2.586 2.586a2 2 0 002.828 0L12 7H4.828zM4 12h16M4 16h16"></path>
                </svg>
                <?php if ($unread_count > 0): ?>
                    <span class="bg-red-500 text-white text-xs rounded-full px-2 py-1 min-w-[20px] text-center">
                        <?php echo $unread_count > 99 ? '99+' : $unread_count; ?>
                    </span>
                <?php endif; ?>
            </a>
        </div>
        <?php
        return ob_get_clean();
    } catch (Exception $e) {
        // Fallback: return empty string if notification system fails
        return '';
    }
}
?>
