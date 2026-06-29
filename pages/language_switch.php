<?php
require __DIR__ . '/../config/config.php';

// Handle language switching
if (isset($_GET['lang'])) {
    $lang = $_GET['lang'];
    setLanguage($lang);
    
    // Redirect back to the referring page or home
    $redirect_url = $_SERVER['HTTP_REFERER'] ?? route('index.php');
    header('Location: ' . $redirect_url);
    exit;
}

// If no language parameter, redirect to home
header('Location: ' . route('index.php'));
exit;
?>
