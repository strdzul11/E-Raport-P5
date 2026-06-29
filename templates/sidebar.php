<?php
// Role-based sidebar items
$role = $_SESSION['user']['role'] ?? null;
$items = [];
if ($role === 'admin') {
    $items = [
        ['label' => t('dashboard'), 'href' => route('pages/admin/dashboard.php'), 'icon' => '🏠'],
        [
            'label' => t('master_data'),
            'icon' => '🗃️',
            'children' => [
                ['label' => t('manage_users'), 'href' => route('pages/admin/users.php'), 'icon' => '👥'],
                ['label' => t('manage_students'), 'href' => route('pages/admin/students.php'), 'icon' => '🎓'],
                ['label' => t('manage_classes'), 'href' => route('pages/admin/classes.php'), 'icon' => '🏫'],
                ['label' => t('subjects_weights'), 'href' => route('pages/admin/subjects.php'), 'icon' => '🧮'],
            ],
        ],
        [
            'label' => t('academic_menu'),
            'icon' => '📚',
            'children' => [
                ['label' => t('academic'), 'href' => route('pages/admin/academic.php'), 'icon' => '📚'],
                ['label' => t('manage_schedules'), 'href' => route('pages/admin/schedules.php'), 'icon' => '📅'],
                ['label' => t('manage_ekskul_master'), 'href' => route('pages/admin/ekskul.php'), 'icon' => '⚽'],
                ['label' => t('assignments'), 'href' => route('pages/admin/assignments.php'), 'icon' => '🧑‍🏫'],
                ['label' => t('promotions_archive'), 'href' => route('pages/admin/promotions.php'), 'icon' => '🗂️'],
                ['label' => t('generate_raport'), 'href' => route('pages/admin/generate_raport.php'), 'icon' => '📄'],
                ['label' => t('merdeka_raport_input'), 'href' => route('pages/guru/raport_merdeka.php'), 'icon' => '📝'],
                ['label' => t('p5_input'), 'href' => route('pages/guru/p5_input.php'), 'icon' => '🎨'],
                ['label' => t('student_achievements_input'), 'href' => route('pages/guru/prestasi.php'), 'icon' => '🏆'],
            ],
        ],
        [
            'label' => t('reports_menu'),
            'icon' => '📊',
            'children' => [
                ['label' => t('reports'), 'href' => route('pages/admin/reports.php'), 'icon' => '📊'],
                ['label' => t('analytics'), 'href' => route('pages/admin/analytics.php'), 'icon' => '📈'],
            ],
        ],
        [
            'label' => t('tools_menu'),
            'icon' => '🧰',
            'children' => [
                ['label' => t('bulk_import_tools'), 'href' => route('pages/admin/bulk_import.php'), 'icon' => '📥'],
            ],
        ],
        [
            'label' => t('system_menu'),
            'icon' => '⚙️',
            'children' => [
                ['label' => t('settings'), 'href' => route('pages/admin/settings.php'), 'icon' => '⚙️'],
                ['label' => t('system_maintenance'), 'href' => route('pages/admin/maintenance.php'), 'icon' => '🔧'],
            ],
        ],
    ];
    if (app_debug_enabled()) {
        $items[count($items) - 1]['children'][] = [
            'label' => t('debug_assignments'),
            'href' => route('pages/admin/debug_assignments.php'),
            'icon' => '🧪',
        ];
    }
} elseif ($role === 'kepala_sekolah') {
    $items = [
        ['label' => t('dashboard'), 'href' => route('pages/kepsek/dashboard.php'), 'icon' => '📊'],
        [
            'label' => t('reports_menu'),
            'icon' => '📈',
            'children' => [
                ['label' => 'Laporan Eksekutif', 'href' => route('pages/kepsek/executive_report.php'), 'icon' => '👑'],
                ['label' => t('reports'), 'href' => route('pages/kepsek/reports.php'), 'icon' => '📈'],
                ['label' => t('student_analysis'), 'href' => route('pages/kepsek/student_analysis.php'), 'icon' => '🎓'],
                ['label' => t('raport_approval'), 'href' => route('pages/kepsek/approval.php'), 'icon' => '✅'],
            ],
        ],
        [
            'label' => t('master_data'),
            'icon' => '👨‍🏫',
            'children' => [
                ['label' => t('teacher_management'), 'href' => route('pages/kepsek/teacher_management.php'), 'icon' => '👨‍🏫'],
            ],
        ],
        ['label' => t('settings'), 'href' => route('pages/admin/settings.php'), 'icon' => '⚙️'],
    ];
} elseif ($role === 'guru') {
    $items = [
        ['label' => t('dashboard'), 'href' => route('pages/guru/dashboard.php'), 'icon' => '🏠'],
        [
            'label' => t('academic_menu'),
            'icon' => '📚',
            'children' => [
                ['label' => t('class_management'), 'href' => route('pages/guru/class_management.php'), 'icon' => '🏫'],
                ['label' => t('input_attendance'), 'href' => route('pages/guru/attendance.php'), 'icon' => '🗓️'],
                ['label' => t('merdeka_raport_input'), 'href' => route('pages/guru/raport_merdeka.php'), 'icon' => '📝'],
                ['label' => t('p5_input'), 'href' => route('pages/guru/p5_input.php'), 'icon' => '🎨'],
                ['label' => t('student_achievements_input'), 'href' => route('pages/guru/prestasi.php'), 'icon' => '🏆'],
            ],
        ],
        [
            'label' => t('reports_menu'),
            'icon' => '📊',
            'children' => [
                ['label' => t('student_reports'), 'href' => route('pages/guru/student_reports.php'), 'icon' => '📊'],
                ['label' => t('analytics'), 'href' => route('pages/guru/analytics.php'), 'icon' => '📈'],
                ['label' => t('grade_analysis'), 'href' => route('pages/guru/grade_analysis.php'), 'icon' => '📈'],
            ],
        ],
        ['label' => t('settings'), 'href' => route('pages/admin/settings.php'), 'icon' => '⚙️'],
    ];
} elseif ($role === 'siswa') {
    $items = [
        ['label' => t('dashboard'), 'href' => route('pages/siswa/dashboard.php'), 'icon' => '🏠'],
        ['label' => t('student_profile'), 'href' => route('pages/siswa/profile.php'), 'icon' => '👤'],
        ['label' => t('account_security'), 'href' => route('pages/siswa/security.php'), 'icon' => '🛡️'],
        [
            'label' => t('academic_menu'),
            'icon' => '📚',
            'children' => [
                ['label' => t('grade_details'), 'href' => route('pages/siswa/grade_details.php'), 'icon' => '📊'],
                ['label' => t('attendance_history'), 'href' => route('pages/siswa/attendance_history.php'), 'icon' => '📅'],
                ['label' => t('academic_progress'), 'href' => route('pages/siswa/academic_progress.php'), 'icon' => '📈'],
                ['label' => t('class_schedule'), 'href' => route('pages/siswa/schedule.php'), 'icon' => '📅'],
                ['label' => t('ekstrakurikuler'), 'href' => route('pages/siswa/ekskul.php'), 'icon' => '⚽'],
            ],
        ],
    ];
}

