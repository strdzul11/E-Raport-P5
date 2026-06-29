<?php
// Language switcher component
function renderLanguageSwitcher(): string {
    $current_lang = getCurrentLanguage();
    $available_languages = getAvailableLanguages();
    
    ob_start();
    ?>
    <div class="relative inline-block">
        <button id="languageToggle" class="flex items-center gap-2 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800" title="<?php echo t('change_language'); ?>">
            <span><?php echo $available_languages[$current_lang]['flag']; ?></span>
            <span class="hidden sm:inline text-sm"><?php echo $available_languages[$current_lang]['code']; ?></span>
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
        
        <div id="languageDropdown" class="hidden absolute right-0 mt-2 w-48 bg-white dark:bg-slate-800 rounded-md shadow-lg border border-slate-200 dark:border-slate-700 z-50">
            <div class="py-1">
                <?php foreach ($available_languages as $code => $lang): ?>
                    <a href="<?php echo route('pages/language_switch.php?lang=' . $code); ?>" 
                       class="flex items-center gap-3 px-4 py-2 text-sm hover:bg-slate-100 dark:hover:bg-slate-700 <?php echo $code === $current_lang ? 'bg-blue-50 dark:bg-blue-900/20 text-blue-600 dark:text-blue-400' : 'text-slate-700 dark:text-slate-300'; ?>">
                        <span class="text-lg"><?php echo $lang['flag']; ?></span>
                        <span><?php echo $lang['name']; ?></span>
                        <?php if ($code === $current_lang): ?>
                            <svg class="w-4 h-4 ml-auto" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path>
                            </svg>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
?>
