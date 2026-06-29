<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin']);
require_once __DIR__ . '/../../config/academic.php';

// Handle CRUD operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('pages/admin/ekskul.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $nama = trim($_POST['nama'] ?? '');
        $jenis = $_POST['jenis'] ?? 'pilihan';
        $pembina = trim($_POST['pembina'] ?? '');
        $lokasi = trim($_POST['lokasi'] ?? '');
        $hari = $_POST['hari'] ?? '';
        $jam = trim($_POST['jam'] ?? '');
        $kategori = $_POST['kategori'] ?? 'lainnya';

        if (!$nama || !$pembina || !$lokasi || !$hari || !$jam) {
            $_SESSION['flash_error'] = 'Semua field wajib harus diisi.';
        } else {
            if ($action === 'create') {
                $stmt = $pdo->prepare("
                    INSERT INTO ekskul (nama, jenis, pembina, lokasi, hari, jam, kategori)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$nama, $jenis, $pembina, $lokasi, $hari, $jam, $kategori]);
                $_SESSION['flash_success'] = 'Ekstrakurikuler berhasil ditambahkan.';
            } else {
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare("
                    UPDATE ekskul 
                    SET nama = ?, jenis = ?, pembina = ?, lokasi = ?, hari = ?, jam = ?, kategori = ?
                    WHERE id = ?
                ");
                $stmt->execute([$nama, $jenis, $pembina, $lokasi, $hari, $jam, $kategori, $id]);
                $_SESSION['flash_success'] = 'Ekstrakurikuler berhasil diperbarui.';
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $pdo->prepare("DELETE FROM ekskul WHERE id = ?");
            $stmt->execute([$id]);
            $_SESSION['flash_success'] = 'Ekstrakurikuler berhasil dihapus beserta seluruh data terkait.';
        }
    }

    header('Location: ' . route('pages/admin/ekskul.php'));
    exit;
}

// Search & filter parameters
$searchQuery = trim($_GET['search'] ?? '');
$filterJenis = $_GET['jenis'] ?? '';

// Build query
$where = [];
$params = [];

if ($searchQuery !== '') {
    $where[] = "nama LIKE ?";
    $params[] = '%' . $searchQuery . '%';
}
if ($filterJenis !== '') {
    $where[] = "jenis = ?";
    $params[] = $filterJenis;
}

$whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$ekskulList = $pdo->prepare("
    SELECT e.*, 
           (SELECT COUNT(*) FROM siswa_ekskul WHERE id_ekskul = e.id) AS total_siswa
    FROM ekskul e
    $whereClause
    ORDER BY e.nama ASC
");
$ekskulList->execute($params);
$ekskuls = $ekskulList->fetchAll();

// Statistics queries
$totalEkskul = (int)$pdo->query("SELECT COUNT(*) FROM ekskul")->fetchColumn();
$wajibCount = (int)$pdo->query("SELECT COUNT(*) FROM ekskul WHERE jenis = 'wajib'")->fetchColumn();
$pilihanCount = (int)$pdo->query("SELECT COUNT(*) FROM ekskul WHERE jenis = 'pilihan'")->fetchColumn();
$totalStudentsEnrolled = (int)$pdo->query("SELECT COUNT(DISTINCT id_siswa) FROM siswa_ekskul")->fetchColumn();

// Helper category icons
if (!function_exists('getCategoryIcon')) {
    function getCategoryIcon(string $kategori, string $ekskulName): string {
        $kategori = strtolower($kategori);
        $name = strtolower($ekskulName);
        
        if ($kategori === 'pramuka' || strpos($name, 'pramuka') !== false) {
            return '<svg class="w-6 h-6 text-orange-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 2L2 22l10-6 10 6L12 2z"/></svg>';
        }
        if ($kategori === 'seni' || strpos($name, 'musik') !== false || strpos($name, 'suara') !== false || strpos($name, 'tari') !== false) {
            return '<svg class="w-6 h-6 text-purple-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19V6l12-3v13M9 10l12-3M9 19c0 1.657-1.343 3-3 3s-3-1.343-3-3 1.343-3 3-3 3 1.343 3 3zm12-3c0 1.657-1.343 3-3 3s-3-1.343-3-3 1.343-3 3-3 3 1.343 3 3z"/></svg>';
        }
        if ($kategori === 'olahraga' || strpos($name, 'basket') !== false || strpos($name, 'bola') !== false || strpos($name, 'futsal') !== false || strpos($name, 'bulutangkis') !== false) {
            return '<svg class="w-6 h-6 text-blue-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M6.2 6.2a8 8 0 0 1 11.6 0M6.2 17.8a8 8 0 0 0 11.6 0M2 12h20M12 2v20"/></svg>';
        }
        if ($kategori === 'bahasa' || strpos($name, 'english') !== false || strpos($name, 'debat') !== false || strpos($name, 'jurnalistik') !== false) {
            return '<svg class="w-6 h-6 text-emerald-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>';
        }
        if ($kategori === 'teknologi' || strpos($name, 'robot') !== false || strpos($name, 'komputer') !== false || strpos($name, 'coding') !== false) {
            return '<svg class="w-6 h-6 text-pink-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="2" stroke-linecap="round" stroke-linejoin="round"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 9h6v6H9V9zM9 1v3M15 1v3M9 20v3M15 20v3M20 9h3M20 15h3M1 9h3M1 15h3"/></svg>';
        }
        return '<svg class="w-6 h-6 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>';
    }
}

$title = 'Kelola Ekstrakurikuler';
ob_start();
?>

<div class="space-y-6">
    <!-- Header Section -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 pb-5">
        <div>
            <h1 class="text-3xl font-extrabold text-slate-800 dark:text-slate-100 tracking-tight flex items-center gap-2">
                <span>⚽</span> <?php echo htmlspecialchars($title); ?>
            </h1>
            <p class="text-slate-500 dark:text-slate-400 mt-1">
                Kelola daftar induk, pembina, jadwal latihan, dan lokasi kegiatan ekstrakurikuler.
            </p>
        </div>
        <div>
            <button onclick="openAddModal()" class="px-4 py-2.5 text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white rounded-xl shadow-sm transition duration-150">
                ➕ Tambah Ekstrakurikuler
            </button>
        </div>
    </div>

    <!-- Quick Stats Grid -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- 1. Total -->
        <div class="bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/40 dark:border-slate-800/40 p-5 rounded-2xl shadow-sm">
            <span class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block">Total Kegiatan</span>
            <div class="flex items-baseline gap-2 mt-2">
                <span class="text-3xl font-extrabold text-slate-800 dark:text-slate-200"><?php echo $totalEkskul; ?></span>
                <span class="text-xs text-slate-400">ekskul</span>
            </div>
        </div>

        <!-- 2. Wajib -->
        <div class="bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/40 dark:border-slate-800/40 p-5 rounded-2xl shadow-sm">
            <span class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block">Jenis Wajib</span>
            <div class="flex items-baseline gap-2 mt-2">
                <span class="text-3xl font-extrabold text-violet-600 dark:text-violet-400"><?php echo $wajibCount; ?></span>
                <span class="text-xs text-slate-400">ekskul</span>
            </div>
        </div>

        <!-- 3. Pilihan -->
        <div class="bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/40 dark:border-slate-800/40 p-5 rounded-2xl shadow-sm">
            <span class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block">Jenis Pilihan</span>
            <div class="flex items-baseline gap-2 mt-2">
                <span class="text-3xl font-extrabold text-blue-600 dark:text-blue-400"><?php echo $pilihanCount; ?></span>
                <span class="text-xs text-slate-400">ekskul</span>
            </div>
        </div>

        <!-- 4. Enrollments -->
        <div class="bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/40 dark:border-slate-800/40 p-5 rounded-2xl shadow-sm">
            <span class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block">Siswa Berpartisipasi</span>
            <div class="flex items-baseline gap-2 mt-2">
                <span class="text-3xl font-extrabold text-emerald-600 dark:text-emerald-400"><?php echo $totalStudentsEnrolled; ?></span>
                <span class="text-xs text-slate-400">orang</span>
            </div>
        </div>
    </div>

    <!-- Filters Section -->
    <div class="bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border border-slate-200/40 dark:border-slate-800/40 p-5 rounded-2xl shadow-sm">
        <form method="get" class="flex flex-col sm:flex-row items-center gap-4">
            <div class="flex-1 w-full relative">
                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                    🔍
                </span>
                <input type="text" name="search" value="<?php echo htmlspecialchars($searchQuery); ?>" placeholder="Cari nama ekstrakurikuler..." class="w-full border border-slate-350 dark:border-slate-700 rounded-xl pl-10 pr-4 py-2 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none transition duration-150" />
            </div>

            <div class="w-full sm:w-48">
                <select name="jenis" onchange="this.form.submit()" class="w-full border border-slate-350 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none transition duration-150">
                    <option value="">Semua Jenis</option>
                    <option value="wajib" <?php echo $filterJenis === 'wajib' ? 'selected' : ''; ?>>Wajib</option>
                    <option value="pilihan" <?php echo $filterJenis === 'pilihan' ? 'selected' : ''; ?>>Pilihan</option>
                </select>
            </div>
            
            <?php if ($searchQuery !== '' || $filterJenis !== ''): ?>
                <a href="<?php echo route('pages/admin/ekskul.php'); ?>" class="text-xs text-slate-500 hover:text-slate-850 dark:text-slate-400 dark:hover:text-slate-200 underline">
                    Reset Filter
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Extracurricular Card Grid -->
    <?php if (empty($ekskuls)): ?>
        <div class="bg-white dark:bg-slate-800/40 border border-slate-200 dark:border-slate-700/60 rounded-2xl p-12 text-center text-slate-500 space-y-3 shadow-sm">
            <div class="flex justify-center">
                <span class="text-4xl opacity-30">⚽</span>
            </div>
            <p class="font-semibold text-lg text-slate-700 dark:text-slate-300">Tidak ada ekstrakurikuler</p>
            <p class="text-sm">Silakan buat baru untuk menambahkan data ekstrakurikuler.</p>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <?php foreach ($ekskuls as $ek): ?>
                <div class="bg-white/60 dark:bg-slate-800/40 backdrop-blur-md border border-slate-200/50 dark:border-slate-700/50 rounded-2xl p-6 shadow-sm hover:shadow-md transition duration-300 relative flex flex-col justify-between">
                    <div>
                        <!-- Header Details -->
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="p-2.5 bg-slate-100 dark:bg-slate-800 rounded-xl">
                                    <?php echo getCategoryIcon($ek['kategori'] ?? '', $ek['nama']); ?>
                                </div>
                                <div>
                                    <h3 class="font-bold text-base text-slate-800 dark:text-slate-100 leading-tight"><?php echo htmlspecialchars($ek['nama']); ?></h3>
                                    <span class="text-[10px] text-slate-400 font-bold uppercase mt-1 block tracking-wider"><?php echo htmlspecialchars($ek['kategori']); ?></span>
                                </div>
                            </div>
                            
                            <!-- Badges -->
                            <div class="flex flex-col gap-1 items-end">
                                <?php if ($ek['jenis'] === 'wajib'): ?>
                                    <span class="inline-flex h-fit items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-violet-50 text-violet-750 dark:bg-violet-955/20 dark:text-violet-400 border border-violet-200/30 dark:border-violet-800/30">
                                        Wajib
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex h-fit items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-50 text-blue-755 dark:bg-blue-955/20 dark:text-blue-400 border border-blue-200/30 dark:border-blue-800/30">
                                        Pilihan
                                    </span>
                                <?php endif; ?>
                                <span class="inline-flex h-fit items-center px-2 py-0.5 rounded-full text-[9px] font-bold bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400 border border-slate-200/30 dark:border-slate-700/30">
                                    <?php echo (int)$ek['total_siswa']; ?> Siswa
                                </span>
                            </div>
                        </div>

                        <!-- Details Body -->
                        <div class="mt-5 space-y-2 text-xs text-slate-500 dark:text-slate-455 border-t border-slate-100 dark:border-slate-800 pt-4">
                            <div class="flex justify-between">
                                <span>Pembina</span>
                                <span class="font-semibold text-slate-755 dark:text-slate-300"><?php echo htmlspecialchars($ek['pembina']); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span>Lokasi</span>
                                <span class="font-semibold text-slate-755 dark:text-slate-300"><?php echo htmlspecialchars($ek['lokasi']); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span>Jadwal Latihan</span>
                                <span class="font-semibold text-slate-755 dark:text-slate-300"><?php echo htmlspecialchars($ek['hari']); ?>, <?php echo htmlspecialchars($ek['jam']); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Actions Panel -->
                    <div class="mt-6 border-t border-slate-100 dark:border-slate-800 pt-4 flex gap-2">
                        <button onclick='openEditModal(<?php echo json_encode($ek); ?>)' class="flex-1 px-3 py-1.5 bg-blue-50 dark:bg-blue-950/20 text-blue-600 dark:text-blue-400 hover:bg-blue-600 hover:text-white rounded-xl text-xs font-semibold text-center transition">
                            ✏️ Ubah
                        </button>
                        <form method="post" data-confirm="Menghapus ekstrakurikuler '<?php echo htmlspecialchars($ek['nama']); ?>' juga akan menghapus seluruh data keanggotaan siswa, riwayat absensi, dan prestasi terkait. Lanjutkan?" class="flex-1">
                            <?php echo CSRFProtection::tokenField(); ?>
                            <input type="hidden" name="action" value="delete" />
                            <input type="hidden" name="id" value="<?php echo $ek['id']; ?>" />
                            <button type="submit" class="w-full px-3 py-1.5 bg-rose-50 dark:bg-rose-950/20 text-rose-600 dark:text-rose-400 hover:bg-rose-600 hover:text-white rounded-xl text-xs font-semibold text-center transition">
                                🗑️ Hapus
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Add/Edit Modal -->
<div id="ekskulModal" class="fixed inset-0 bg-black/55 dark:bg-slate-950/80 hidden z-50 overflow-y-auto">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white dark:bg-slate-900 border border-slate-200/30 dark:border-slate-800/30 rounded-2xl p-6 w-full max-w-md shadow-2xl relative">
            <h3 class="text-xl font-bold text-slate-900 dark:text-slate-100 mb-4" id="modalTitle">Tambah Ekstrakurikuler</h3>
            
            <form method="post" id="ekskulForm" class="space-y-4">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" id="formAction" value="create" />
                <input type="hidden" name="id" id="formId" value="" />

                <!-- Nama -->
                <div class="grid gap-1.5">
                    <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Nama Ekstrakurikuler</label>
                    <input type="text" name="nama" id="formNama" placeholder="Contoh: Paduan Suara, PMR, Futsal" class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" required />
                </div>

                <!-- Jenis & Kategori Row -->
                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-1.5">
                        <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Jenis</label>
                        <select name="jenis" id="formJenis" class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" required>
                            <option value="pilihan">Pilihan (Bebas)</option>
                            <option value="wajib">Wajib (Pramuka)</option>
                        </select>
                    </div>
                    <div class="grid gap-1.5">
                        <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Kategori</label>
                        <select name="kategori" id="formKategori" class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" required>
                            <option value="olahraga">Olahraga</option>
                            <option value="seni">Seni (Musik/Tari)</option>
                            <option value="bahasa">Bahasa & Sastra</option>
                            <option value="teknologi">Sains & Teknologi</option>
                            <option value="pramuka">Kepramukaan / Bela Negara</option>
                            <option value="keagamaan">Keagamaan</option>
                            <option value="lainnya">Lainnya</option>
                        </select>
                    </div>
                </div>

                <!-- Pembina -->
                <div class="grid gap-1.5">
                    <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Nama Pembina</label>
                    <input type="text" name="pembina" id="formPembina" placeholder="Contoh: Kak Rudi, Bu Anisa" class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" required />
                </div>

                <!-- Lokasi -->
                <div class="grid gap-1.5">
                    <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Lokasi Latihan</label>
                    <input type="text" name="lokasi" id="formLokasi" placeholder="Contoh: Aula Sekolah, Lapangan Upacara, Lab" class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" required />
                </div>

                <!-- Hari & Jam Row -->
                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-1.5">
                        <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Hari Latihan</label>
                        <select name="hari" id="formHari" class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" required>
                            <option value="Senin">Senin</option>
                            <option value="Selasa">Selasa</option>
                            <option value="Rabu">Rabu</option>
                            <option value="Kamis">Kamis</option>
                            <option value="Jumat">Jumat</option>
                            <option value="Sabtu">Sabtu</option>
                            <option value="Minggu">Minggu</option>
                        </select>
                    </div>
                    <div class="grid gap-1.5">
                        <label class="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Jam Latihan</label>
                        <input type="text" name="jam" id="formJam" placeholder="Contoh: 14.00-16.00" class="border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 bg-white dark:bg-slate-850 text-slate-900 dark:text-slate-100 text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" required />
                    </div>
                </div>

                <!-- Footer Buttons -->
                <div class="flex gap-2.5 mt-6 border-t border-slate-100 dark:border-slate-800 pt-4">
                    <button type="submit" class="flex-1 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold transition">Simpan</button>
                    <button type="button" onclick="closeModal()" class="flex-1 px-4 py-2.5 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-xl font-bold transition">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openAddModal() {
    document.getElementById('modalTitle').textContent = 'Tambah Ekstrakurikuler';
    document.getElementById('formAction').value = 'create';
    document.getElementById('formId').value = '';
    document.getElementById('formNama').value = '';
    document.getElementById('formJenis').value = 'pilihan';
    document.getElementById('formKategori').value = 'olahraga';
    document.getElementById('formPembina').value = '';
    document.getElementById('formLokasi').value = '';
    document.getElementById('formHari').value = 'Senin';
    document.getElementById('formJam').value = '';
    document.getElementById('ekskulModal').classList.remove('hidden');
}

function openEditModal(ekskul) {
    document.getElementById('modalTitle').textContent = 'Ubah Ekstrakurikuler';
    document.getElementById('formAction').value = 'update';
    document.getElementById('formId').value = ekskul.id;
    document.getElementById('formNama').value = ekskul.nama;
    document.getElementById('formJenis').value = ekskul.jenis;
    document.getElementById('formKategori').value = ekskul.kategori;
    document.getElementById('formPembina').value = ekskul.pembina;
    document.getElementById('formLokasi').value = ekskul.lokasi;
    document.getElementById('formHari').value = ekskul.hari;
    document.getElementById('formJam').value = ekskul.jam;
    document.getElementById('ekskulModal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('ekskulModal').classList.add('hidden');
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
