<?php
$title = 'Error - E-Raport SMP';
$favicon_url = null;
$favicon_path = null;
if (class_exists('SchoolSettings') || @include_once(__DIR__ . '/../config/school_settings.php')) {
    if (isset($pdo)) {
        $branding = SchoolSettings::getBranding($pdo);
        $favicon_url = $branding['logo_url'] ?? null;
        $favicon_path = $branding['logo_path'] ?? null;
    }
}
?>
<!doctype html>
<html lang="<?php echo getCurrentLanguage(); ?>">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title><?php echo htmlspecialchars($title); ?></title>
    <?php if ($favicon_url): 
        $logoFile = __DIR__ . '/../public/' . ($favicon_path ?? '');
        $v = is_file($logoFile) ? filemtime($logoFile) : time();
    ?>
    <link rel="icon" href="<?php echo htmlspecialchars($favicon_url); ?>?v=<?php echo $v; ?>" />
    <?php endif; ?>
    <link rel="stylesheet" href="<?php echo route('public/tailwind.css'); ?>" />
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen flex items-center justify-center bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900">
    <div class="max-w-md w-full mx-4">
        <div class="text-center mb-8">
            <div class="inline-flex h-16 w-16 items-center justify-center rounded-full bg-red-100 text-red-600 mb-4">
                <svg class="h-8 w-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z"></path>
                </svg>
            </div>
            <h1 class="text-2xl font-bold text-slate-900 mb-2"><?php echo t('error'); ?></h1>
            <p class="text-slate-600"><?php echo t('something_went_wrong'); ?></p>
        </div>
        
        <div class="bg-white rounded-lg shadow-sm border border-slate-200 p-6">
            <div class="text-center">
                <h2 class="text-lg font-semibold text-slate-900 mb-4"><?php echo t('error_occurred'); ?></h2>
                <p class="text-slate-600 mb-6"><?php echo t('error_description'); ?></p>
                
                <div class="space-y-3">
                    <a href="<?php echo route('index.php'); ?>" 
                       class="w-full inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <?php echo t('go_home'); ?>
                    </a>
                    
                    <button onclick="history.back()" 
                            class="w-full inline-flex items-center justify-center px-4 py-2 border border-slate-300 text-sm font-medium rounded-md text-slate-700 bg-white hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <?php echo t('go_back'); ?>
                    </button>
                </div>
            </div>
        </div>
        
        <div class="text-center mt-6">
            <p class="text-xs text-slate-500">
                <?php echo t('if_problem_persists'); ?> 
                <a href="mailto:support@eraport.com" class="text-blue-600 hover:text-blue-500">
                    <?php echo t('contact_support'); ?>
                </a>
            </p>
        </div>
    </div>
</body>
</html>
