<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin']);

$defaultPasswordSetting = 'password123';
try {
    $stmtSetting = $pdo->prepare('SELECT setting_value FROM pengaturan_aplikasi WHERE setting_key = ? LIMIT 1');
    $stmtSetting->execute(['default_password']);
    $defaultPasswordSetting = (string)($stmtSetting->fetch()['setting_value'] ?? 'password123');
    if ($defaultPasswordSetting === '') $defaultPasswordSetting = 'password123';
} catch (Throwable $e) {
    // app_settings table may not exist yet
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('pages/admin/users.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = $_POST['role'] ?? 'siswa';
        $password = $_POST['password'] ?? $defaultPasswordSetting;
        if ($name && filter_var($email, FILTER_VALIDATE_EMAIL) && in_array($role, ['admin','kepala_sekolah','guru','siswa'], true)) {
            $dup = $pdo->prepare('SELECT id FROM pengguna WHERE email = ? LIMIT 1');
            $dup->execute([$email]);
            if ($dup->fetch()) {
                $_SESSION['flash_error'] = t('email_already_registered');
            } else {
                $stmt = $pdo->prepare('INSERT INTO pengguna(name, email, password_hash, role) VALUES (?,?,?,?)');
                $stmt->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT), $role]);
                $_SESSION['flash_success'] = t('user_created');
            }
        }
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = $_POST['role'] ?? 'siswa';

        if ($id && $name && filter_var($email, FILTER_VALIDATE_EMAIL) && in_array($role, ['admin','kepala_sekolah','guru','siswa'], true)) {
            $dup = $pdo->prepare('SELECT id FROM pengguna WHERE email = ? AND id != ? LIMIT 1');
            $dup->execute([$email, $id]);
            if ($dup->fetch()) {
                $_SESSION['flash_error'] = t('email_already_registered');
            } else {
                $stmt = $pdo->prepare('UPDATE pengguna SET name = ?, email = ?, role = ? WHERE id = ?');
                $stmt->execute([$name, $email, $role, $id]);
                $_SESSION['flash_success'] = t('user_updated');
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            if ($id == $_SESSION['user']['id']) {
                $_SESSION['flash_error'] = t('cannot_delete_self');
            } else {
                $linked = $pdo->prepare('
                    SELECT 1 FROM siswa WHERE user_id = ?
                    LIMIT 1
                ');
                $linked->execute([$id]);
                if ($linked->fetch()) {
                    $_SESSION['flash_error'] = t('cannot_delete_user_linked');
                } else {
                    $stmt = $pdo->prepare('DELETE FROM pengguna WHERE id = ?');
                    $stmt->execute([$id]);
                    $_SESSION['flash_success'] = t('user_deleted');
                }
            }
        }
    }

    header('Location: ' . route('pages/admin/users.php'));
    exit;
}

$selectedRole = $_GET['role'] ?? '';

$perPage = 10;
$currentPage = max(1, (int)($_GET['page'] ?? 1));

// Build where clause based on selected role
$whereClause = '';
$queryParams = [];
if (in_array($selectedRole, ['guru', 'siswa'], true)) {
    $whereClause = ' WHERE role = ?';
    $queryParams[] = $selectedRole;
}

// Get total users with filter
if ($whereClause !== '') {
    $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM pengguna' . $whereClause);
    $totalStmt->execute($queryParams);
    $totalUsers = (int)$totalStmt->fetchColumn();
} else {
    $totalUsers = (int)$pdo->query('SELECT COUNT(*) FROM pengguna')->fetchColumn();
}

