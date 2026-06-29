<?php
require __DIR__ . '/../../config/config.php';
requireRole(['kepala_sekolah']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'assign_homeroom') {
        $teacherId = (int)($_POST['teacher_id'] ?? 0);
        $classId = (int)($_POST['class_id'] ?? 0);
        
        if ($teacherId && $classId) {
            $stmt = $pdo->prepare('UPDATE kelas SET homeroom_teacher_id = ? WHERE id = ?');
            $stmt->execute([$teacherId, $classId]);
            $success = 'Wali kelas berhasil ditetapkan';
        }
    } elseif (($_POST['action'] ?? '') === 'remove_homeroom') {
        $classId = (int)($_POST['class_id'] ?? 0);
        
        if ($classId) {
            $stmt = $pdo->prepare('UPDATE kelas SET homeroom_teacher_id = NULL WHERE id = ?');
            $stmt->execute([$classId]);
            $success = 'Wali kelas berhasil dihapus';
        }
    }
}

$teachers = $pdo->query("SELECT id, name, email FROM pengguna WHERE role='guru' ORDER BY name")->fetchAll();
$classes = $pdo->query('SELECT c.id, c.name, u.name AS homeroom_teacher FROM kelas c LEFT JOIN pengguna u ON u.id = c.homeroom_teacher_id ORDER BY c.name')->fetchAll();

