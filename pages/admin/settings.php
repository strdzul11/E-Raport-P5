<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin', 'kepala_sekolah', 'guru']);
require_once __DIR__ . '/../../config/school_settings.php';

$pdo->exec("
    CREATE TABLE IF NOT EXISTS pengaturan_aplikasi (
        setting_key VARCHAR(100) PRIMARY KEY,
        setting_value TEXT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )
");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('pages/admin/settings.php');
    if (($_POST['action'] ?? '') === 'update_password') {
        if ($_SESSION['user']['role'] !== 'admin') {
            $_SESSION['flash_error'] = t('access_denied');
            header('Location: ' . route('pages/admin/settings.php'));
            exit;
        }
        $userId = (int)($_POST['user_id'] ?? 0);
        $newPassword = trim($_POST['new_password'] ?? '');

        if ($userId && $newPassword) {
            $stmt = $pdo->prepare('UPDATE pengguna SET password_hash = ? WHERE id = ?');
            $stmt->execute([password_hash($newPassword, PASSWORD_BCRYPT), $userId]);
            $_SESSION['flash_success'] = t('password_updated');
        }
    } elseif (($_POST['action'] ?? '') === 'update_profile') {
        if ($_SESSION['user']['role'] !== 'admin') {
            $_SESSION['flash_error'] = t('access_denied');
            header('Location: ' . route('pages/admin/settings.php'));
            exit;
        }
        $userId = (int)($_POST['user_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if ($userId && $name && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $stmt = $pdo->prepare('UPDATE pengguna SET name = ?, email = ? WHERE id = ?');
            $stmt->execute([$name, $email, $userId]);
            $_SESSION['flash_success'] = t('profile_updated');
        }
    } elseif (($_POST['action'] ?? '') === 'update_own_profile') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $userId = $_SESSION['user']['id'];

        if ($userId && $name && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM pengguna WHERE email = ? AND id != ?');
            $stmt->execute([$email, $userId]);
            if ((int)$stmt->fetchColumn() > 0) {
                $_SESSION['flash_error'] = t('email_already_registered');
            } else {
                $stmt = $pdo->prepare('UPDATE pengguna SET name = ?, email = ? WHERE id = ?');
                $stmt->execute([$name, $email, $userId]);
                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['email'] = $email;
                $_SESSION['flash_success'] = t('profile_updated');
            }
        } else {
            $_SESSION['flash_error'] = t('operation_failed');
        }
    } elseif (($_POST['action'] ?? '') === 'update_own_password') {
        $newPassword = trim($_POST['new_password'] ?? '');
        $confirmPassword = trim($_POST['confirm_new_password'] ?? '');
        $userId = $_SESSION['user']['id'];

        if ($newPassword && $confirmPassword) {
            if ($newPassword !== $confirmPassword) {
                $_SESSION['flash_error'] = t('password_confirm_error');
            } else {
                $stmt = $pdo->prepare('UPDATE pengguna SET password_hash = ? WHERE id = ?');
                $stmt->execute([password_hash($newPassword, PASSWORD_BCRYPT), $userId]);
                $_SESSION['flash_success'] = t('password_updated');
            }
        } else {
            $_SESSION['flash_error'] = t('operation_failed');
        }
    } elseif (($_POST['action'] ?? '') === 'system_settings') {
        if (!in_array($_SESSION['user']['role'], ['admin', 'kepala_sekolah'], true)) {
            $_SESSION['flash_error'] = t('access_denied');
            header('Location: ' . route('pages/admin/settings.php'));
            exit;
        }
        try {
            SchoolSettings::saveSystemSettings(
                $pdo,
                $_POST,
                $_FILES['school_logo'] ?? null
            );
            $_SESSION['flash_success'] = t('system_settings_saved');
        } catch (Throwable $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }
    }
    $redirectTab = in_array($_POST['redirect_tab'] ?? '', ['school', 'users', 'language', 'profile'], true)
        ? $_POST['redirect_tab']
        : 'school';
    $redirectUrl = route('pages/admin/settings.php') . '?tab=' . urlencode($redirectTab);
    if ($redirectTab === 'users' && $_SESSION['user']['role'] === 'admin') {
        $q = trim($_POST['redirect_q'] ?? $_GET['q'] ?? '');
        $role = $_POST['redirect_role'] ?? $_GET['role'] ?? '';
        $page = max(1, (int)($_POST['redirect_page'] ?? $_GET['page'] ?? 1));
        $params = ['tab' => 'users'];
        if ($page > 1) {
            $params['page'] = $page;
        }
        if ($q !== '') {
            $params['q'] = $q;
        }
        if ($role !== '') {
            $params['role'] = $role;
        }
        $redirectUrl = route('pages/admin/settings.php') . '?' . http_build_query($params);
    }
    header('Location: ' . $redirectUrl);
    exit;
}

