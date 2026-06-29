<?php
// Language configuration
$available_languages = [
    'id' => [
        'name' => 'Bahasa Indonesia',
        'flag' => '🇮🇩',
        'code' => 'id'
    ],
    'en' => [
        'name' => 'English',
        'flag' => '🇺🇸',
        'code' => 'en'
    ]
];

// Default language
$default_language = 'id';

// Get current language from session or default
function getCurrentLanguage(): string {
    global $default_language;
    return $_SESSION['language'] ?? $default_language;
}

// Set language
function setLanguage(string $lang): void {
    global $available_languages;
    if (isset($available_languages[$lang])) {
        $_SESSION['language'] = $lang;
    }
}

// Get language translations
function getTranslations(string $lang = null): array {
    global $default_language;
    
    if ($lang === null) {
        $lang = getCurrentLanguage();
    }
    
    $translation_file = __DIR__ . "/translations/{$lang}.php";
    if (file_exists($translation_file)) {
        return include $translation_file;
    }
    
    // Fallback to default language
    $default_file = __DIR__ . "/translations/{$default_language}.php";
    if (file_exists($default_file)) {
        return include $default_file;
    }
    
    return [];
}

// Translation function
function t(string $key, array $params = []): string {
    $translations = getTranslations();
    $text = $translations[$key] ?? $key;
    
    // Replace parameters
    foreach ($params as $param => $value) {
        $text = str_replace("{{$param}}", $value, $text);
    }
    
    return $text;
}

// Get available languages
function getAvailableLanguages(): array {
    global $available_languages;
    return $available_languages;
}
?>
