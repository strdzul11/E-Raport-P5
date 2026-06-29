<?php
require __DIR__ . '/../../config/config.php';
requireRole(['siswa']);
require_once __DIR__ . '/../../config/school_settings.php';

$userId = $_SESSION['user']['id'];

// Get Student ID for notifications
$stmt = $pdo->prepare('SELECT id FROM siswa WHERE user_id = ? LIMIT 1');
$stmt->execute([$userId]);
$studentId = (int)$stmt->fetchColumn();

if (!function_exists('parseUserAgent')) {
    function parseUserAgent($userAgent) {
        $os = 'Unknown OS';
        $browser = 'Unknown Browser';

        // OS parsing
        if (preg_match('/windows|win32/i', $userAgent)) {
            $os = 'Windows';
            if (preg_match('/nt 10.0/i', $userAgent)) $os = 'Windows 10/11';
            elseif (preg_match('/nt 6.3/i', $userAgent)) $os = 'Windows 8.1';
            elseif (preg_match('/nt 6.2/i', $userAgent)) $os = 'Windows 8';
            elseif (preg_match('/nt 6.1/i', $userAgent)) $os = 'Windows 7';
        } elseif (preg_match('/android/i', $userAgent)) {
            $os = 'Android';
        } elseif (preg_match('/iphone|ipad|ipod/i', $userAgent)) {
            $os = 'iOS';
        } elseif (preg_match('/macintosh|mac os x/i', $userAgent)) {
            $os = 'macOS';
        } elseif (preg_match('/linux/i', $userAgent)) {
            $os = 'Linux';
        }

        // Browser parsing
        if (preg_match('/edge|edg/i', $userAgent)) {
            $browser = 'Edge';
        } elseif (preg_match('/chrome/i', $userAgent)) {
            $browser = 'Chrome';
        } elseif (preg_match('/firefox/i', $userAgent)) {
            $browser = 'Firefox';
        } elseif (preg_match('/safari/i', $userAgent)) {
            $browser = 'Safari';
        } elseif (preg_match('/msie|trident/i', $userAgent)) {
            $browser = 'Internet Explorer';
        } elseif (preg_match('/opera|opr/i', $userAgent)) {
            $browser = 'Opera';
        }

        return ['browser' => $browser, 'os' => $os];
    }
}