$users = [];
$totalUsersAll = 0;
$totalUsersFiltered = 0;
$currentPage = 1;
$totalPages = 1;
$offset = 0;
$userSearch = '';
$userRoleFilter = '';
$allowedRoles = [];

if ($_SESSION['user']['role'] === 'admin') {
    $perPage = 10;
    $userSearch = trim($_GET['q'] ?? '');
    $userRoleFilter = $_GET['role'] ?? '';
    $allowedRoles = ['admin', 'kepala_sekolah', 'guru', 'siswa'];
    if ($userRoleFilter !== '' && !in_array($userRoleFilter, $allowedRoles, true)) {
        $userRoleFilter = '';
    }

    $totalUsersAll = (int) $pdo->query('SELECT COUNT(*) FROM pengguna')->fetchColumn();

    $countSql = 'SELECT COUNT(*) FROM pengguna WHERE 1=1';
    $listSql = 'SELECT id, name, email, role FROM pengguna WHERE 1=1';
    $params = [];
    if ($userSearch !== '') {
        $countSql .= ' AND (name LIKE ? OR email LIKE ?)';
        $listSql .= ' AND (name LIKE ? OR email LIKE ?)';
        $like = '%' . $userSearch . '%';
        $params[] = $like;
        $params[] = $like;
    }
    if ($userRoleFilter !== '') {
        $countSql .= ' AND role = ?';
        $listSql .= ' AND role = ?';
        $params[] = $userRoleFilter;
    }

    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalUsersFiltered = (int) $countStmt->fetchColumn();

    $currentPage = max(1, (int)($_GET['page'] ?? 1));
    $totalPages = max(1, (int) ceil($totalUsersFiltered / $perPage));
    $currentPage = min($currentPage, $totalPages);
    $offset = ($currentPage - 1) * $perPage;

    $listSql .= ' ORDER BY name LIMIT ? OFFSET ?';
    $listStmt = $pdo->prepare($listSql);
    $i = 1;
    foreach ($params as $p) {
        $listStmt->bindValue($i++, $p);
    }
    $listStmt->bindValue($i++, $perPage, PDO::PARAM_INT);
    $listStmt->bindValue($i, $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $users = $listStmt->fetchAll();
}

$buildUsersPageUrl = static function (int $page) use ($userSearch, $userRoleFilter): string {
    $params = ['tab' => 'users'];
    if ($page > 1) {
        $params['page'] = $page;
    }
    if ($userSearch !== '') {
        $params['q'] = $userSearch;
    }
    if ($userRoleFilter !== '') {
        $params['role'] = $userRoleFilter;
    }

    return route('pages/admin/settings.php') . '?' . http_build_query($params);
};

$settingsTab = $_GET['tab'] ?? '';
if (!in_array($settingsTab, ['school', 'users', 'language', 'profile'], true)) {
    $settingsTab = '';
}
$isSchoolAdmin = in_array($_SESSION['user']['role'], ['admin', 'kepala_sekolah'], true);
if ($_SESSION['user']['role'] !== 'admin' && $settingsTab === 'users') {
    $settingsTab = $isSchoolAdmin ? 'school' : 'profile';
}
if (!$isSchoolAdmin && $settingsTab === 'school') {
    $settingsTab = 'profile';
}
if ($settingsTab === '') {
    $settingsTab = $isSchoolAdmin ? 'school' : 'profile';
}

$activeYear = $pdo->query('SELECT name FROM tahun_akademik WHERE is_active=1 ORDER BY id DESC LIMIT 1')->fetch();
$branding = SchoolSettings::getBranding($pdo);
$defaultPassword = SchoolSettings::get($pdo, 'default_password', 'password123');
$raportDeadline = SchoolSettings::get($pdo, 'raport_deadline', '2026-06-20');

$roleBadgeClass = static function (string $role): string {
    return match ($role) {
        'admin' => 'bg-violet-100 text-violet-800 dark:bg-violet-900/40 dark:text-violet-200',
        'kepala_sekolah' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-200',
        'guru' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200',
        'siswa' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200',

        default => 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200',
    };
};

$title = t('settings');
ob_start();
?>
<div class="max-w-6xl mx-auto">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <h1 class="text-xl font-semibold text-slate-800 dark:text-slate-100"><?php echo t('settings'); ?></h1>
        <?php if ($_SESSION['user']['role'] === 'admin'): ?>
        <a href="<?php echo route('pages/admin/users.php'); ?>" class="text-sm text-cyan-600 dark:text-cyan-400 hover:underline">
            <?php echo t('manage_users_full'); ?> →
        </a>
        <?php endif; ?>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap gap-1 p-1 mb-6 bg-slate-100 dark:bg-slate-900/60 rounded-xl border border-slate-200 dark:border-slate-700 w-fit max-w-full">
        <?php if ($isSchoolAdmin): ?>
        <button type="button" data-settings-tab="school" class="settings-tab <?php echo $settingsTab === 'school' ? 'active' : ''; ?> px-4 py-2 rounded-lg text-sm font-medium transition-colors">
            🏫 <?php echo t('settings_tab_school'); ?>
        </button>
        <?php endif; ?>
        <?php if ($_SESSION['user']['role'] === 'admin'): ?>
        <button type="button" data-settings-tab="users" class="settings-tab <?php echo $settingsTab === 'users' ? 'active' : ''; ?> px-4 py-2 rounded-lg text-sm font-medium transition-colors">
            👥 <?php echo t('settings_tab_users'); ?>
            <span class="ml-1 text-xs opacity-70"><?php echo $totalUsersAll; ?></span>
        </button>
        <?php endif; ?>
        <button type="button" data-settings-tab="language" class="settings-tab <?php echo $settingsTab === 'language' ? 'active' : ''; ?> px-4 py-2 rounded-lg text-sm font-medium transition-colors">
            🌐 <?php echo t('settings_tab_language'); ?>
        </button>
        <button type="button" data-settings-tab="profile" class="settings-tab <?php echo $settingsTab === 'profile' ? 'active' : ''; ?> px-4 py-2 rounded-lg text-sm font-medium transition-colors">
            👤 <?php echo t('settings_tab_profile'); ?>
        </button>
    </div>

    <!-- Tab: School -->
    <?php if ($isSchoolAdmin): ?>
    <div id="panel-school" class="settings-panel <?php echo $settingsTab !== 'school' ? 'hidden' : ''; ?>">
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-gradient-to-r from-cyan-50/80 to-blue-50/50 dark:from-cyan-950/30 dark:to-blue-950/20">
                <h2 class="font-semibold text-slate-800 dark:text-slate-100"><?php echo t('school_identity'); ?></h2>
                <p class="text-sm text-slate-600 dark:text-slate-400 mt-0.5"><?php echo t('school_name_hint'); ?></p>
            </div>
            <div class="p-5">
                <form method="post" enctype="multipart/form-data" class="grid lg:grid-cols-[minmax(180px,220px)_1fr] gap-8">
                    <?php echo CSRFProtection::tokenField(); ?>
                    <input type="hidden" name="action" value="system_settings" />

                    <div class="flex flex-col items-center gap-4 lg:sticky lg:top-24 self-start">
                        <div class="w-40 h-40 rounded-2xl border-2 border-dashed border-cyan-300/60 dark:border-cyan-700/50 flex items-center justify-center bg-slate-50 dark:bg-slate-900/50 overflow-hidden shadow-inner">
                            <?php if ($branding['logo_url']): ?>
                            <img src="<?php echo htmlspecialchars($branding['logo_url']); ?>?v=<?php echo time(); ?>" alt="" class="max-w-full max-h-full object-contain p-3" id="logoPreview" />
                            <?php else: ?>
                            <span class="text-5xl opacity-40" id="logoPlaceholder">🏫</span>
                            <img src="" alt="" class="hidden max-w-full max-h-full object-contain p-3" id="logoPreview" />
                            <?php endif; ?>
                        </div>
                        <div class="w-full space-y-2">
                            <label class="block">
                                <span class="text-xs font-medium text-slate-600 dark:text-slate-400 uppercase tracking-wide"><?php echo t('school_logo'); ?></span>
                                <input type="file" name="school_logo" accept="image/jpeg,image/png,image/webp,image/gif"
                                    class="mt-1 text-xs w-full file:mr-2 file:py-1.5 file:px-2.5 file:rounded-md file:border-0 file:bg-cyan-600 file:text-white"
                                    onchange="previewLogo(this)" />
                            </label>
                            <p class="text-[11px] text-slate-500 leading-snug"><?php echo t('school_logo_hint'); ?></p>
                            <?php if ($branding['logo_url']): ?>
                            <label class="flex items-center gap-2 text-xs text-red-600 dark:text-red-400 cursor-pointer">
                                <input type="checkbox" name="remove_logo" value="1" class="rounded border-red-300" />
                                <?php echo t('remove_school_logo'); ?>
                            </label>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300"><?php echo t('school_name'); ?></label>
                            <input name="school_name" type="text" required
                                class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2.5 w-full bg-white dark:bg-slate-900"
                                value="<?php echo htmlspecialchars($branding['name']); ?>" />
                        </div>
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300"><?php echo t('school_address'); ?></label>
                            <input name="school_address" type="text"
                                class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2.5 w-full bg-white dark:bg-slate-900"
                                value="<?php echo htmlspecialchars($branding['address']); ?>" />
                        </div>
                        <div class="grid sm:grid-cols-2 gap-4">
                            <div>
                                <label class="text-sm font-medium text-slate-700 dark:text-slate-300"><?php echo t('school_city'); ?></label>
                                <input name="school_city" type="text" class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2.5 w-full bg-white dark:bg-slate-900"
                                    value="<?php echo htmlspecialchars($branding['city']); ?>" />
                            </div>
                            <div>
                                <label class="text-sm font-medium text-slate-700 dark:text-slate-300"><?php echo t('school_npsn'); ?></label>
                                <input name="school_npsn" type="text" class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2.5 w-full bg-white dark:bg-slate-900"
                                    value="<?php echo htmlspecialchars($branding['npsn']); ?>" />
                            </div>
                        </div>
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300"><?php echo t('school_principal_title'); ?></label>
                            <input name="school_principal_title" type="text" class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2.5 w-full bg-white dark:bg-slate-900"
                                value="<?php echo htmlspecialchars($branding['principal_title']); ?>" />
                        </div>
                        <div class="grid sm:grid-cols-3 gap-4 p-4 rounded-lg bg-slate-50 dark:bg-slate-900/40 border border-slate-100 dark:border-slate-700">
                            <div>
                                <label class="text-sm font-medium text-slate-600 dark:text-slate-400"><?php echo t('academic_year'); ?></label>
                                <input type="text" readonly class="mt-1 border-0 bg-transparent px-0 py-1 w-full text-slate-800 dark:text-slate-200 font-medium"
                                    value="<?php echo htmlspecialchars($activeYear['name'] ?? '-'); ?>" />
                                <p class="text-xs text-slate-500"><?php echo t('manage_in_academic_menu'); ?></p>
                            </div>
                            <div>
                                <label class="text-sm font-medium text-slate-600 dark:text-slate-400"><?php echo t('default_password'); ?></label>
                                <input name="default_password" type="text" class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 w-full bg-white dark:bg-slate-900"
                                    value="<?php echo htmlspecialchars($defaultPassword); ?>" />
                            </div>
                            <div>
                                <label class="text-sm font-medium text-slate-600 dark:text-slate-400"><?php echo t('raport_deadline'); ?></label>
                                <input name="raport_deadline" type="date" required class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 w-full bg-white dark:bg-slate-900 text-sm"
                                    value="<?php echo htmlspecialchars($raportDeadline); ?>" />
                            </div>
                        </div>
                        <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-cyan-600 text-white rounded-lg hover:from-blue-700 hover:to-cyan-700 font-medium text-sm shadow-sm">
                            <?php echo t('save_school_settings'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Tab: Users -->
    <?php if ($_SESSION['user']['role'] === 'admin'): ?>
    <div id="panel-users" class="settings-panel hidden">
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-slate-800 dark:text-slate-100"><?php echo t('user_management'); ?></h2>
                    <?php if ($totalUsersFiltered > 0): ?>
                    <p class="text-sm text-slate-500">
                        <?php echo t('showing_users_range', [
                            'from' => $offset + 1,
                            'to' => min($offset + $perPage, $totalUsersFiltered),
                            'total' => $totalUsersFiltered,
                        ]); ?>
                    </p>
                    <?php else: ?>
                    <p class="text-sm text-slate-500"><?php echo t('users_count', ['count' => 0]); ?></p>
                    <?php endif; ?>
                </div>
                <form method="get" class="flex flex-wrap gap-2 w-full sm:w-auto items-center">
                    <input type="hidden" name="tab" value="users" />
                    <input type="search" name="q" value="<?php echo htmlspecialchars($userSearch); ?>"
                        placeholder="<?php echo htmlspecialchars(t('search_users_placeholder')); ?>"
                        class="flex-1 min-w-[180px] sm:w-52 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-slate-900" />
                    <select name="role" class="border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-slate-900">
                        <option value=""><?php echo t('all_roles'); ?></option>
                        <?php foreach ($allowedRoles as $r): ?>
                        <option value="<?php echo $r; ?>" <?php echo $userRoleFilter === $r ? 'selected' : ''; ?>><?php echo t($r); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="px-3 py-2 text-sm rounded-lg bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 whitespace-nowrap">
                        <?php echo t('filter'); ?>
                    </button>
                    <?php if ($userSearch !== '' || $userRoleFilter !== ''): ?>
                    <a href="<?php echo htmlspecialchars(route('pages/admin/settings.php') . '?tab=users'); ?>" class="px-3 py-2 text-sm text-slate-600 dark:text-slate-400 hover:underline whitespace-nowrap"><?php echo t('reset'); ?></a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-900/60 text-slate-600 dark:text-slate-400 text-left">
                        <tr>
                            <th class="px-5 py-3 font-medium"><?php echo t('name'); ?></th>
                            <th class="px-5 py-3 font-medium hidden md:table-cell">Email</th>
                            <th class="px-5 py-3 font-medium w-36"><?php echo t('role'); ?></th>
                            <th class="px-5 py-3 font-medium text-right w-44"><?php echo t('actions'); ?></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="4" class="px-5 py-10 text-center text-slate-500"><?php echo t('no_data'); ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php foreach ($users as $user): ?>
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-700/30 transition-colors">
                            <td class="px-5 py-3">
                                <div class="font-medium text-slate-800 dark:text-slate-100"><?php echo htmlspecialchars($user['name']); ?></div>
                                <div class="text-xs text-slate-500 md:hidden truncate max-w-[200px]"><?php echo htmlspecialchars($user['email']); ?></div>
                            </td>
                            <td class="px-5 py-3 text-slate-600 dark:text-slate-400 hidden md:table-cell"><?php echo htmlspecialchars($user['email']); ?></td>
                            <td class="px-5 py-3">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium <?php echo $roleBadgeClass($user['role']); ?>">
                                    <?php echo t($user['role']); ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                <button type="button" onclick='editUser(<?php echo json_encode($user, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                                    class="px-2.5 py-1 text-xs rounded-md bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-600 mr-1">
                                    <?php echo t('edit'); ?>
                                </button>
                                <button type="button" onclick="changePassword(<?php echo (int) $user['id']; ?>)"
                                    class="px-2.5 py-1 text-xs rounded-md bg-amber-50 dark:bg-amber-900/30 text-amber-800 dark:text-amber-200 hover:bg-amber-100 dark:hover:bg-amber-900/50">
                                    <?php echo t('change_password'); ?>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
            <div class="px-5 py-4 border-t border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    <?php echo t('page_of', ['current' => $currentPage, 'total' => $totalPages]); ?>
                </p>
                <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
                    <?php if ($currentPage > 1): ?>
                    <a href="<?php echo htmlspecialchars($buildUsersPageUrl($currentPage - 1)); ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">← <?php echo t('previous'); ?></a>
                    <?php else: ?>
                    <span class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 text-sm text-slate-400 cursor-not-allowed">← <?php echo t('previous'); ?></span>
                    <?php endif; ?>

                    <?php
                    $windowStart = max(1, $currentPage - 2);
                    $windowEnd = min($totalPages, $currentPage + 2);
                    if ($windowStart > 1): ?>
                    <a href="<?php echo htmlspecialchars($buildUsersPageUrl(1)); ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">1</a>
                    <?php if ($windowStart > 2): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
                    <?php endif; ?>

                    <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
                    <?php if ($p === $currentPage): ?>
                    <span class="px-3 py-1.5 rounded-lg bg-cyan-600 text-white text-sm font-medium"><?php echo $p; ?></span>
                    <?php else: ?>
                    <a href="<?php echo htmlspecialchars($buildUsersPageUrl($p)); ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><?php echo $p; ?></a>
                    <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($windowEnd < $totalPages): ?>
                    <?php if ($windowEnd < $totalPages - 1): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
                    <a href="<?php echo htmlspecialchars($buildUsersPageUrl($totalPages)); ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><?php echo $totalPages; ?></a>
                    <?php endif; ?>

                    <?php if ($currentPage < $totalPages): ?>
                    <a href="<?php echo htmlspecialchars($buildUsersPageUrl($currentPage + 1)); ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><?php echo t('next'); ?> →</a>
                    <?php else: ?>
                    <span class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 text-sm text-slate-400 cursor-not-allowed"><?php echo t('next'); ?> →</span>
                    <?php endif; ?>
                </nav>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Tab: Language -->
    <div id="panel-language" class="settings-panel <?php echo $settingsTab !== 'language' ? 'hidden' : ''; ?>">
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm p-5 max-w-lg">
            <h2 class="font-semibold text-slate-800 dark:text-slate-100 mb-1"><?php echo t('language_settings'); ?></h2>
            <p class="text-sm text-slate-500 mb-4"><?php echo t('select_language'); ?></p>
            <div class="grid sm:grid-cols-2 gap-3">
                <?php foreach (getAvailableLanguages() as $code => $lang): ?>
                <a href="<?php echo $code === getCurrentLanguage() ? '#' : route('pages/language_switch.php?lang=' . $code); ?>"
                   class="relative flex flex-col items-center gap-2 p-5 rounded-xl border-2 transition-all <?php echo $code === getCurrentLanguage()
                       ? 'border-cyan-500 bg-cyan-50 dark:bg-cyan-950/40 pointer-events-none'
                       : 'border-slate-200 dark:border-slate-600 hover:border-cyan-400 hover:bg-slate-50 dark:hover:bg-slate-700/50'; ?>">
                    <span class="text-3xl"><?php echo $lang['flag']; ?></span>
                    <span class="font-medium text-slate-800 dark:text-slate-100"><?php echo $lang['name']; ?></span>
                    <?php if ($code === getCurrentLanguage()): ?>
                    <span class="absolute top-2 right-2 text-[10px] uppercase tracking-wide font-semibold text-cyan-700 dark:text-cyan-300 bg-cyan-100 dark:bg-cyan-900/50 px-2 py-0.5 rounded-full"><?php echo t('current'); ?></span>
                    <?php else: ?>
                    <span class="text-xs text-cyan-600 dark:text-cyan-400"><?php echo t('switch'); ?> →</span>
                    <?php endif; ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Tab: Profile -->
    <div id="panel-profile" class="settings-panel <?php echo $settingsTab !== 'profile' ? 'hidden' : ''; ?>">
        <div class="grid md:grid-cols-2 gap-6">
            <!-- Edit Profile -->
            <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-gradient-to-r from-cyan-50/80 to-blue-50/50 dark:from-cyan-950/30 dark:to-blue-950/20">
                    <h2 class="font-semibold text-slate-800 dark:text-slate-100"><?php echo t('profile'); ?></h2>
                    <p class="text-sm text-slate-600 dark:text-slate-400 mt-0.5"><?php echo t('user_settings'); ?></p>
                </div>
                <div class="p-5">
                    <form method="post" class="space-y-4">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="update_own_profile" />
                        <input type="hidden" name="redirect_tab" value="profile" />
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300"><?php echo t('name'); ?></label>
                            <input name="name" type="text" required
                                class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2.5 w-full bg-white dark:bg-slate-900"
                                value="<?php echo htmlspecialchars($_SESSION['user']['name'] ?? ''); ?>" />
                        </div>
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300">Email</label>
                            <input name="email" type="email" required
                                class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2.5 w-full bg-white dark:bg-slate-900"
                                value="<?php echo htmlspecialchars($_SESSION['user']['email'] ?? ''); ?>" />
                        </div>
                        <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-cyan-600 text-white rounded-lg hover:from-blue-700 hover:to-cyan-700 font-medium text-sm shadow-sm">
                            <?php echo t('save'); ?>
                        </button>
                    </form>
                </div>
            </div>

            <!-- Change Password -->
            <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-gradient-to-r from-cyan-50/80 to-blue-50/50 dark:from-cyan-950/30 dark:to-blue-950/20">
                    <h2 class="font-semibold text-slate-800 dark:text-slate-100"><?php echo t('change_password'); ?></h2>
                    <p class="text-sm text-slate-600 dark:text-slate-400 mt-0.5"><?php echo t('change_password_title'); ?></p>
                </div>
                <div class="p-5">
                    <form method="post" class="space-y-4">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="action" value="update_own_password" />
                        <input type="hidden" name="redirect_tab" value="profile" />
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300"><?php echo t('new_password'); ?></label>
                            <input name="new_password" type="password" required minlength="8"
                                class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2.5 w-full bg-white dark:bg-slate-900" />
                        </div>
                        <div>
                            <label class="text-sm font-medium text-slate-700 dark:text-slate-300"><?php echo t('confirm_new_password'); ?></label>
                            <input name="confirm_new_password" type="password" required minlength="8"
                                class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2.5 w-full bg-white dark:bg-slate-900" />
                        </div>
                        <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-cyan-600 text-white rounded-lg hover:from-blue-700 hover:to-cyan-700 font-medium text-sm shadow-sm">
                            <?php echo t('change_password'); ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.settings-tab { color: rgb(100 116 139); }
.settings-tab:hover { color: rgb(51 65 85); background: rgb(255 255 255 / 0.6); }
.dark .settings-tab:hover { color: rgb(226 232 240); background: rgb(30 41 59 / 0.6); }
.settings-tab.active {
    color: rgb(8 145 178);
    background: white;
    box-shadow: 0 1px 3px rgb(0 0 0 / 0.08);
}
.dark .settings-tab.active {
    color: rgb(34 211 238);
    background: rgb(30 41 59);
}
</style>

<!-- Modals unchanged structure -->
<div id="editUserModal" class="fixed inset-0 bg-black/50 hidden z-50 backdrop-blur-sm">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white dark:bg-slate-800 rounded-xl p-6 w-full max-w-md border border-slate-200 dark:border-slate-700 shadow-xl">
            <h3 class="text-lg font-semibold mb-4 text-slate-800 dark:text-slate-100"><?php echo t('edit_user'); ?></h3>
            <form method="post" id="editUserForm">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" value="update_profile" />
                <input type="hidden" name="user_id" id="editUserId" />
                <input type="hidden" name="redirect_tab" value="users" />
                <input type="hidden" name="redirect_q" value="<?php echo htmlspecialchars($userSearch); ?>" />
                <input type="hidden" name="redirect_role" value="<?php echo htmlspecialchars($userRoleFilter); ?>" />
                <input type="hidden" name="redirect_page" value="<?php echo (int) $currentPage; ?>" />
                <div class="grid gap-3">
                    <div>
                        <label class="text-sm text-slate-700 dark:text-slate-300"><?php echo t('name'); ?></label>
                        <input name="name" id="editUserName" class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 w-full bg-white dark:bg-slate-900" required />
                    </div>
                    <div>
                        <label class="text-sm text-slate-700 dark:text-slate-300">Email</label>
                        <input name="email" id="editUserEmail" type="email" class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 w-full bg-white dark:bg-slate-900" required />
                    </div>
                </div>
                <div class="flex gap-2 mt-5">
                    <button type="submit" class="flex-1 px-3 py-2 bg-cyan-600 text-white rounded-lg hover:bg-cyan-700"><?php echo t('save'); ?></button>
                    <button type="button" onclick="closeEditUserModal()" class="px-3 py-2 bg-slate-200 dark:bg-slate-700 rounded-lg"><?php echo t('cancel'); ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="changePasswordModal" class="fixed inset-0 bg-black/50 hidden z-50 backdrop-blur-sm">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white dark:bg-slate-800 rounded-xl p-6 w-full max-w-md border border-slate-200 dark:border-slate-700 shadow-xl">
            <h3 class="text-lg font-semibold mb-4 text-slate-800 dark:text-slate-100"><?php echo t('change_password'); ?></h3>
            <form method="post" id="changePasswordForm">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" value="update_password" />
                <input type="hidden" name="user_id" id="changePasswordUserId" />
                <input type="hidden" name="redirect_tab" value="users" />
                <input type="hidden" name="redirect_q" value="<?php echo htmlspecialchars($userSearch); ?>" />
                <input type="hidden" name="redirect_role" value="<?php echo htmlspecialchars($userRoleFilter); ?>" />
                <input type="hidden" name="redirect_page" value="<?php echo (int) $currentPage; ?>" />
                <div>
                    <label class="text-sm text-slate-700 dark:text-slate-300"><?php echo t('new_password'); ?></label>
                    <input name="new_password" type="password" class="mt-1 border border-slate-300 dark:border-slate-600 rounded-lg px-3 py-2 w-full bg-white dark:bg-slate-900" required />
                </div>
                <div class="flex gap-2 mt-5">
                    <button type="submit" class="flex-1 px-3 py-2 bg-amber-600 text-white rounded-lg hover:bg-amber-700"><?php echo t('change_password'); ?></button>
                    <button type="button" onclick="closeChangePasswordModal()" class="px-3 py-2 bg-slate-200 dark:bg-slate-700 rounded-lg"><?php echo t('cancel'); ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    var tabs = document.querySelectorAll('.settings-tab');
    var panels = {
        <?php if ($isSchoolAdmin): ?>
        school: document.getElementById('panel-school'),
        <?php endif; ?>
        <?php if ($_SESSION['user']['role'] === 'admin'): ?>
        users: document.getElementById('panel-users'),
        <?php endif; ?>
        language: document.getElementById('panel-language'),
        profile: document.getElementById('panel-profile')
    };

    var serverTab = <?php echo json_encode($settingsTab); ?>;

    function showTab(name) {
        tabs.forEach(function (t) {
            t.classList.toggle('active', t.getAttribute('data-settings-tab') === name);
        });
        Object.keys(panels).forEach(function (key) {
            if (panels[key]) panels[key].classList.toggle('hidden', key !== name);
        });
        try { localStorage.setItem('settingsTab', name); } catch (e) {}
    }

    tabs.forEach(function (btn) {
        btn.addEventListener('click', function () {
            showTab(btn.getAttribute('data-settings-tab'));
        });
    });

    if (serverTab && panels[serverTab]) {
        showTab(serverTab);
    } else {
        var saved = '';
        try { saved = localStorage.getItem('settingsTab') || ''; } catch (e) {}
        if (saved && panels[saved]) showTab(saved);
    }
})();

function previewLogo(input) {
    if (!input.files || !input.files[0]) return;
    var reader = new FileReader();
    reader.onload = function (e) {
        var img = document.getElementById('logoPreview');
        var ph = document.getElementById('logoPlaceholder');
        if (img) { img.src = e.target.result; img.classList.remove('hidden'); }
        if (ph) ph.classList.add('hidden');
    };
    reader.readAsDataURL(input.files[0]);
}
function editUser(user) {
    document.getElementById('editUserId').value = user.id;
    document.getElementById('editUserName').value = user.name;
    document.getElementById('editUserEmail').value = user.email;
    document.getElementById('editUserModal').classList.remove('hidden');
}
function closeEditUserModal() {
    document.getElementById('editUserModal').classList.add('hidden');
}
function changePassword(userId) {
    document.getElementById('changePasswordUserId').value = userId;
    document.getElementById('changePasswordModal').classList.remove('hidden');
}
function closeChangePasswordModal() {
    document.getElementById('changePasswordModal').classList.add('hidden');
}
document.getElementById('editUserModal').addEventListener('click', function (e) {
    if (e.target === this) closeEditUserModal();
});
document.getElementById('changePasswordModal').addEventListener('click', function (e) {
    if (e.target === this) closeChangePasswordModal();
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