// determine active path
$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '';

// variant: 'desktop' | 'mobile'
$sidebarVariant = $sidebarVariant ?? 'desktop';

$normalizePath = static function (string $url): string {
    return parse_url($url, PHP_URL_PATH) ?: '';
};
$isActiveHref = static function (string $href) use ($normalizePath, $currentPath): bool {
    return $normalizePath($href) === $currentPath;
};
$groupHasActive = static function (array $children) use ($isActiveHref): bool {
    foreach ($children as $ch) {
        if (!empty($ch['href']) && $isActiveHref($ch['href'])) return true;
    }
    return false;
};

if (!function_exists('getIconSvg')) {
    function getIconSvg(string $icon): string {
        $mapping = [
            '⚽' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 7.5L9.5 9.5v2.5l2.5 1.5 2.5-1.5v-2.5L12 7.5z"/><path d="M12 7.5V2M9.5 9.5L4 7.5M9.5 12L5 15.5M14.5 12l4.5 3.5M14.5 9.5L20 7.5M12 13.5V22"/></svg>',
            '🏠' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>',
            '👤' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>',
            '🛡️' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>',
            '🗃️' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>',
            '👥' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>',
            '🎓' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14zm-4 6v-7.5l4-2.222"/></svg>',
            '🏫' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>',
            '🧮' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>',
            '📚' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>',
            '🧑‍🏫' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z"/></svg>',
            '🗂️' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 19a2 2 0 01-2-2V7a2 2 0 012-2h4l2 2h4a2 2 0 012 2v1M5 19h14a2 2 0 002-2v-5a2 2 0 00-2-2H9l-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>',
            '📄' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>',
            '📝' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>',
            '🎨' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01"/></svg>',
            '🏆' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>',
            '📊' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2h2a2 2 0 002-2zm0 0h10a2 2 0 002-2v-8a2 2 0 00-2-2h-2a2 2 0 00-2 2v8a2 2 0 002 2h2a2 2 0 002-2z"/></svg>',
            '📈' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>',
            '🧰' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>',
            '📥' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>',
            '⚙️' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>',
            '🔧' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>',
            '🧪' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/></svg>',
            '🗓️' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>',
            '✅' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            '👨‍🏫' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z"/></svg>',
            '📅' => '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>',
            '•' => '<svg class="w-2 h-2 fill-current opacity-70" viewBox="0 0 8 8"><circle cx="4" cy="4" r="3"/></svg>',
        ];
        return $mapping[$icon] ?? '<svg class="w-5 h-5 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke-width="2"/></svg>';
    }
}
?>

