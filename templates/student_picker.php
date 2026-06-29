<?php

/**
 * Searchable student picker (replaces long native &lt;select&gt;).
 *
 * @param array<int, array{id:int|string, name:string, class_name?:string|null}> $students
 * @param array{
 *   id?: string,
 *   selectedId?: int,
 *   inputName?: string,
 *   autoSubmit?: bool,
 *   formId?: string|null,
 *   showClassFilter?: bool,
 *   required?: bool,
 * } $config
 */
function renderStudentPicker(array $students, array $config = []): string
{
    $pickerId = $config['id'] ?? 'studentPicker';
    $selectedId = (int) ($config['selectedId'] ?? 0);
    $inputName = $config['inputName'] ?? 'student_id';
    $autoSubmit = (bool) ($config['autoSubmit'] ?? false);
    $formId = $config['formId'] ?? null;
    $showClassFilter = (bool) ($config['showClassFilter'] ?? true);
    $required = (bool) ($config['required'] ?? false);

    $classNames = [];
    $selectedLabel = t('choose_student');
    foreach ($students as $s) {
        $cn = (string) ($s['class_name'] ?? '-');
        if (!in_array($cn, $classNames, true)) {
            $classNames[] = $cn;
        }
        if ($selectedId === (int) $s['id']) {
            $selectedLabel = $s['name'] . ' (' . $cn . ')';
        }
    }
    sort($classNames);

    $studentsByClass = [];
    foreach ($students as $s) {
        $studentsByClass[(string) ($s['class_name'] ?? '-')][] = $s;
    }
    ksort($studentsByClass);

    $fieldClass = 'w-full rounded-lg border border-slate-300 dark:border-slate-600 px-3 py-2.5 text-sm bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-cyan-500/40 focus:border-cyan-500 transition-colors';

    ob_start();
    ?>
<div class="student-picker-wrap flex flex-wrap gap-3 <?php echo $showClassFilter ? 'items-end' : 'flex-col'; ?>">
    <?php if ($showClassFilter): ?>
    <div class="w-full sm:w-auto sm:min-w-[150px]">
        <label class="text-sm font-medium text-slate-700 dark:text-slate-300 block mb-1.5" for="<?php echo htmlspecialchars($pickerId); ?>GradeFilter">Tingkat Kelas</label>
        <select id="<?php echo htmlspecialchars($pickerId); ?>GradeFilter" class="<?php echo $fieldClass; ?>">
            <option value="">Semua Tingkat</option>
            <option value="VII">Kelas VII</option>
            <option value="VIII">Kelas VIII</option>
            <option value="IX">Kelas IX</option>
        </select>
    </div>
    <div class="w-full sm:w-auto sm:min-w-[150px]">
        <label class="text-sm font-medium text-slate-700 dark:text-slate-300 block mb-1.5" for="<?php echo htmlspecialchars($pickerId); ?>ClassFilter"><?php echo t('filter_class'); ?></label>
        <select id="<?php echo htmlspecialchars($pickerId); ?>ClassFilter" class="<?php echo $fieldClass; ?>">
            <option value=""><?php echo t('all_classes'); ?></option>
            <?php foreach ($classNames as $cn): ?>
            <option value="<?php echo htmlspecialchars($cn); ?>"><?php echo htmlspecialchars($cn); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
    <div class="flex-1 min-w-[260px] w-full">
        <label class="text-sm font-medium text-slate-700 dark:text-slate-300 block mb-1.5" for="<?php echo htmlspecialchars($pickerId); ?>Btn"><?php echo t('select_student'); ?></label>
        <div class="relative" id="<?php echo htmlspecialchars($pickerId); ?>">
            <button type="button" id="<?php echo htmlspecialchars($pickerId); ?>Btn" aria-haspopup="listbox" aria-expanded="false"
                class="w-full flex items-center justify-between gap-2 <?php echo $fieldClass; ?> hover:border-cyan-400 dark:hover:border-cyan-500">
                <span id="<?php echo htmlspecialchars($pickerId); ?>Label" class="truncate <?php echo $selectedId ? 'text-slate-900 dark:text-slate-100 font-medium' : 'text-slate-500 dark:text-slate-400'; ?>"><?php echo htmlspecialchars($selectedLabel); ?></span>
                <svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform student-picker-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <div id="<?php echo htmlspecialchars($pickerId); ?>Panel" class="hidden absolute z-[100] mt-1.5 w-full min-w-[300px] rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900 shadow-2xl ring-1 ring-black/5 dark:ring-white/10 overflow-hidden">
                <div class="p-2.5 border-b border-slate-200 dark:border-slate-700 bg-slate-50/80 dark:bg-slate-800/50">
                    <input type="search" id="<?php echo htmlspecialchars($pickerId); ?>Search" autocomplete="off" placeholder="<?php echo htmlspecialchars(t('search_student_placeholder')); ?>"
                        class="w-full rounded-lg border border-slate-300 dark:border-slate-600 px-3 py-2 text-sm bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-cyan-500/40" />
                </div>
                <ul id="<?php echo htmlspecialchars($pickerId); ?>List" class="max-h-60 overflow-y-auto py-1 text-sm student-picker-list" role="listbox">
                    <?php foreach ($studentsByClass as $className => $classStudents): ?>
                    <li class="student-class-group" data-class="<?php echo htmlspecialchars($className); ?>">
                        <div class="px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wider text-cyan-700 dark:text-cyan-300 bg-gradient-to-r from-cyan-50 to-blue-50 dark:from-cyan-950/60 dark:to-blue-950/40 sticky top-0 border-b border-slate-100 dark:border-slate-700/80"><?php echo htmlspecialchars($className); ?></div>
                        <?php foreach ($classStudents as $s):
                            $label = $s['name'] . ' (' . ($s['class_name'] ?? '-') . ')';
                            $searchText = strtolower($s['name'] . ' ' . ($s['class_name'] ?? ''));
                            $isSelected = $selectedId === (int) $s['id'];
                        ?>
                        <button type="button" role="option" aria-selected="<?php echo $isSelected ? 'true' : 'false'; ?>"
                            class="student-option flex w-full items-center gap-2 text-left px-3 py-2.5 border-b border-slate-50 dark:border-slate-800/80 last:border-0 hover:bg-gradient-to-r hover:from-cyan-50 hover:to-blue-50 dark:hover:from-cyan-950/40 dark:hover:to-blue-950/30 <?php echo $isSelected ? 'bg-gradient-to-r from-cyan-100 to-blue-100 dark:from-cyan-900/40 dark:to-blue-900/30 text-cyan-800 dark:text-cyan-200 font-medium' : 'text-slate-700 dark:text-slate-200'; ?>"
                            data-id="<?php echo (int) $s['id']; ?>"
                            data-label="<?php echo htmlspecialchars($label); ?>"
                            data-class="<?php echo htmlspecialchars($className); ?>"
                            data-search="<?php echo htmlspecialchars($searchText); ?>">
                            <span class="flex-1 truncate"><?php echo htmlspecialchars($s['name']); ?></span>
                            <span class="text-xs text-slate-400 dark:text-slate-500 shrink-0"><?php echo htmlspecialchars($className); ?></span>
                        </button>
                        <?php endforeach; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <p id="<?php echo htmlspecialchars($pickerId); ?>Empty" class="hidden px-3 py-6 text-sm text-slate-500 dark:text-slate-400 text-center"><?php echo t('no_students_match'); ?></p>
            </div>
            <input type="hidden" name="<?php echo htmlspecialchars($inputName); ?>" id="<?php echo htmlspecialchars($pickerId); ?>Value" value="<?php echo $selectedId ?: ''; ?>" <?php echo $required ? 'required' : ''; ?> />
        </div>
    </div>
</div>
<style>
.student-picker-list {
    scrollbar-width: thin;
    scrollbar-color: rgb(6 182 212 / 0.5) transparent;
}
.student-picker-list::-webkit-scrollbar { width: 6px; }
.student-picker-list::-webkit-scrollbar-thumb {
    background: rgb(6 182 212 / 0.45);
    border-radius: 9999px;
}
.student-picker-wrap .student-picker-chevron.is-open {
    transform: rotate(180deg);
}
</style>
<script>
(function () {
    var pid = <?php echo json_encode($pickerId); ?>;
    var autoSubmit = <?php echo $autoSubmit ? 'true' : 'false'; ?>;
    var formId = <?php echo json_encode($formId); ?>;
    var picker = document.getElementById(pid);
    var btn = document.getElementById(pid + 'Btn');
    var panel = document.getElementById(pid + 'Panel');
    var search = document.getElementById(pid + 'Search');
    var list = document.getElementById(pid + 'List');
    var empty = document.getElementById(pid + 'Empty');
    var label = document.getElementById(pid + 'Label');
    var hidden = document.getElementById(pid + 'Value');
    var classFilter = document.getElementById(pid + 'ClassFilter');
    var gradeFilter = document.getElementById(pid + 'GradeFilter');
    var originalClasses = <?php echo json_encode($classNames); ?>;
    var chevron = btn ? btn.querySelector('.student-picker-chevron') : null;
    if (!picker || !btn || !panel) return;

    function updateClassFilter() {
        if (!classFilter || !gradeFilter) return;
        var selectedGrade = gradeFilter.value;
        var currentClass = classFilter.value;
        
        classFilter.innerHTML = '<option value="">' + <?php echo json_encode(t('all_classes') ?: 'Semua Kelas'); ?> + '</option>';
        
        var hasCurrentClass = false;
        originalClasses.forEach(function (cn) {
            var match = !selectedGrade;
            if (selectedGrade) {
                var prefix = selectedGrade;
                if (cn === prefix || cn.indexOf(prefix + ' ') === 0 || cn.indexOf(prefix + '-') === 0) {
                    match = true;
                }
            }
            if (match) {
                var opt = document.createElement('option');
                opt.value = cn;
                opt.textContent = cn;
                if (cn === currentClass) {
                    opt.selected = true;
                    hasCurrentClass = true;
                }
                classFilter.appendChild(opt);
            }
        });
        
        if (!hasCurrentClass) {
            classFilter.value = '';
        }
    }

    function setOpen(open) {
        panel.classList.toggle('hidden', !open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (chevron) chevron.classList.toggle('is-open', open);
        if (open && search) {
            search.value = '';
            applyFilter();
            setTimeout(function () { search.focus(); }, 50);
        }
    }

    function applyFilter() {
        var q = search ? (search.value || '').trim().toLowerCase() : '';
        var cls = classFilter ? (classFilter.value || '').trim() : '';
        var selectedGrade = gradeFilter ? (gradeFilter.value || '').trim() : '';
        var visible = 0;
        
        list.querySelectorAll('.student-class-group').forEach(function (group) {
            var groupClass = group.getAttribute('data-class') || '';
            var groupVisible = false;
            
            // Check class filter
            if (cls && groupClass !== cls) {
                group.classList.add('hidden');
                return;
            }
            
            // Check grade filter
            if (selectedGrade) {
                var prefix = selectedGrade;
                var matchesGrade = (groupClass === prefix || groupClass.indexOf(prefix + ' ') === 0 || groupClass.indexOf(prefix + '-') === 0);
                if (!matchesGrade) {
                    group.classList.add('hidden');
                    return;
                }
            }
            
            group.querySelectorAll('.student-option').forEach(function (opt) {
                var match = !q || (opt.getAttribute('data-search') || '').indexOf(q) !== -1;
                opt.classList.toggle('hidden', !match);
                if (match) {
                    groupVisible = true;
                    visible++;
                }
            });
            group.classList.toggle('hidden', !groupVisible);
        });
        list.classList.toggle('hidden', visible === 0);
        empty.classList.toggle('hidden', visible !== 0);
    }

    btn.addEventListener('click', function () {
        setOpen(panel.classList.contains('hidden'));
    });

    if (search) search.addEventListener('input', applyFilter);
    if (gradeFilter) {
        gradeFilter.addEventListener('change', function () {
            updateClassFilter();
            if (panel.classList.contains('hidden')) setOpen(true);
            else applyFilter();
        });
    }
    if (classFilter) {
        classFilter.addEventListener('change', function () {
            if (panel.classList.contains('hidden')) setOpen(true);
            else applyFilter();
        });
    }

    list.addEventListener('click', function (e) {
        var opt = e.target.closest('.student-option');
        if (!opt) return;
        hidden.value = opt.getAttribute('data-id');
        label.textContent = opt.getAttribute('data-label');
        label.classList.remove('text-slate-500', 'dark:text-slate-400');
        label.classList.add('text-slate-900', 'dark:text-slate-100', 'font-medium');
        list.querySelectorAll('.student-option').forEach(function (el) {
            el.setAttribute('aria-selected', 'false');
            el.classList.remove('bg-gradient-to-r', 'from-cyan-100', 'to-blue-100', 'dark:from-cyan-900/40', 'dark:to-blue-900/30', 'text-cyan-800', 'dark:text-cyan-200', 'font-medium');
            el.classList.add('text-slate-700', 'dark:text-slate-200');
        });
        opt.setAttribute('aria-selected', 'true');
        opt.classList.remove('text-slate-700', 'dark:text-slate-200');
        opt.classList.add('bg-gradient-to-r', 'from-cyan-100', 'to-blue-100', 'dark:from-cyan-900/40', 'dark:to-blue-900/30', 'text-cyan-800', 'dark:text-cyan-200', 'font-medium');
        setOpen(false);
        if (autoSubmit && formId) {
            var form = document.getElementById(formId);
            if (form) form.submit();
        }
    });

    document.addEventListener('click', function (e) {
        if (!picker.contains(e.target)) setOpen(false);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') setOpen(false);
    });
})();
</script>
    <?php
    return ob_get_clean();
}