// 1. Get Usual City and Last Session Location
$stmtUsual = $pdo->prepare('
    SELECT city, COUNT(*) as cnt 
    FROM log_aktivitas 
    WHERE user_id = ? AND activity_type = "login_success" 
    GROUP BY city 
    ORDER BY cnt DESC 
    LIMIT 1
');
$stmtUsual->execute([$userId]);
$usualCity = $stmtUsual->fetchColumn() ?: 'Bandung';

// Get last login (excluding current session)
$stmtLast = $pdo->prepare('
    SELECT * 
    FROM log_aktivitas 
    WHERE user_id = ? AND activity_type = "login_success" AND session_id != ? 
    ORDER BY id DESC 
    LIMIT 1
');
$stmtLast->execute([$userId, session_id()]);
$lastLogin = $stmtLast->fetch();

$showWarningBanner = false;
if ($lastLogin) {
    if ($lastLogin['city'] !== $usualCity) {
        $showWarningBanner = true;
    }
}

// 2. Handle POST Request Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('pages/siswa/security.php');

    $action = $_POST['action'] ?? '';

    if ($action === 'change_password') {
        $oldPwd = $_POST['password_lama'] ?? '';
        $newPwd = $_POST['password_baru'] ?? '';
        $confirmPwd = $_POST['konfirmasi_password_baru'] ?? '';

        // Validate required fields
        if (empty($oldPwd) || empty($newPwd) || empty($confirmPwd)) {
            $_SESSION['flash_error'] = 'Semua field password wajib diisi.';
            header('Location: ' . route('pages/siswa/security.php'));
            exit;
        }

        // Verify old password
        $stmt = $pdo->prepare('SELECT password_hash FROM pengguna WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $oldHash = $stmt->fetchColumn();

        if (!$oldHash || !password_verify($oldPwd, $oldHash)) {
            $_SESSION['flash_error'] = t('password_incorrect_error');
            header('Location: ' . route('pages/siswa/security.php'));
            exit;
        }

        // Validate password does not equal old
        if ($oldPwd === $newPwd) {
            $_SESSION['flash_error'] = t('password_same_error');
            header('Location: ' . route('pages/siswa/security.php'));
            exit;
        }

        // Validate confirmation
        if ($newPwd !== $confirmPwd) {
            $_SESSION['flash_error'] = t('password_confirm_error');
            header('Location: ' . route('pages/siswa/security.php'));
            exit;
        }

        // Validate password strength criteria
        $errors = InputValidator::validatePassword($newPwd);
        if (!empty($errors)) {
            $_SESSION['flash_error'] = t('password_criteria_error');
            header('Location: ' . route('pages/siswa/security.php'));
            exit;
        }

        // Update password hash in db
        $newHash = password_hash($newPwd, PASSWORD_BCRYPT, ['cost' => 10]);
        $update = $pdo->prepare('UPDATE pengguna SET password_hash = ? WHERE id = ?');
        $update->execute([$newHash, $userId]);

        // Terminate all other sessions (set is_active = 0 in log_aktivitas)
        $sessionKill = $pdo->prepare('
            UPDATE log_aktivitas 
            SET is_active = 0 
            WHERE user_id = ? AND session_id != ?
        ');
        $sessionKill->execute([$userId, session_id()]);

        // Log the password change activity
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $logPwd = $pdo->prepare('
            INSERT INTO log_aktivitas (user_id, activity_type, ip_address, user_agent, city, session_id, is_active)
            VALUES (?, "password_change", ?, ?, ?, ?, 1)
        ');
        $logPwd->execute([$userId, $ip, $_SERVER['HTTP_USER_AGENT'] ?? '', $usualCity, session_id()]);

        // Clear forced password change flag
        unset($_SESSION['user']['force_change_password']);

        $_SESSION['flash_success'] = t('password_change_success');
        header('Location: ' . route('pages/siswa/security.php'));
        exit;
    } elseif ($action === 'kill_sessions') {
        // Log session termination
        $sessionKill = $pdo->prepare('
            UPDATE log_aktivitas 
            SET is_active = 0 
            WHERE user_id = ? AND session_id != ?
        ');
        $sessionKill->execute([$userId, session_id()]);

        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $logKill = $pdo->prepare('
            INSERT INTO log_aktivitas (user_id, activity_type, ip_address, user_agent, city, session_id, is_active)
            VALUES (?, "session_kill", ?, ?, ?, ?, 1)
        ');
        $logKill->execute([$userId, $ip, $_SERVER['HTTP_USER_AGENT'] ?? '', $usualCity, session_id()]);

        $_SESSION['flash_success'] = 'Semua sesi lain berhasil diakhiri.';
        header('Location: ' . route('pages/siswa/security.php'));
        exit;
    } elseif ($action === 'update_notifications') {
        $parentSummary = isset($_POST['parent_summary']) ? 1 : 0;
        $deviceAlert = isset($_POST['device_alert']) ? 1 : 0;
        $announcements = isset($_POST['announcements']) ? 1 : 0;

        $stmtNotif = $pdo->prepare('
            INSERT INTO notifikasi_siswa (student_id, email_parent_summary, new_device_alert, school_announcements)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                email_parent_summary = VALUES(email_parent_summary),
                new_device_alert = VALUES(new_device_alert),
                school_announcements = VALUES(school_announcements)
        ');
        $stmtNotif->execute([$studentId, $parentSummary, $deviceAlert, $announcements]);

        $_SESSION['flash_success'] = t('data_saved');
        header('Location: ' . route('pages/siswa/security.php'));
        exit;
    }
}

// 3. Load Login History (Last 10 successful logins)
$stmtHistory = $pdo->prepare('
    SELECT * 
    FROM log_aktivitas 
    WHERE user_id = ? AND activity_type = "login_success" 
    ORDER BY id DESC 
    LIMIT 10
');
$stmtHistory->execute([$userId]);
$loginHistory = $stmtHistory->fetchAll();

// 4. Load Notification Settings
$stmtNotif = $pdo->prepare('SELECT * FROM notifikasi_siswa WHERE student_id = ? LIMIT 1');
$stmtNotif->execute([$studentId]);
$notifications = $stmtNotif->fetch() ?: [
    'email_parent_summary' => 0,
    'new_device_alert' => 0,
    'school_announcements' => 0
];

// Indonesian relative days formatting
function relativeIndonesianDate($dateStr) {
    $date = strtotime($dateStr);
    $diff = time() - $date;
    
    if (date('Ymd') === date('Ymd', $date)) {
        return 'Hari ini, ' . date('H.i', $date);
    } elseif (date('Ymd', strtotime('yesterday')) === date('Ymd', $date)) {
        return 'Kemarin, ' . date('H.i', $date);
    }
    
    $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $months = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    
    return $days[date('w', $date)] . ', ' . date('j', $date) . ' ' . $months[date('n', $date)] . ', ' . date('H.i', $date);
}

$title = t('account_security');
ob_start();
?>

<div class="space-y-6">

    <!-- Force Change Password Banner -->
    <?php if (!empty($_SESSION['user']['force_change_password'])): ?>
        <div class="flex items-start gap-4 p-5 rounded-2xl border border-rose-200/50 bg-rose-500/10 text-rose-800 dark:text-rose-200 shadow-sm">
            <span class="text-2xl leading-none shrink-0">⚠️</span>
            <div class="space-y-1">
                <h4 class="font-bold text-sm">Peringatan: Ganti Password Wajib</h4>
                <p class="text-xs leading-normal opacity-90">
                    Anda masuk menggunakan kredensial default. Demi keamanan akun Anda, **Anda wajib mengganti password lama Anda terlebih dahulu** sebelum dapat mengakses menu dan fitur E-raport lainnya.
                </p>
            </div>
        </div>
    <?php endif; ?>

    <!-- Last Login Alert Banner -->
    <?php if ($lastLogin): ?>
        <div onclick="document.getElementById('loginHistorySection').scrollIntoView({behavior: 'smooth'})" 
             class="cursor-pointer flex items-center justify-between gap-4 p-4.5 rounded-xl border <?php echo $showWarningBanner ? 'border-amber-200/60 bg-amber-50 dark:bg-amber-950/20 text-amber-800 dark:text-amber-200' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200'; ?> shadow-sm transition-all duration-300">
            <div class="flex items-start gap-3 text-sm font-medium leading-relaxed">
                <span class="text-lg leading-none shrink-0">🛡️</span>
                <span>
                    <?php
                    $uaDetails = parseUserAgent($lastLogin['user_agent']);
                    $formattedDatetime = relativeIndonesianDate($lastLogin['created_at']);
                    $deviceStr = $uaDetails['browser'] . ' / ' . $uaDetails['os'];
                    
                    echo str_replace(
                        ['{datetime}', '{details}'],
                        [$formattedDatetime, $deviceStr],
                        t('last_login_banner')
                    );
                    ?>
                    <?php if ($showWarningBanner): ?>
                        <span class="text-rose-600 dark:text-rose-400 font-bold block mt-1"><?php echo t('last_login_warning'); ?></span>
                    <?php endif; ?>
                </span>
            </div>
            <span class="text-xs text-slate-400 shrink-0 select-none">🔍 Lihat</span>
        </div>
    <?php endif; ?>

    <!-- Grid Layout: Password and History/Notifications -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Left Column: Form Ganti Password -->
        <div class="lg:col-span-2">
            <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-6 shadow-sm space-y-5">
                <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2 border-b border-slate-150 dark:border-slate-700 pb-3">
                    <span>🔑</span> <?php echo t('change_password_title'); ?>
                </h2>

                <form method="post" class="space-y-4">
                    <?php echo CSRFProtection::tokenField(); ?>
                    <input type="hidden" name="action" value="change_password">

                    <!-- Password Lama -->
                    <div class="space-y-1.5">
                        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-450 uppercase tracking-wider"><?php echo t('old_password'); ?></label>
                        <div class="relative">
                            <input type="password" name="password_lama" id="password_lama" required
                                   class="w-full text-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl pl-3.5 pr-11 py-3 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 text-slate-850 dark:text-white"
                                   placeholder="••••••••">
                            <button type="button" onclick="togglePwdVisibility('password_lama', 'eye_old')" class="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 dark:hover:text-white p-1">
                                <span id="eye_old" class="text-sm font-mono">👁️</span>
                            </button>
                        </div>
                    </div>

                    <!-- Password Baru -->
                    <div class="space-y-1.5">
                        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-450 uppercase tracking-wider"><?php echo t('new_password'); ?></label>
                        <div class="relative">
                            <input type="password" name="password_baru" id="password_baru" required
                                   class="w-full text-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl pl-3.5 pr-11 py-3 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 text-slate-850 dark:text-white"
                                   placeholder="••••••••">
                            <button type="button" onclick="togglePwdVisibility('password_baru', 'eye_new')" class="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 dark:hover:text-white p-1">
                                <span id="eye_new" class="text-sm font-mono">👁️</span>
                            </button>
                        </div>

                        <!-- Real-time strength segments bar -->
                        <div class="pt-2 flex items-center gap-1.5 select-none">
                            <div id="strength_seg_1" class="h-1.5 rounded-full flex-1 bg-slate-250 dark:bg-slate-700 transition-colors duration-300"></div>
                            <div id="strength_seg_2" class="h-1.5 rounded-full flex-1 bg-slate-250 dark:bg-slate-700 transition-colors duration-300"></div>
                            <div id="strength_seg_3" class="h-1.5 rounded-full flex-1 bg-slate-250 dark:bg-slate-700 transition-colors duration-300"></div>
                            <div id="strength_seg_4" class="h-1.5 rounded-full flex-1 bg-slate-250 dark:bg-slate-700 transition-colors duration-300"></div>
                        </div>
                        <p class="text-[11px] text-slate-450 dark:text-slate-400 font-medium">Kekuatan: <span id="strength_label" class="font-bold">Belum diisi</span></p>
                    </div>

                    <!-- Checklist Syarat Password -->
                    <div class="bg-slate-50/50 dark:bg-slate-900/30 border border-slate-150 dark:border-slate-750 rounded-xl p-4 text-xs space-y-2 select-none">
                        <div id="req_length" class="flex items-center gap-2 text-slate-400 transition-colors duration-200">
                            <span class="check-icon font-mono text-sm">○</span>
                            <span><?php echo t('req_min_8_chars'); ?></span>
                        </div>
                        <div id="req_number" class="flex items-center gap-2 text-slate-400 transition-colors duration-200">
                            <span class="check-icon font-mono text-sm">○</span>
                            <span><?php echo t('req_contain_number'); ?></span>
                        </div>
                        <div id="req_symbol" class="flex items-center gap-2 text-slate-400 transition-colors duration-200">
                            <span class="check-icon font-mono text-sm">○</span>
                            <span><?php echo t('req_contain_symbol'); ?></span>
                        </div>
                        <div id="req_capital" class="flex items-center gap-2 text-slate-400 transition-colors duration-200">
                            <span class="check-icon font-mono text-sm">○</span>
                            <span><?php echo t('req_contain_capital'); ?></span>
                        </div>
                    </div>

                    <!-- Konfirmasi Password Baru -->
                    <div class="space-y-1.5">
                        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-450 uppercase tracking-wider"><?php echo t('confirm_new_password'); ?></label>
                        <div class="relative">
                            <input type="password" name="konfirmasi_password_baru" id="konfirmasi_password_baru" required
                                   class="w-full text-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl pl-3.5 pr-11 py-3 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 text-slate-850 dark:text-white"
                                   placeholder="••••••••">
                            <button type="button" onclick="togglePwdVisibility('konfirmasi_password_baru', 'eye_confirm')" class="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 dark:hover:text-white p-1">
                                <span id="eye_confirm" class="text-sm font-mono">👁️</span>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white rounded-xl py-3 text-sm font-semibold shadow transition mt-2">
                        💾 Simpan password baru
                    </button>
                </form>
            </div>
        </div>

        <!-- Right Column: Riwayat login & Notifikasi -->
        <div class="space-y-6">

            <!-- RIWAYAT LOGIN TERAKHIR -->
            <div id="loginHistorySection" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-6 shadow-sm space-y-4">
                <div class="border-b border-slate-150 dark:border-slate-700 pb-3 flex items-center justify-between">
                    <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                        <span>⌛</span> <?php echo t('recent_login_history'); ?>
                    </h2>
                </div>

                <div class="space-y-4 max-h-[360px] overflow-y-auto pr-1">
                    <?php foreach ($loginHistory as $log): 
                        $ua = parseUserAgent($log['user_agent']);
                        $isCurrent = ($log['session_id'] === session_id());
                        $isNewLocation = ($log['city'] !== $usualCity && $log['city'] !== null);
                    ?>
                        <div class="text-xs border-b border-slate-100 dark:border-slate-700 pb-3 last:border-none last:pb-0 flex items-start justify-between gap-2">
                            <div class="space-y-1">
                                <div class="font-semibold text-slate-750 dark:text-slate-250"><?php echo htmlspecialchars($ua['browser'] . ' · ' . $ua['os']); ?></div>
                                <div class="text-slate-450 dark:text-slate-400 flex flex-wrap gap-1.5 items-center">
                                    <span>📍 <?php echo htmlspecialchars($log['city'] ?: 'Bandung'); ?></span>
                                    <span>·</span>
                                    <span><?php echo relativeIndonesianDate($log['created_at']); ?></span>
                                </div>
                            </div>
                            
                            <!-- Badges -->
                            <div>
                                <?php if ($isCurrent): ?>
                                    <span class="bg-emerald-100 dark:bg-emerald-950/30 text-emerald-800 dark:text-emerald-300 font-bold px-2 py-0.5 rounded text-[10px] whitespace-nowrap">
                                        <?php echo t('session_current'); ?>
                                    </span>
                                <?php elseif ($isNewLocation): ?>
                                    <span class="bg-rose-100 dark:bg-rose-950/30 text-rose-800 dark:text-rose-300 font-bold px-2 py-0.5 rounded text-[10px] whitespace-nowrap">
                                        <?php echo t('location_new'); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="bg-slate-100 dark:bg-slate-700 text-slate-500 dark:text-slate-400 px-2 py-0.5 rounded text-[10px] whitespace-nowrap">
                                        <?php echo t('session_ended'); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Kill other sessions button -->
                <form method="post" class="pt-2">
                    <?php echo CSRFProtection::tokenField(); ?>
                    <input type="hidden" name="action" value="kill_sessions">
                    <button type="submit" class="w-full border border-rose-200 dark:border-rose-900/50 hover:bg-rose-50 dark:hover:bg-rose-950/20 text-rose-600 dark:text-rose-400 rounded-xl py-2.5 text-xs font-semibold transition">
                        💥 <?php echo t('end_all_other_sessions'); ?>
                    </button>
                </form>
            </div>

            <!-- PENGATURAN NOTIFIKASI -->
            <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-6 shadow-sm space-y-4">
                <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100 border-b border-slate-150 dark:border-slate-700 pb-3 flex items-center gap-2">
                    <span>🔔</span> <?php echo t('notification_settings'); ?>
                </h2>

                <form method="post" class="space-y-4">
                    <?php echo CSRFProtection::tokenField(); ?>
                    <input type="hidden" name="action" value="update_notifications">

                    <!-- Switch 1: Parent weekly/monthly report -->
                    <div class="flex items-center justify-between gap-4">
                        <div class="space-y-1">
                            <label class="block text-xs font-bold text-slate-800 dark:text-slate-200">Email notifikasi</label>
                            <span class="block text-[10px] text-slate-450 dark:text-slate-400 leading-normal">Kirim rekapitulasi nilai & absensi mingguan/bulanan ke email orang tua.</span>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer shrink-0">
                            <input type="checkbox" name="parent_summary" value="1" class="sr-only peer" <?php echo !empty($notifications['email_parent_summary']) ? 'checked' : ''; ?> onchange="this.form.submit();">
                            <div class="w-9 h-5 bg-slate-200 dark:bg-slate-700 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-350 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-blue-600"></div>
                        </label>
                    </div>

                    <!-- Switch 2: New device alert -->
                    <div class="flex items-center justify-between gap-4 border-t border-slate-100 dark:border-slate-700 pt-3">
                        <div class="space-y-1">
                            <label class="block text-xs font-bold text-slate-800 dark:text-slate-200">Notifikasi login baru</label>
                            <span class="block text-[10px] text-slate-450 dark:text-slate-400 leading-normal">Kirim email pemberitahuan setiap ada percobaan login dari perangkat baru.</span>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer shrink-0">
                            <input type="checkbox" name="device_alert" value="1" class="sr-only peer" <?php echo !empty($notifications['new_device_alert']) ? 'checked' : ''; ?> onchange="this.form.submit();">
                            <div class="w-9 h-5 bg-slate-200 dark:bg-slate-700 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-350 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-blue-600"></div>
                        </label>
                    </div>

                    <!-- Switch 3: School announcements -->
                    <div class="flex items-center justify-between gap-4 border-t border-slate-100 dark:border-slate-700 pt-3">
                        <div class="space-y-1">
                            <label class="block text-xs font-bold text-slate-800 dark:text-slate-200">Pengumuman sekolah</label>
                            <span class="block text-[10px] text-slate-450 dark:text-slate-400 leading-normal">Dapatkan pengumuman penting sekolah secara langsung via email.</span>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer shrink-0">
                            <input type="checkbox" name="announcements" value="1" class="sr-only peer" <?php echo !empty($notifications['school_announcements']) ? 'checked' : ''; ?> onchange="this.form.submit();">
                            <div class="w-9 h-5 bg-slate-200 dark:bg-slate-700 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-350 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-blue-600"></div>
                        </label>
                    </div>

                </form>
            </div>

        </div>

    </div>

</div>

<!-- Scripts for show/hide password and strength meter -->
<script>
function togglePwdVisibility(inputId, eyeId) {
    const el = document.getElementById(inputId);
    const eye = document.getElementById(eyeId);
    if (!el || !eye) return;
    if (el.type === 'password') {
        el.type = 'text';
        eye.textContent = '🙈';
    } else {
        el.type = 'password';
        eye.textContent = '👁️';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const pwdInput = document.getElementById('password_baru');
    if (!pwdInput) return;

    const requirements = {
        length: { regex: /.{8,}/, el: document.getElementById('req_length') },
        number: { regex: /[0-9]/, el: document.getElementById('req_number') },
        symbol: { regex: /[^A-Za-z0-9]/, el: document.getElementById('req_symbol') },
        capital: { regex: /[A-Z]/, el: document.getElementById('req_capital') }
    };
    const segments = [
        document.getElementById('strength_seg_1'),
        document.getElementById('strength_seg_2'),
        document.getElementById('strength_seg_3'),
        document.getElementById('strength_seg_4')
    ];
    const strengthLabel = document.getElementById('strength_label');

    pwdInput.addEventListener('input', function() {
        const val = pwdInput.value;
        let score = 0;
        
        for (const key in requirements) {
            const req = requirements[key];
            if (req.regex.test(val)) {
                req.el.classList.remove('text-slate-400');
                req.el.classList.add('text-emerald-500');
                req.el.querySelector('.check-icon').textContent = '✓';
                score++;
            } else {
                req.el.classList.remove('text-emerald-500');
                req.el.classList.add('text-slate-400');
                req.el.querySelector('.check-icon').textContent = '○';
            }
        }

        // Reset segments colors
        segments.forEach(seg => {
            seg.className = 'h-1.5 rounded-full flex-1 bg-slate-200 dark:bg-slate-700 transition-colors duration-300';
        });

        if (val.length === 0) {
            strengthLabel.textContent = 'Belum diisi';
            strengthLabel.className = 'text-xs text-slate-450';
        } else if (score === 1) {
            strengthLabel.textContent = 'Lemah';
            strengthLabel.className = 'text-xs text-rose-500 font-bold';
            segments[0].classList.add('bg-rose-500');
            segments[0].classList.remove('bg-slate-200', 'dark:bg-slate-700');
        } else if (score >= 2 && score <= 3) {
            strengthLabel.textContent = 'Sedang';
            strengthLabel.className = 'text-xs text-amber-500 font-bold';
            for (let i = 0; i < score; i++) {
                segments[i].classList.add('bg-amber-500');
                segments[i].classList.remove('bg-slate-200', 'dark:bg-slate-700');
            }
        } else if (score === 4) {
            strengthLabel.textContent = 'Kuat';
            strengthLabel.className = 'text-xs text-emerald-500 font-bold';
            segments.forEach(seg => {
                seg.classList.add('bg-emerald-500');
                seg.classList.remove('bg-slate-200', 'dark:bg-slate-700');
            });
        }
    });
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