<?php if ($sidebarVariant === 'desktop'): ?>
<aside class="hidden lg:flex w-64 shrink-0 border-r border-slate-200/30 dark:border-slate-800/30 bg-white/40 dark:bg-slate-900/40 backdrop-blur-md sticky top-[61px] h-[calc(100vh-61px)] flex-col justify-between p-4 z-20 transition-colors duration-200">
	<!-- Top Navigation -->
	<div class="flex-1 overflow-y-auto pr-1">
		<nav class="space-y-1.5">
			<?php foreach ($items as $it): ?>
				<?php if (!empty($it['children']) && is_array($it['children'])): $open = $groupHasActive($it['children']); ?>
					<div class="space-y-1">
						<details class="group rounded-xl transition-all duration-200 <?php echo $open ? 'bg-slate-50/70 dark:bg-slate-800/20' : ''; ?>" <?php echo $open ? 'open' : ''; ?>>
							<summary class="list-none cursor-pointer select-none flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-600 dark:text-slate-350 hover:bg-slate-50 dark:hover:bg-slate-800/40 hover:text-slate-900 dark:hover:text-white transition-colors duration-150">
								<span class="flex items-center gap-3">
									<span class="text-slate-400 dark:text-slate-500 group-hover:text-slate-600 dark:group-hover:text-slate-350"><?php echo getIconSvg($it['icon'] ?? '🗃️'); ?></span>
									<span><?php echo htmlspecialchars($it['label'] ?? ''); ?></span>
								</span>
								<span class="text-xs text-slate-400 group-open:rotate-180 transition-transform duration-200">▾</span>
							</summary>
							<ul class="grid gap-1 px-1.5 pb-2 mt-1 border-l border-slate-200 dark:border-slate-800 ml-6">
								<?php foreach ($it['children'] as $ch): $label = $ch['label'] ?? ''; $href = $ch['href'] ?? '#'; $icon = $ch['icon'] ?? '•'; $isActive = (!empty($href) && $isActiveHref($href)); ?>
									<li>
										<a href="<?php echo $href; ?>" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm font-medium transition-all duration-150 <?php echo $isActive ? 'bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-450 font-semibold shadow-sm' : 'text-slate-500 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800/40 hover:text-slate-900 dark:hover:text-white'; ?>">
											<span class="<?php echo $isActive ? 'text-blue-600 dark:text-blue-455' : 'text-slate-400 dark:text-slate-500'; ?>"><?php echo getIconSvg($icon); ?></span>
											<span><?php echo htmlspecialchars($label); ?></span>
										</a>
									</li>
								<?php endforeach; ?>
							</ul>
						</details>
					</div>
				<?php else: $label = $it['label'] ?? ''; $href = $it['href'] ?? '#'; $icon = $it['icon'] ?? '•'; $isActive = (!empty($href) && $isActiveHref($href)); ?>
					<a href="<?php echo $href; ?>" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition-all duration-150 <?php echo $isActive ? 'bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-450 font-bold shadow-sm' : 'text-slate-600 dark:text-slate-350 hover:bg-slate-50 dark:hover:bg-slate-800/40 hover:text-slate-900 dark:hover:text-white'; ?>">
						<span class="<?php echo $isActive ? 'text-blue-600 dark:text-blue-455' : 'text-slate-400 dark:text-slate-500'; ?>"><?php echo getIconSvg($icon); ?></span>
						<span><?php echo htmlspecialchars($label); ?></span>
					</a>
				<?php endif; ?>
			<?php endforeach; ?>
		</nav>
	</div>

	<!-- Integrated Bottom Profile Panel -->
	<div class="border-t border-slate-200 dark:border-slate-800 pt-4 mt-4 text-xs transition-colors duration-200">
		<div class="flex items-center gap-3">
			<span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 shrink-0 text-sm font-bold shadow-sm">
				<?php echo htmlspecialchars(mb_substr($_SESSION['user']['name'] ?? 'U', 0, 2)); ?>
			</span>
			<div class="min-w-0 flex-1">
				<p class="font-semibold text-slate-800 dark:text-slate-200 truncate"><?php echo htmlspecialchars($_SESSION['user']['name'] ?? ''); ?></p>
				<p class="capitalize text-slate-550 dark:text-slate-400 font-medium tracking-wide mt-0.5"><?php echo t($role ?? ''); ?></p>
			</div>
		</div>
	</div>
