<?php
require __DIR__ . '/config/config.php';

if (!isLoggedIn()) {
    header('Location: ' . route('pages/login.php'));
    exit;
}

$role = $_SESSION['user']['role'];
switch ($role) {
    case 'admin':
        header('Location: ' . route('pages/admin/dashboard.php'));
        break;
    case 'kepala_sekolah':
        header('Location: ' . route('pages/kepsek/dashboard.php'));
        break;
    case 'guru':
        header('Location: ' . route('pages/guru/dashboard.php'));
        break;
    case 'siswa':
        header('Location: ' . route('pages/siswa/dashboard.php'));
        break;

    default:
        header('Location: ' . route('pages/login.php'));
}
exit;