$totalPages = max(1, (int) ceil($totalUsers / $perPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $perPage;

// Get users with filter
$sql = 'SELECT id, name, email, role FROM pengguna';
if ($whereClause !== '') {
    $sql .= $whereClause;
}
$sql .= ' ORDER BY id DESC LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset;

$usersStmt = $pdo->prepare($sql);
$usersStmt->execute($queryParams);
$users = $usersStmt->fetchAll();

$buildPageUrl = static function (int $page) use ($selectedRole): string {
    $params = [];
    if (in_array($selectedRole, ['guru', 'siswa'], true)) {
        $params['role'] = $selectedRole;
    }
    if ($page > 1) {
        $params['page'] = $page;
    }
    
    if (empty($params)) {
        return route('pages/admin/users.php');
    }
    return route('pages/admin/users.php') . '?' . http_build_query($params);
};

$title = t('manage_users');
ob_start();
?>
<h1 class="text-xl font-semibold mb-4"><?php echo t('manage_users'); ?></h1>

<form method="post" class="bg-white border rounded-md p-4 mb-6 grid gap-3">
    <?php echo CSRFProtection::tokenField(); ?>
    <input type="hidden" name="action" value="create" />
    <div class="grid gap-2">
        <label class="text-sm">Nama</label>
        <input name="name" class="border rounded-md px-3 py-1.5" required />
    </div>
    <div class="grid gap-2">
        <label class="text-sm">Email</label>
        <input name="email" type="email" class="border rounded-md px-3 py-1.5" required />
    </div>
    <div class="grid gap-2">
        <label class="text-sm">Peran</label>
        <select name="role" class="border rounded-md px-3 py-1.5">
            <option value="admin">Admin</option>
            <option value="kepala_sekolah">Kepala Sekolah</option>
            <option value="guru">Guru</option>
            <option value="siswa">Siswa</option>

        </select>
    </div>
    <div class="grid gap-2">
        <label class="text-sm">Kata Sandi</label>
        <input name="password" type="text" class="border rounded-md px-3 py-1.5" value="<?php echo htmlspecialchars($defaultPasswordSetting); ?>" />
    </div>
    <button class="rounded-md bg-blue-600 hover:bg-blue-700 text-white px-3 py-2 w-full sm:w-auto">Tambah Pengguna</button>
</form>

<div class="bg-white dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-md">
    <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 font-semibold flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <span><?php echo t('manage_users'); ?> (<?php echo $totalUsers; ?>)</span>
            <form method="get" class="flex items-center gap-1.5 font-normal">
                <select name="role" onchange="this.form.submit()" class="border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 rounded px-2.5 py-1 text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-1 focus:ring-blue-500 outline-none">
                    <option value="">Semua Peran</option>
                    <option value="guru" <?php echo $selectedRole === 'guru' ? 'selected' : ''; ?>>Guru</option>
                    <option value="siswa" <?php echo $selectedRole === 'siswa' ? 'selected' : ''; ?>>Siswa (Murid)</option>
                </select>
            </form>
        </div>
        <?php if ($totalUsers > 0): ?>
        <span class="text-sm font-normal text-slate-500">
            Menampilkan <?php echo $offset + 1; ?>–<?php echo min($offset + $perPage, $totalUsers); ?> dari <?php echo $totalUsers; ?>
        </span>
        <?php endif; ?>
    </div>
    <div class="overflow-x-auto">
    <table class="w-full">
        <thead>
            <tr class="text-left border-b border-slate-200 dark:border-slate-800">
                <th class="px-3 py-2">Nama</th>
                <th class="px-3 py-2">Email</th>
                <th class="px-3 py-2">Peran</th>
                <th class="px-3 py-2">Aksi</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($users)): ?>
            <tr>
                <td colspan="4" class="px-3 py-8 text-center text-slate-500">Tidak ada pengguna.</td>
            </tr>
        <?php endif; ?>
        <?php foreach ($users as $u): ?>
            <tr class="border-b border-slate-200 dark:border-slate-800">
                <td class="px-3 py-2"><?php echo htmlspecialchars($u['name']); ?></td>
                <td class="px-3 py-2"><?php echo htmlspecialchars($u['email']); ?></td>
                <td class="px-3 py-2"><?php echo htmlspecialchars($u['role']); ?></td>
                <td class="px-3 py-2">
                    <div class="flex gap-2">
                        <button onclick="editUser(<?php echo htmlspecialchars(json_encode($u)); ?>)" 
                                class="px-2 py-1 text-xs bg-blue-100 text-blue-700 rounded hover:bg-blue-200">Ubah</button>
                        <?php if ($u['id'] != $_SESSION['user']['id']): ?>
                        <form method="post" data-confirm="Hapus pengguna <?php echo htmlspecialchars($u['name']); ?>?" class="inline">
                            <?php echo CSRFProtection::tokenField(); ?>
                            <input type="hidden" name="action" value="delete" />
                            <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>" />
                            <button class="px-2 py-1 text-xs bg-red-100 text-red-700 rounded hover:bg-red-200">Hapus</button>
                        </form>
                        <?php else: ?>
                        <span class="px-2 py-1 text-xs bg-gray-100 text-gray-500 rounded">Pengguna Saat Ini</span>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
        <div class="text-sm text-slate-600 dark:text-slate-400">
            Halaman <?php echo $currentPage; ?> dari <?php echo $totalPages; ?>
        </div>
        <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
            <?php if ($currentPage > 1): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($currentPage - 1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">← Sebelumnya</a>
            <?php else: ?>
            <span class="px-3 py-1.5 rounded border border-slate-200 dark:border-slate-700 text-sm text-slate-400 cursor-not-allowed">← Sebelumnya</span>
            <?php endif; ?>

            <?php
            $windowStart = max(1, $currentPage - 2);
            $windowEnd = min($totalPages, $currentPage + 2);
            if ($windowStart > 1): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl(1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">1</a>
            <?php if ($windowStart > 2): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
            <?php endif; ?>

            <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
            <?php if ($p === $currentPage): ?>
            <span class="px-3 py-1.5 rounded bg-blue-600 text-white text-sm font-medium"><?php echo $p; ?></span>
            <?php else: ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($p)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><?php echo $p; ?></a>
            <?php endif; ?>
            <?php endfor; ?>

            <?php if ($windowEnd < $totalPages): ?>
            <?php if ($windowEnd < $totalPages - 1): ?><span class="px-2 text-slate-400">…</span><?php endif; ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($totalPages)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><?php echo $totalPages; ?></a>
            <?php endif; ?>

            <?php if ($currentPage < $totalPages): ?>
            <a href="<?php echo htmlspecialchars($buildPageUrl($currentPage + 1)); ?>" class="px-3 py-1.5 rounded border border-slate-300 dark:border-slate-600 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">Berikutnya →</a>
            <?php else: ?>
            <span class="px-3 py-1.5 rounded border border-slate-200 dark:border-slate-700 text-sm text-slate-400 cursor-not-allowed">Berikutnya →</span>
            <?php endif; ?>
        </nav>
    </div>
    <?php endif; ?>
</div>

<!-- Edit Modal -->
<div id="editModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg p-6 w-full max-w-md">
            <h3 class="text-lg font-semibold mb-4">Ubah Pengguna</h3>
            <form method="post" id="editForm">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" value="update" />
                <input type="hidden" name="id" id="editId" />
                <div class="grid gap-3">
                    <div>
                        <label class="text-sm">Nama</label>
                        <input name="name" id="editName" class="border rounded-md px-3 py-1.5 w-full" required />
                    </div>
                    <div>
                        <label class="text-sm">Email</label>
                        <input name="email" id="editEmail" type="email" class="border rounded-md px-3 py-1.5 w-full" required />
                    </div>
                    <div>
                        <label class="text-sm">Peran</label>
                        <select name="role" id="editRole" class="border rounded-md px-3 py-1.5 w-full">
                            <option value="admin">Admin</option>
                            <option value="kepala_sekolah">Kepala Sekolah</option>
                            <option value="guru">Guru</option>
                            <option value="siswa">Siswa</option>

                        </select>
                    </div>
                </div>
                <div class="flex gap-2 mt-4">
                    <button type="submit" class="px-3 py-2 bg-blue-600 text-white rounded">Simpan</button>
                    <button type="button" onclick="closeEditModal()" class="px-3 py-2 bg-gray-300 rounded">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editUser(userData) {
    document.getElementById('editId').value = userData.id;
    document.getElementById('editName').value = userData.name;
    document.getElementById('editEmail').value = userData.email;
    document.getElementById('editRole').value = userData.role;
    document.getElementById('editModal').classList.remove('hidden');
}

function closeEditModal() {
    document.getElementById('editModal').classList.add('hidden');
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';