</aside>
<?php else: ?>
<!-- Mobile Navigation Sidebar -->
<div class="fixed inset-0 z-40 hidden" id="mobileSidebar">
	<div class="absolute inset-0 bg-slate-900/50 dark:bg-slate-950/70 backdrop-blur-sm" data-close="mobileSidebar"></div>
	<div class="absolute left-0 top-0 bottom-0 w-72 bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border-r border-slate-200/30 dark:border-slate-800/30 p-4 shadow-xl flex flex-col justify-between transition-colors duration-200">
		<div class="flex-1 overflow-y-auto pr-1">
			<div class="flex items-center justify-between mb-6 pb-4 border-b border-slate-200 dark:border-slate-800">
				<div class="font-bold text-slate-800 dark:text-white text-base">Menu Navigasi</div>
				<button class="px-2.5 py-1.5 rounded-lg text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 dark:text-slate-400 transition-colors" data-close="mobileSidebar">✕</button>
			</div>
			
			<ul class="grid gap-1.5">
				<?php foreach ($items as $it): ?>
					<?php if (!empty($it['children']) && is_array($it['children'])): $open = $groupHasActive($it['children']); ?>
						<li class="rounded-xl transition-all duration-200 <?php echo $open ? 'bg-slate-50/70 dark:bg-slate-800/20' : ''; ?>">
							<button type="button" class="w-full flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-600 dark:text-slate-350 hover:bg-slate-50 dark:hover:bg-slate-800/40 hover:text-slate-900 dark:hover:text-white transition-colors duration-150" data-mobile-submenu>
								<span class="flex items-center gap-3">
									<span class="text-slate-400 dark:text-slate-500"><?php echo getIconSvg($it['icon'] ?? '🗃️'); ?></span>
									<span class="font-semibold"><?php echo htmlspecialchars($it['label'] ?? ''); ?></span>
								</span>
								<span class="text-xs text-slate-400 transition-transform duration-200 <?php echo $open ? 'rotate-180' : ''; ?>">▾</span>
							</button>
							<ul class="grid gap-1 px-1.5 pb-2 mt-1 border-l border-slate-200 dark:border-slate-800 ml-6 <?php echo $open ? '' : 'hidden'; ?>">
								<?php foreach ($it['children'] as $ch): $label = $ch['label'] ?? ''; $href = $ch['href'] ?? '#'; $icon = $ch['icon'] ?? '•'; $isActive = (!empty($href) && $isActiveHref($href)); ?>
									<li>
										<a href="<?php echo $href; ?>" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm font-medium transition-all duration-150 <?php echo $isActive ? 'bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-450 font-semibold shadow-sm' : 'text-slate-500 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800/40 hover:text-slate-900 dark:hover:text-white'; ?>">
											<span class="<?php echo $isActive ? 'text-blue-600 dark:text-blue-455' : 'text-slate-400 dark:text-slate-500'; ?>"><?php echo getIconSvg($icon); ?></span>
											<span><?php echo htmlspecialchars($label); ?></span>
										</a>
									</li>
								<?php endforeach; ?>
							</ul>
						</li>
					<?php else: $label = $it['label'] ?? ''; $href = $it['href'] ?? '#'; $icon = $it['icon'] ?? '•'; $isActive = (!empty($href) && $isActiveHref($href)); ?>
						<li>
							<a href="<?php echo $href; ?>" class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition-all duration-150 <?php echo $isActive ? 'bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-450 font-bold shadow-sm' : 'text-slate-600 dark:text-slate-350 hover:bg-slate-50 dark:hover:bg-slate-800/40 hover:text-slate-900 dark:hover:text-white'; ?>">
								<span class="<?php echo $isActive ? 'text-blue-600 dark:text-blue-455' : 'text-slate-400 dark:text-slate-500'; ?>"><?php echo getIconSvg($icon); ?></span>
								<span><?php echo htmlspecialchars($label); ?></span>
							</a>
						</li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
		</div>

		<!-- Mobile Bottom Profile Panel -->
		<div class="border-t border-slate-200 dark:border-slate-800 pt-4 mt-4 text-xs">
			<div class="flex items-center gap-3">
				<span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 shrink-0 text-sm font-bold shadow-sm">
					<?php echo htmlspecialchars(mb_substr($_SESSION['user']['name'] ?? 'U', 0, 2)); ?>
				</span>
				<div class="min-w-0 flex-1">
					<p class="font-semibold text-slate-800 dark:text-slate-200 truncate"><?php echo htmlspecialchars($_SESSION['user']['name'] ?? ''); ?></p>
					<p class="capitalize text-slate-550 dark:text-slate-400 font-medium mt-0.5"><?php echo t($role ?? ''); ?></p>
				</div>
			</div>
		</div>
	</div>
</div>

<script>
	(function () {
		var root = document.getElementById('mobileSidebar');
		if (!root) return;
		root.addEventListener('click', function (e) {
			var btn = e.target.closest('[data-mobile-submenu]');
			if (!btn) return;
			var li = btn.closest('li');
			if (!li) return;
			var sub = li.querySelector('ul');
			if (!sub) return;
			sub.classList.toggle('hidden');
			var arrow = btn.querySelector('span:last-child');
			if (arrow) arrow.classList.toggle('rotate-180');
		});
	})();
</script>
<?php endif; ?>