// Get teacher workload
$teacherWorkload = $pdo->query('
    SELECT u.id, u.name,
           COUNT(DISTINCT ta.class_id) AS classes_count,
           COUNT(DISTINCT ta.subject_id) AS subjects_count,
           COUNT(DISTINCT CASE WHEN c.homeroom_teacher_id = u.id THEN c.id END) AS homeroom_classes
    FROM pengguna u
    LEFT JOIN penugasan_guru ta ON ta.teacher_id = u.id
    LEFT JOIN kelas c ON c.homeroom_teacher_id = u.id
    WHERE u.role = "guru"
    GROUP BY u.id, u.name
    ORDER BY u.name
')->fetchAll();

// Statistics calculation
$totalGuru = count($teacherWorkload);
$totalKelas = count($classes);

$sudahWali = 0;
foreach ($teacherWorkload as $t) {
    if ($t['homeroom_classes'] > 0) {
        $sudahWali++;
    }
}
$belumWali = $totalGuru - $sudahWali;

$title = 'Manajemen Guru';
ob_start();
?>

<style>
:root {
    --color-background-primary: #ffffff;
    --color-background-secondary: #f8fafc;
    --color-text-primary: #0f172a;
    --color-text-secondary: #475569;
    --color-text-info: #2563eb;
    --color-text-success: #16a34a;
    --color-text-warning: #ca8a04;
    --color-text-danger: #dc2626;
    --color-border: #e2e8f0;
}

.dark {
    --color-background-primary: #1e293b;
    --color-background-secondary: #0f172a;
    --color-text-primary: #f8fafc;
    --color-text-secondary: #94a3b8;
    --color-text-info: #60a5fa;
    --color-text-success: #4ade80;
    --color-text-warning: #facc15;
    --color-text-danger: #f87171;
    --color-border: #334155;
}
</style>

<div class="space-y-6">
    <!-- Topbar Header Section -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 pb-5">
        <div>
            <h1 class="text-3xl font-extrabold text-slate-850 dark:text-slate-100 tracking-tight">Manajemen Guru</h1>
            <p class="text-slate-500 dark:text-slate-400 text-sm mt-1">Kelola beban mengajar guru dan penetapan wali kelas.</p>
        </div>
        <div>
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-blue-500/10 text-blue-600 dark:text-blue-400 border border-blue-500/20 dark:border-blue-500/10 shrink-0">
                👥 Kepala Sekolah
            </span>
        </div>
    </div>

    <?php if (isset($success)): ?>
    <div class="bg-green-50 dark:bg-green-950/20 border border-green-200 dark:border-green-800/40 text-green-800 dark:text-green-300 px-4 py-3 rounded-xl text-sm">
        <?php echo htmlspecialchars($success); ?>
    </div>
    <?php endif; ?>

    <!-- 4 Stats Cards Grid -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- 1. Total Guru -->
        <div class="bg-[var(--color-background-secondary)] rounded-[8px] p-5 shadow-sm">
            <span class="text-[10px] font-bold text-[var(--color-text-secondary)] uppercase tracking-wider block mb-1">Total Guru</span>
            <div class="flex items-baseline gap-1 mt-2">
                <span class="text-3xl font-extrabold text-[var(--color-text-primary)]"><?php echo $totalGuru; ?></span>
            </div>
        </div>

        <!-- 2. Total Kelas -->
        <div class="bg-[var(--color-background-secondary)] rounded-[8px] p-5 shadow-sm">
            <span class="text-[10px] font-bold text-[var(--color-text-secondary)] uppercase tracking-wider block mb-1">Total Kelas</span>
            <div class="flex items-baseline gap-1 mt-2">
                <span class="text-3xl font-extrabold text-[var(--color-text-primary)]"><?php echo $totalKelas; ?></span>
            </div>
        </div>

        <!-- 3. Sudah Jadi Wali -->
        <div class="bg-[var(--color-background-secondary)] rounded-[8px] p-5 shadow-sm">
            <span class="text-[10px] font-bold text-[var(--color-text-secondary)] uppercase tracking-wider block mb-1">Sudah Jadi Wali</span>
            <div class="flex items-baseline gap-1 mt-2">
                <span class="text-3xl font-extrabold text-[var(--color-text-success)]"><?php echo $sudahWali; ?></span>
            </div>
        </div>

        <!-- 4. Belum Wali -->
        <div class="bg-[var(--color-background-secondary)] rounded-[8px] p-5 shadow-sm">
            <span class="text-[10px] font-bold text-[var(--color-text-secondary)] uppercase tracking-wider block mb-1">Belum Wali</span>
            <div class="flex items-baseline gap-1 mt-2">
                <span class="text-3xl font-extrabold text-[var(--color-text-warning)]"><?php echo $belumWali; ?></span>
            </div>
        </div>
    </div>

    <!-- Main columns -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Left: Teacher Workload Table -->
        <div class="bg-[var(--color-background-primary)] border border-[var(--color-border)] rounded-xl shadow-sm overflow-hidden flex flex-col justify-between">
            <div>
                <!-- Header with Search -->
                <div class="px-4 py-3.5 border-b border-[var(--color-border)] flex items-center justify-between gap-3 bg-[var(--color-background-secondary)]/30">
                    <h3 class="font-bold text-slate-800 dark:text-white text-base">Beban Mengajar Guru</h3>
                    <div class="relative w-40 sm:w-48 shrink-0">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 text-xs">🔍</span>
                        <input type="text" id="teacherSearchInput" onkeyup="filterTeachersTable()" placeholder="Cari guru..." class="w-full border border-[var(--color-border)] rounded-lg pl-8 pr-3 py-1.5 bg-[var(--color-background-primary)] text-[var(--color-text-primary)] text-xs focus:ring-2 focus:ring-blue-500/40 outline-none transition" />
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-[13px] text-left">
                        <thead>
                            <tr class="border-b border-[var(--color-border)] text-[11px] uppercase font-bold text-[var(--color-text-secondary)] tracking-wider">
                                <th class="px-4 py-3">Guru</th>
                                <th class="px-4 py-3">Kelas</th>
                                <th class="px-4 py-3">Mapel</th>
                                <th class="px-4 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="teacherTableBody" class="divide-y divide-[var(--color-border)]">
                            <?php foreach ($teacherWorkload as $index => $teacher): 
                                // Find teacher initials
                                $words = explode(' ', $teacher['name']);
                                $initials = '';
                                foreach ($words as $w) {
                                    $initials .= mb_substr($w, 0, 1);
                                }
                                $initials = strtoupper(mb_substr($initials, 0, 2));

                                // Colors alternating for avatar
                                $colors = [
                                    'bg-blue-500/10 text-blue-500 border border-blue-500/20 dark:border-blue-500/10',
                                    'bg-teal-500/10 text-teal-500 border border-teal-500/20 dark:border-teal-500/10',
                                    'bg-purple-500/10 text-purple-500 border border-purple-500/20 dark:border-purple-500/10'
                                ];
                                $avatarColor = $colors[$index % count($colors)];
                            ?>
                                <tr class="hover:bg-[var(--color-background-secondary)] transition-colors" data-name="<?php echo htmlspecialchars(strtolower($teacher['name'])); ?>">
                                    <!-- Guru -->
                                    <td class="px-4 py-2.5">
                                        <div class="flex items-center gap-2">
                                            <span class="w-[26px] h-[26px] rounded-full flex items-center justify-center text-[10px] font-extrabold shrink-0 <?php echo $avatarColor; ?>">
                                                <?php echo htmlspecialchars($initials); ?>
                                            </span>
                                            <span class="font-semibold text-[var(--color-text-primary)]">
                                                <?php echo htmlspecialchars($teacher['name']); ?>
                                            </span>
                                        </div>
                                    </td>
                                    <!-- Kelas count -->
                                    <td class="px-4 py-2.5 text-[var(--color-text-primary)]">
                                        <div class="font-medium">
                                            <?php echo (int)$teacher['classes_count']; ?> <span class="text-[10px] text-[var(--color-text-secondary)] font-normal">kls</span>
                                        </div>
                                    </td>
                                    <!-- Mapel count & Wali badge -->
                                    <td class="px-4 py-2.5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-medium text-[var(--color-text-primary)]"><?php echo (int)$teacher['subjects_count']; ?></span>
                                            <?php if ($teacher['homeroom_classes'] > 0): ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/10 text-[var(--color-text-success)] border border-emerald-500/20 dark:border-emerald-500/10">
                                                    Wali Ya (<?php echo (int)$teacher['homeroom_classes']; ?>)
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <!-- Aksi -->
                                    <td class="px-4 py-2.5">
                                        <div class="flex items-center gap-1.5">
                                            <!-- Edit icon button -->
                                            <button class="p-1 rounded-lg border border-[var(--color-border)] hover:bg-[var(--color-background-secondary)] text-[var(--color-text-secondary)] hover:text-[var(--color-text-info)] transition flex items-center justify-center" title="Ubah Beban" onclick="showEditWorkloadAlert()">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                            </button>
                                            <!-- Detail icon button -->
                                            <button class="p-1 rounded-lg border border-[var(--color-border)] hover:bg-[var(--color-background-secondary)] text-[var(--color-text-secondary)] hover:text-[var(--color-text-info)] transition flex items-center justify-center" title="Detail Guru" onclick="showTeacherDetail('<?php echo htmlspecialchars($teacher['name'], ENT_QUOTES, 'UTF-8'); ?>', <?php echo (int)$teacher['classes_count']; ?>, <?php echo (int)$teacher['subjects_count']; ?>)">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Table Pagination & Footer -->
            <div class="px-4 py-3 border-t border-[var(--color-border)] flex flex-wrap items-center justify-between gap-3 bg-[var(--color-background-secondary)]/20">
                <div class="text-xs text-[var(--color-text-secondary)]" id="tablePaginationIndicator">
                    Menampilkan 1-<?php echo min(10, $totalGuru); ?> dari <?php echo $totalGuru; ?> guru
                </div>
                <div class="flex items-center gap-1" id="tablePaginationControls">
                    <!-- Dynamic client-side buttons go here -->
                </div>
            </div>
        </div>

        <!-- Right: Homeroom Teacher Assignment -->
        <div class="bg-[var(--color-background-primary)] border border-[var(--color-border)] rounded-xl shadow-sm overflow-hidden flex flex-col justify-between">
            <div class="p-5">
                <h3 class="font-bold text-slate-800 dark:text-white text-base border-b border-[var(--color-border)] pb-3 mb-4">Penetapan Wali Kelas</h3>
                
                <div id="classGridContainer" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <?php foreach ($classes as $index => $class): 
                        $hasWali = !empty($class['homeroom_teacher']);
                        
                        // Find teacher initials
                        $teacherName = $class['homeroom_teacher'] ?? '';
                        $initials = '';
                        if ($hasWali) {
                            $words = explode(' ', $teacherName);
                            foreach ($words as $w) {
                                $initials .= mb_substr($w, 0, 1);
                            }
                            $initials = strtoupper(mb_substr($initials, 0, 2));
                        }
                        
                        // Colors alternating
                        $colors = [
                            'bg-blue-500/10 text-blue-500 border border-blue-500/20 dark:border-blue-500/10',
                            'bg-teal-500/10 text-teal-500 border border-teal-500/20 dark:border-teal-500/10',
                            'bg-purple-500/10 text-purple-500 border border-purple-500/20 dark:border-purple-500/10'
                        ];
                        $avatarColor = $colors[$index % count($colors)];
                    ?>
                        <div class="rounded-xl p-4 flex flex-col justify-between transition-all duration-200 <?php 
                            echo !$hasWali 
                            ? 'bg-amber-500/5 border border-amber-500/20 dark:bg-amber-500/10 text-[var(--color-text-warning)] shadow-sm' 
                            : 'bg-[var(--color-background-primary)] border border-[var(--color-border)] shadow-sm'; 
                        ?>">
                            <div>
                                <!-- Card Header -->
                                <div class="flex items-center justify-between mb-3.5">
                                    <span class="font-extrabold text-sm text-[var(--color-text-primary)]">
                                        Kelas <?php echo htmlspecialchars($class['name']); ?>
                                    </span>
                                    
                                    <?php if ($hasWali): ?>
                                        <!-- Centang Hijau SVG -->
                                        <span class="text-[var(--color-text-success)] shrink-0" title="Sudah ditetapkan">
                                            <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        </span>
                                    <?php else: ?>
                                        <!-- Warning Kuning SVG -->
                                        <span class="text-[var(--color-text-warning)] shrink-0" title="Belum ditetapkan">
                                            <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <!-- Card Body: Avatar & Name -->
                                <div class="mb-4">
                                    <?php if ($hasWali): ?>
                                        <div class="flex items-center gap-2">
                                            <span class="w-[26px] h-[26px] rounded-full flex items-center justify-center text-[10px] font-extrabold shrink-0 <?php echo $avatarColor; ?>">
                                                <?php echo htmlspecialchars($initials); ?>
                                            </span>
                                            <span class="text-xs font-semibold text-[var(--color-text-primary)] truncate max-w-[120px]" title="<?php echo htmlspecialchars($teacherName); ?>">
                                                <?php echo htmlspecialchars($teacherName); ?>
                                            </span>
                                        </div>
                                    <?php else: ?>
                                        <div class="flex items-center gap-2 text-slate-400 dark:text-slate-500">
                                            <span class="w-[26px] h-[26px] rounded-full border border-dashed border-slate-300 dark:border-slate-700 flex items-center justify-center text-[11px] font-bold shrink-0">
                                                ?
                                            </span>
                                            <span class="text-xs italic text-[var(--color-text-warning)] font-medium">
                                                Belum ada wali kelas
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Card Actions -->
                            <div class="flex gap-2 border-t border-[var(--color-border)]/50 pt-3 mt-1">
                                <button onclick="assignHomeroom(<?php echo (int)$class['id']; ?>, '<?php echo htmlspecialchars($class['name']); ?>')" 
                                        class="flex-1 min-h-[28px] text-[11px] font-bold bg-blue-600 hover:bg-blue-700 text-white rounded-lg shadow-sm transition flex items-center justify-center gap-1">
                                    👤 Tetapkan
                                </button>
                                <?php if ($hasWali): ?>
                                    <form method="post" data-confirm="Apakah Anda yakin ingin menghapus wali kelas untuk Kelas <?php echo htmlspecialchars($class['name']); ?>?" class="flex-1">
                                        <?php echo CSRFProtection::tokenField(); ?>
                                        <input type="hidden" name="action" value="remove_homeroom" />
                                        <input type="hidden" name="class_id" value="<?php echo (int)$class['id']; ?>" />
                                        <button type="submit" class="w-full min-h-[28px] text-[11px] font-bold border border-rose-200 dark:border-rose-800/40 text-rose-600 hover:bg-rose-600 hover:text-white rounded-lg shadow-sm transition flex items-center justify-center gap-1">
                                            🗑️ Hapus
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Class Pagination & Footer -->
            <div class="px-5 py-3 border-t border-[var(--color-border)] flex flex-wrap items-center justify-between gap-3 bg-[var(--color-background-secondary)]/20">
                <div class="text-xs text-[var(--color-text-secondary)]" id="classPaginationIndicator">
                    Menampilkan 1-6 dari <?php echo $totalKelas; ?> kelas
                </div>
                <div class="flex items-center gap-1" id="classPaginationControls">
                    <!-- Dynamic client-side buttons go here -->
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Assign Homeroom Modal -->
<div id="assignModal" class="fixed inset-0 bg-black/55 dark:bg-slate-950/80 hidden z-50 overflow-y-auto">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-[var(--color-background-primary)] border border-[var(--color-border)] rounded-2xl p-6 w-full max-w-md shadow-2xl relative">
            <h3 class="text-lg font-bold text-[var(--color-text-primary)] mb-4">Tetapkan Wali Kelas</h3>
            <form method="post" id="assignForm" class="space-y-4">
                <?php echo CSRFProtection::tokenField(); ?>
                <input type="hidden" name="action" value="assign_homeroom" />
                <input type="hidden" name="class_id" id="assignClassId" />
                
                <div>
                    <div class="text-sm text-[var(--color-text-secondary)] mb-2">Kelas: <span id="assignClassName" class="font-bold text-[var(--color-text-primary)]"></span></div>
                    <label class="block text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider mb-2">Pilih Guru</label>
                    <select name="teacher_id" id="assignTeacherId" class="border border-[var(--color-border)] rounded-xl px-3 py-2 bg-[var(--color-background-primary)] text-[var(--color-text-primary)] text-sm focus:ring-2 focus:ring-blue-500 outline-none w-full" required>
                        <option value="">Pilih guru</option>
                        <?php foreach ($teachers as $teacher): ?>
                        <option value="<?php echo (int)$teacher['id']; ?>"><?php echo htmlspecialchars($teacher['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="flex gap-2.5 mt-6 border-t border-[var(--color-border)] pt-4">
                    <button type="submit" class="flex-1 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs transition">Tetapkan</button>
                    <button type="button" onclick="closeAssignModal()" class="flex-1 px-4 py-2 bg-[var(--color-background-secondary)] text-[var(--color-text-primary)] border border-[var(--color-border)] rounded-xl font-bold text-xs transition">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Table pagination and filter controller
var currentPage = 1;
var itemsPerPage = 10;
var filteredRows = [];

function initTablePagination() {
    var rows = Array.from(document.querySelectorAll('#teacherTableBody tr'));
    filteredRows = rows;
    showPage(1);
}

function showPage(page) {
    currentPage = page;
    var totalItems = filteredRows.length;
    var totalPages = Math.ceil(totalItems / itemsPerPage) || 1;
    
    if (currentPage > totalPages) currentPage = totalPages;
    if (currentPage < 1) currentPage = 1;
    
    var startIdx = (currentPage - 1) * itemsPerPage;
    var endIdx = startIdx + itemsPerPage;
    
    // Hide all rows first
    var allRows = document.querySelectorAll('#teacherTableBody tr');
    allRows.forEach(function(row) {
        row.classList.add('hidden');
    });
    
    // Show only active page filtered rows
    filteredRows.forEach(function(row, idx) {
        if (idx >= startIdx && idx < endIdx) {
            row.classList.remove('hidden');
        }
    });
    
    // Update indicator text
    var indicator = document.getElementById('tablePaginationIndicator');
    if (indicator) {
        var fromNum = totalItems > 0 ? startIdx + 1 : 0;
        var toNum = Math.min(endIdx, totalItems);
        indicator.textContent = 'Menampilkan ' + fromNum + '-' + toNum + ' dari ' + totalItems + ' guru';
    }
    
    // Render button controls
    renderPaginationControls(totalPages);
}

function renderPaginationControls(totalPages) {
    var container = document.getElementById('tablePaginationControls');
    if (!container) return;
    container.innerHTML = '';
    
    // Previous button
    var prevBtn = document.createElement('button');
    prevBtn.className = 'w-7 h-7 flex items-center justify-center rounded-lg border border-[var(--color-border)] hover:bg-[var(--color-background-secondary)] text-[var(--color-text-secondary)] transition ' + (currentPage === 1 ? 'opacity-40 cursor-not-allowed' : '');
    prevBtn.innerHTML = '‹';
    if (currentPage > 1) {
        prevBtn.onclick = function() { showPage(currentPage - 1); };
    }
    container.appendChild(prevBtn);
    
    // Page numbers
    for (var p = 1; p <= totalPages; p++) {
        var pBtn = document.createElement('button');
        if (p === currentPage) {
            pBtn.className = 'w-7 h-7 flex items-center justify-center rounded-lg bg-blue-600 text-white font-semibold text-xs shadow-sm';
        } else {
            pBtn.className = 'w-7 h-7 flex items-center justify-center rounded-lg border border-[var(--color-border)] hover:bg-[var(--color-background-secondary)] text-[var(--color-text-primary)] text-xs transition';
            pBtn.onclick = (function(pageNumber) {
                return function() { showPage(pageNumber); };
            })(p);
        }
        pBtn.textContent = p;
        container.appendChild(pBtn);
    }
    
    // Next button
    var nextBtn = document.createElement('button');
    nextBtn.className = 'w-7 h-7 flex items-center justify-center rounded-lg border border-[var(--color-border)] hover:bg-[var(--color-background-secondary)] text-[var(--color-text-secondary)] transition ' + (currentPage === totalPages ? 'opacity-40 cursor-not-allowed' : '');
    nextBtn.innerHTML = '›';
    if (currentPage < totalPages) {
        nextBtn.onclick = function() { showPage(currentPage + 1); };
    }
    container.appendChild(nextBtn);
}

function filterTeachersTable() {
    var query = document.getElementById('teacherSearchInput').value.toLowerCase().trim();
    var allRows = Array.from(document.querySelectorAll('#teacherTableBody tr'));
    
    filteredRows = allRows.filter(function(row) {
        var name = row.getAttribute('data-name') || '';
        return name.indexOf(query) !== -1;
    });
    
    showPage(1);
}

// Class grid pagination controller
var classCurrentPage = 1;
var classItemsPerPage = 6;
var allClassCards = [];

function initClassPagination() {
    allClassCards = Array.from(document.querySelectorAll('#classGridContainer > div'));
    showClassPage(1);
}

function showClassPage(page) {
    classCurrentPage = page;
    var totalItems = allClassCards.length;
    var totalPages = Math.ceil(totalItems / classItemsPerPage) || 1;
    
    if (classCurrentPage > totalPages) classCurrentPage = totalPages;
    if (classCurrentPage < 1) classCurrentPage = 1;
    
    var startIdx = (classCurrentPage - 1) * classItemsPerPage;
    var endIdx = startIdx + classItemsPerPage;
    
    // Hide all first
    allClassCards.forEach(function(card) {
        card.classList.add('hidden');
    });
    
    // Show active page cards
    allClassCards.forEach(function(card, idx) {
        if (idx >= startIdx && idx < endIdx) {
            card.classList.remove('hidden');
        }
    });
    
    // Update indicator
    var indicator = document.getElementById('classPaginationIndicator');
    if (indicator) {
        var fromNum = totalItems > 0 ? startIdx + 1 : 0;
        var toNum = Math.min(endIdx, totalItems);
        indicator.textContent = 'Menampilkan ' + fromNum + '-' + toNum + ' dari ' + totalItems + ' kelas';
    }
    
    // Render controls
    renderClassPaginationControls(totalPages);
}

function renderClassPaginationControls(totalPages) {
    var container = document.getElementById('classPaginationControls');
    if (!container) return;
    container.innerHTML = '';
    
    // Previous button
    var prevBtn = document.createElement('button');
    prevBtn.className = 'w-7 h-7 flex items-center justify-center rounded-lg border border-[var(--color-border)] hover:bg-[var(--color-background-secondary)] text-[var(--color-text-secondary)] transition ' + (classCurrentPage === 1 ? 'opacity-40 cursor-not-allowed' : '');
    prevBtn.innerHTML = '‹';
    if (classCurrentPage > 1) {
        prevBtn.onclick = function() { showClassPage(classCurrentPage - 1); };
    }
    container.appendChild(prevBtn);
    
    // Page numbers
    for (var p = 1; p <= totalPages; p++) {
        var pBtn = document.createElement('button');
        if (p === classCurrentPage) {
            pBtn.className = 'w-7 h-7 flex items-center justify-center rounded-lg bg-blue-600 text-white font-semibold text-xs shadow-sm';
        } else {
            pBtn.className = 'w-7 h-7 flex items-center justify-center rounded-lg border border-[var(--color-border)] hover:bg-[var(--color-background-secondary)] text-[var(--color-text-primary)] text-xs transition';
            pBtn.onclick = (function(pageNumber) {
                return function() { showClassPage(pageNumber); };
            })(p);
        }
        pBtn.textContent = p;
        container.appendChild(pBtn);
    }
    
    // Next button
    var nextBtn = document.createElement('button');
    nextBtn.className = 'w-7 h-7 flex items-center justify-center rounded-lg border border-[var(--color-border)] hover:bg-[var(--color-background-secondary)] text-[var(--color-text-secondary)] transition ' + (classCurrentPage === totalPages ? 'opacity-40 cursor-not-allowed' : '');
    nextBtn.innerHTML = '›';
    if (classCurrentPage < totalPages) {
        nextBtn.onclick = function() { showClassPage(classCurrentPage + 1); };
    }
    container.appendChild(nextBtn);
}

window.addEventListener('DOMContentLoaded', function() {
    initTablePagination();
    initClassPagination();
});

// Modal functions
function assignHomeroom(classId, className) {
    document.getElementById('assignClassId').value = classId;
    document.getElementById('assignClassName').textContent = className;
    document.getElementById('assignModal').classList.remove('hidden');
}

function closeAssignModal() {
    document.getElementById('assignModal').classList.add('hidden');
}

// SweetAlert helper functions
function showEditWorkloadAlert() {
    Swal.fire({
        icon: 'info',
        title: 'Beban Mengajar',
        text: 'Ubah beban mengajar guru dapat dikelola di modul Penugasan Guru.',
        confirmButtonColor: '#2563eb',
        background: document.documentElement.classList.contains('dark') ? '#1e293b' : '#ffffff',
        color: document.documentElement.classList.contains('dark') ? '#f3f4f6' : '#1f2937'
    });
}

function showTeacherDetail(name, classes, subjects) {
    Swal.fire({
        icon: 'info',
        title: 'Detail Guru',
        text: 'Detail guru: ' + name + ' (Mengajar ' + classes + ' kelas, ' + subjects + ' mapel)',
        confirmButtonColor: '#2563eb',
        background: document.documentElement.classList.contains('dark') ? '#1e293b' : '#ffffff',
        color: document.documentElement.classList.contains('dark') ? '#f3f4f6' : '#1f2937'
    });
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
