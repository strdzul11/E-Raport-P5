<?php
require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/school_settings.php';
require_once __DIR__ . '/../templates/language_switcher.php';

$loginBranding = SchoolSettings::getBranding($pdo);

$error = '';
$client_ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

if (!function_exists('writeLoginLog')) {
    function writeLoginLog($pdo, $userId, $type, $ip, $userAgent, $sessId) {
        $city = 'Bandung';
        if ($ip !== '127.0.0.1' && $ip !== '::1' && !str_starts_with($ip, '192.168.') && !str_starts_with($ip, '10.')) {
            try {
                $ctx = stream_context_create(['http' => ['timeout' => 1.0]]);
                $json = @file_get_contents("http://ip-api.com/json/{$ip}?fields=city", false, $ctx);
                if ($json) {
                    $res = json_decode($json, true);
                    if (!empty($res['city'])) {
                        $city = $res['city'];
                    }
                }
            } catch (Throwable $e) {}
        }
        
        if ($type === 'login_success') {
            // Invalidate other active sessions
            $upd = $pdo->prepare('UPDATE log_aktivitas SET is_active = 0 WHERE user_id = ? AND activity_type = "login_success"');
            $upd->execute([$userId]);
        }

        $stmt = $pdo->prepare('
            INSERT INTO log_aktivitas (user_id, activity_type, ip_address, user_agent, city, session_id, is_active)
            VALUES (?, ?, ?, ?, ?, ?, 1)
        ');
        $stmt->execute([$userId, $type, $ip, $userAgent, $city, $sessId]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (RateLimiter::isRateLimited($client_ip, 'login')) {
            $error = t('too_many_attempts');
        } else {
            CSRFProtection::requireVerification();

            $email = InputValidator::sanitizeString($_POST['email'] ?? '', 120);
            $password = $_POST['password'] ?? '';

            InputValidator::validateRequired($_POST, ['email', 'password']);

            $user = null;
            if (strpos($email, '@') !== false) {
                if (!InputValidator::validateEmail($email)) {
                    throw new InvalidArgumentException(t('invalid_email_format'));
                }
                $stmt = $pdo->prepare('SELECT id, name, email, password_hash, role FROM pengguna WHERE email = ? LIMIT 1');
                $stmt->execute([$email]);
                $user = $stmt->fetch();
            } else {
                $stmt = $pdo->prepare('
                    SELECT u.id, u.name, u.email, u.password_hash, u.role 
                    FROM pengguna u
                    JOIN siswa s ON s.user_id = u.id
                    WHERE s.nis = ? 
                    LIMIT 1
                ');
                $stmt->execute([$email]);
                $user = $stmt->fetch();
            }

            if ($user && password_verify($password, $user['password_hash'])) {
                RateLimiter::clearRateLimit($client_ip, 'login');

                session_regenerate_id(true);
                $newSessId = session_id();

                writeLoginLog($pdo, $user['id'], 'login_success', $client_ip, $_SERVER['HTTP_USER_AGENT'] ?? '', $newSessId);

                $_SESSION['user'] = [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'email' => $user['email'],
                    'role' => $user['role'],
                    'login_time' => time(),
                    'last_activity' => time(),
                ];

                // Detect school default password
                if ($password === 'password123' && $user['role'] === 'siswa') {
                    $_SESSION['user']['force_change_password'] = true;
                }

                header('Location: ' . route('index.php'));
                exit;
            }

            // ── Login siswa dengan format khusus ──────────────────────────────
            // Format password: DDMM (tgl lahir) + YY/YYYY (tahun masuk) + YY/YYYY (tahun lulus)
            // Contoh: 261103029  = 26 Nov lahir, masuk 2003, lulus 2029
            $siswaLoginOk = false;
            if ($user && $user['role'] === 'siswa') {
                $stSiswa = $pdo->prepare('
                    SELECT birth_date, tahun_masuk, tahun_lulus
                    FROM siswa
                    WHERE user_id = ?
                    LIMIT 1
                ');
                $stSiswa->execute([$user['id']]);
                $sData = $stSiswa->fetch();

                if ($sData && $sData['birth_date'] && $sData['tahun_masuk'] && $sData['tahun_lulus']) {
                    $tgl = date('d', strtotime($sData['birth_date']));   // DD
                    $bln = date('m', strtotime($sData['birth_date']));   // MM
                    $masuk4 = (string) $sData['tahun_masuk'];               // YYYY
                    $masuk2 = substr($masuk4, -2);                          // YY
                    $lulus4 = (string) $sData['tahun_lulus'];               // YYYY
                    $lulus2 = substr($lulus4, -2);                          // YY

                    // Semua kombinasi yang diperbolehkan
                    $allowedPasswords = [
                        $tgl . $bln . $masuk4 . $lulus4,  // DDMMYYYYYYY (penuh)
                        $tgl . $bln . $masuk2 . $lulus2,  // DDMMYYYY    (singkat)
                        $tgl . $bln . $masuk4 . $lulus2,  // campur
                        $tgl . $bln . $masuk2 . $lulus4,  // campur
                    ];

                    if (in_array($password, $allowedPasswords, true)) {
                        $siswaLoginOk = true;
                    }
                }
            }

            if ($siswaLoginOk) {
                RateLimiter::clearRateLimit($client_ip, 'login');
                
                session_regenerate_id(true);
                $newSessId = session_id();

                writeLoginLog($pdo, $user['id'], 'login_success', $client_ip, $_SERVER['HTTP_USER_AGENT'] ?? '', $newSessId);

                $_SESSION['user'] = [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'email' => $user['email'],
                    'role' => $user['role'],
                    'login_time' => time(),
                    'last_activity' => time(),
                    'force_change_password' => true, // Force change password for using default birthdate credential
                ];
                header('Location: ' . route('index.php'));
                exit;
            }
            // ─────────────────────────────────────────────────────────────────

            RateLimiter::recordFailedAttempt($client_ip, 'login');
            $remaining = RateLimiter::getRemainingAttempts($client_ip, 'login');

            if ($user) {
                writeLoginLog($pdo, $user['id'], 'login_fail', $client_ip, $_SERVER['HTTP_USER_AGENT'] ?? '', session_id());
            }

            if ($remaining > 0) {
                $error = t('invalid_credentials') . ' ' . t('remaining_attempts', ['count' => $remaining]);
            } else {
                $error = t('account_locked');
            }
        }
    } catch (SecurityException $e) {
        $error = t('security_error');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Exception $e) {
        $error = t('login_error');
        error_log('Login error: ' . $e->getMessage());
    }
}

$current_lang = getCurrentLanguage();
$emailValue = htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="<?php echo $current_lang; ?>" class="login-page">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <script>
        (function() {
            const root = document.documentElement;
            const key = 'eraport-theme';
            if (localStorage.getItem(key) === 'dark' || (!localStorage.getItem(key) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                root.classList.add('dark');
            } else {
                root.classList.remove('dark');
            }
        })();
    </script>
    <title><?php echo htmlspecialchars(t('login_title')); ?> — <?php echo htmlspecialchars($loginBranding['name']); ?></title>
    <?php if (!empty($loginBranding['logo_url'])): 
        $logoFile = __DIR__ . '/../public/' . ($loginBranding['logo_path'] ?? '');
        $v = is_file($logoFile) ? filemtime($logoFile) : time();
    ?>
    <link rel="icon" href="<?php echo htmlspecialchars($loginBranding['logo_url']); ?>?v=<?php echo $v; ?>" />
    <?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Exo+2:wght@400;500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet" />
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class'
        };
    </script>
    <style>
        :root {
            --neon-cyan: #0891b2;
            --neon-blue: #2563eb;
            --neon-violet: #7c3aed;
            --glass-bg: rgba(255, 255, 255, 0.75);
            --glass-border: rgba(148, 163, 184, 0.25);
        }

        .dark {
            --neon-cyan: #22d3ee;
            --neon-blue: #3b82f6;
            --neon-violet: #8b5cf6;
            --glass-bg: rgba(15, 23, 42, 0.55);
            --glass-border: rgba(148, 163, 184, 0.18);
        }

        .login-page {
            font-family: 'Inter', system-ui, sans-serif;
        }

        .login-page h1, .login-page .font-display {
            font-family: 'Exo 2', system-ui, sans-serif;
        }

        .login-scene {
            background: radial-gradient(circle at 50% 50%, #f8fafc 0%, #e2e8f0 100%);
            min-height: 100vh;
            position: relative;
            overflow: hidden;
            transition: background 0.3s, color 0.3s;
        }

        .dark .login-scene {
            background: #030712;
        }

        .login-scene::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image:
                linear-gradient(rgba(37, 99, 235, 0.04) 1px, transparent 1px),
                linear-gradient(90deg, rgba(37, 99, 235, 0.04) 1px, transparent 1px);
            background-size: 48px 48px;
            mask-image: radial-gradient(ellipse 80% 70% at 50% 40%, black 20%, transparent 75%);
            pointer-events: none;
        }

        .dark .login-scene::before {
            background-image:
                linear-gradient(rgba(34, 211, 238, 0.04) 1px, transparent 1px),
                linear-gradient(90deg, rgba(34, 211, 238, 0.04) 1px, transparent 1px);
        }

        .orb {
            position: absolute;
            border-radius: 50%;
            filter: blur(80px);
            opacity: 0.3;
            animation: floatOrb 14s ease-in-out infinite;
            pointer-events: none;
            transition: opacity 0.3s;
        }

        .dark .orb {
            opacity: 0.55;
        }

        .orb-1 { width: 420px; height: 420px; background: #93c5fd; top: -120px; left: -80px; }
        .orb-2 { width: 360px; height: 360px; background: #ddd6fe; bottom: -100px; right: 10%; animation-delay: -4s; }
        .orb-3 { width: 280px; height: 280px; background: #c5f2f7; top: 40%; right: -60px; animation-delay: -8s; }

        .dark .orb-1 { background: #1d4ed8; }
        .dark .orb-2 { background: #7c3aed; }
        .dark .orb-3 { background: #0891b2; }

        @keyframes floatOrb {
            0%, 100% { transform: translate(0, 0) scale(1); }
            33% { transform: translate(30px, -20px) scale(1.05); }
            66% { transform: translate(-20px, 25px) scale(0.95); }
        }

        .glass-card {
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            box-shadow:
                0 0 0 1px rgba(255, 255, 255, 0.5) inset,
                0 25px 50px -12px rgba(15, 23, 42, 0.08),
                0 0 80px -20px rgba(37, 99, 235, 0.1);
            transition: background 0.3s, border-color 0.3s, box-shadow 0.3s;
        }

        .dark .glass-card {
            box-shadow:
                0 0 0 1px rgba(255, 255, 255, 0.03) inset,
                0 25px 50px -12px rgba(0, 0, 0, 0.55),
                0 0 80px -20px rgba(34, 211, 238, 0.15);
        }

        .glass-card::before {
            content: '';
            position: absolute;
            inset: -1px;
            border-radius: inherit;
            padding: 1px;
            background: linear-gradient(135deg, rgba(37, 99, 235, 0.3), rgba(124, 58, 237, 0.15), rgba(8, 145, 178, 0.2));
            -webkit-mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
            mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
            -webkit-mask-composite: xor;
            mask-composite: exclude;
            pointer-events: none;
        }

        .dark .glass-card::before {
            background: linear-gradient(135deg, rgba(34, 211, 238, 0.45), rgba(139, 92, 246, 0.25), rgba(59, 130, 246, 0.35));
        }

        .input-glow {
            background: rgba(255, 255, 255, 0.8);
            border: 1px solid rgba(148, 163, 184, 0.3);
            transition: border-color 0.25s, box-shadow 0.25s, background 0.25s;
        }

        .input-glow:focus {
            outline: none;
            border-color: rgba(37, 99, 235, 0.55);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12), 0 0 24px -4px rgba(37, 99, 235, 0.15);
            background: #ffffff;
        }

        .dark .input-glow {
            background: rgba(2, 6, 23, 0.65);
            border: 1px solid rgba(148, 163, 184, 0.2);
        }

        .dark .input-glow:focus {
            border-color: rgba(34, 211, 238, 0.55);
            box-shadow: 0 0 0 3px rgba(34, 211, 238, 0.12), 0 0 24px -4px rgba(34, 211, 238, 0.35);
            background: rgba(2, 6, 23, 0.85);
        }

        .btn-neon {
            background: linear-gradient(135deg, #2563eb 0%, #7c3aed 50%, #0891b2 100%);
            background-size: 200% 200%;
            transition: transform 0.2s, box-shadow 0.25s, background-position 0.4s;
        }

        .btn-neon:hover {
            background-position: 100% 0;
            box-shadow: 0 0 32px -4px rgba(34, 211, 238, 0.55), 0 8px 24px -8px rgba(124, 58, 237, 0.6);
            transform: translateY(-1px);
        }

        .btn-neon:active {
            transform: translateY(0);
        }

        .brand-glow {
            text-shadow: 0 0 40px rgba(37, 99, 235, 0.15);
        }

        .dark .brand-glow {
            text-shadow: 0 0 40px rgba(34, 211, 238, 0.35);
        }

        .feature-pill {
            background: rgba(255, 255, 255, 0.65);
            border: 1px solid rgba(148, 163, 184, 0.2);
            transition: background 0.3s, border-color 0.3s;
        }

        .dark .feature-pill {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(148, 163, 184, 0.12);
        }

        .scan-line {
            position: absolute;
            inset: 0;
            background: linear-gradient(transparent 50%, rgba(34, 211, 238, 0.015) 50%);
            background-size: 100% 4px;
            pointer-events: none;
            opacity: 0.4;
        }

        @keyframes pulseRing {
            0%, 100% { opacity: 0.4; transform: scale(1); }
            50% { opacity: 0.7; transform: scale(1.02); }
        }

        .logo-ring {
            animation: pulseRing 3s ease-in-out infinite;
        }

        .toolbar-btn {
            background: rgba(0, 0, 0, 0.05);
            border: 1px solid rgba(148, 163, 184, 0.2);
            color: #475569;
            transition: background 0.2s, border-color 0.2s, color 0.2s;
        }

        .toolbar-btn:hover {
            background: rgba(0, 0, 0, 0.1);
            border-color: rgba(37, 99, 235, 0.35);
            color: #0f172a;
        }

        .dark .toolbar-btn {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(148, 163, 184, 0.15);
            color: #cbd5e1;
        }

        .dark .toolbar-btn:hover {
            background: rgba(255, 255, 255, 0.1);
            border-color: rgba(34, 211, 238, 0.35);
            color: #f8fafc;
        }

        .dark #languageDropdown {
            background: rgba(15, 23, 42, 0.95);
            border-color: rgba(148, 163, 184, 0.2);
            backdrop-filter: blur(12px);
        }

        .dark #languageDropdown a {
            color: #cbd5e1;
        }

        .dark #languageDropdown a:hover {
            background: rgba(34, 211, 238, 0.08);
        }

        .dark #languageToggle {
            background: rgba(255, 255, 255, 0.05) !important;
            border-color: rgba(148, 163, 184, 0.15) !important;
            color: #cbd5e1 !important;
        }

        .dark #languageToggle:hover {
            background: rgba(255, 255, 255, 0.1) !important;
            border-color: rgba(34, 211, 238, 0.35) !important;
            color: #f8fafc !important;
        }
    </style>
</head>
<body class="login-scene text-slate-800 dark:text-slate-100">
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>
    <div class="scan-line"></div>

    <!-- Top bar -->
    <header class="relative z-20 flex items-center justify-between px-5 py-4 lg:px-10">
        <a href="<?php echo route('index.php'); ?>" class="flex items-center gap-3 group min-w-0">
            <?php if ($loginBranding['logo_url']): ?>
            <img src="<?php echo htmlspecialchars($loginBranding['logo_url']); ?>" alt="" class="h-10 w-10 rounded-xl object-contain bg-white dark:bg-slate-800/50 border border-slate-200 dark:border-cyan-400/30 shrink-0 shadow-sm" />
            <?php else: ?>
            <span class="relative flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-cyan-400/20 to-violet-500/20 border border-cyan-400/30 logo-ring shrink-0">
                <span class="font-display font-bold text-cyan-600 dark:text-cyan-300 text-sm tracking-wider"><?php echo htmlspecialchars(mb_strtoupper(mb_substr($loginBranding['name'], 0, 2))); ?></span>
            </span>
            <?php endif; ?>
            <span class="font-display font-semibold text-lg tracking-tight text-slate-900 dark:text-white group-hover:text-cyan-600 dark:group-hover:text-cyan-200 transition-colors truncate max-w-[220px] sm:max-w-none"><?php echo htmlspecialchars($loginBranding['name']); ?></span>
        </a>
        <div class="flex items-center gap-2">
            <?php echo renderLanguageSwitcher(); ?>
            <button type="button" id="themeToggle" class="relative inline-flex items-center justify-center p-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-white/50 dark:bg-slate-900/50 hover:bg-slate-100 dark:hover:bg-slate-800 hover:scale-105 active:scale-95 transition-all duration-300 text-slate-500 dark:text-slate-400 focus:outline-none overflow-hidden group shadow-sm" title="<?php echo t('theme'); ?>">
                <div class="relative w-5 h-5 flex items-center justify-center">
                    <!-- Sun icon -->
                    <svg class="absolute w-5 h-5 rotate-0 scale-100 dark:-rotate-90 dark:scale-0 transition-all duration-500 ease-out transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364-6.364l-.707.707M6.343 17.657l-.707.707m0-12.728l.707.707m12.728 12.728l.707.707M12 8a4 4 0 100 8 4 4 0 000-8z" />
                    </svg>
                    <!-- Moon icon -->
                    <svg class="absolute w-5 h-5 rotate-90 scale-0 dark:rotate-0 dark:scale-100 transition-all duration-500 ease-out transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                    </svg>
                </div>
            </button>
        </div>
    </header>

    <main class="relative z-10 flex min-h-[calc(100vh-72px)] items-center justify-center px-5 pb-10 lg:px-10">
        <div class="w-full max-w-6xl grid lg:grid-cols-2 gap-10 lg:gap-16 items-center">

            <!-- Brand panel -->
            <div class="hidden lg:block space-y-8">
                <div>
                    <p class="text-cyan-600 dark:text-cyan-400 text-sm font-medium tracking-[0.2em] uppercase mb-3">Digital Report System</p>
                    <h1 class="font-display text-4xl xl:text-5xl font-bold leading-tight text-slate-900 dark:text-white brand-glow">
                        Portal Akademik<br />
                        <span class="bg-gradient-to-r from-blue-600 via-violet-600 to-cyan-600 dark:from-cyan-300 dark:via-blue-400 dark:to-violet-400 bg-clip-text text-transparent">Masa Depan</span>
                    </h1>
                    <p class="mt-4 text-slate-600 dark:text-slate-400 text-base max-w-md leading-relaxed">
                        Kelola nilai, kehadiran, dan rapor siswa dalam satu platform terintegrasi dengan keamanan tingkat enterprise.
                    </p>
                </div>
                <div class="grid gap-3">
                    <div class="feature-pill flex items-center gap-3 rounded-xl px-4 py-3">
                        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-cyan-500/15 text-cyan-600 dark:text-cyan-300 text-lg">📊</span>
                        <div>
                            <div class="text-sm font-medium text-slate-800 dark:text-slate-200">Analitik Real-time</div>
                            <div class="text-xs text-slate-500">Pantau performa siswa & kelas</div>
                        </div>
                    </div>
                    <div class="feature-pill flex items-center gap-3 rounded-xl px-4 py-3">
                        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-violet-500/15 text-violet-600 dark:text-violet-300 text-lg">🔒</span>
                        <div>
                            <div class="text-sm font-medium text-slate-800 dark:text-slate-200">Akses Aman</div>
                            <div class="text-xs text-slate-500">CSRF protection & rate limiting</div>
                        </div>
                    </div>
                    <div class="feature-pill flex items-center gap-3 rounded-xl px-4 py-3">
                        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-blue-500/15 text-blue-600 dark:text-blue-300 text-lg">📄</span>
                        <div>
                            <div class="text-sm font-medium text-slate-800 dark:text-slate-200">Rapor Digital</div>
                            <div class="text-xs text-slate-500">Generate PDF kurikulum Merdeka</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Login card -->
            <div class="relative w-full max-w-md mx-auto lg:mx-0 lg:ml-auto">
                <div class="glass-card relative rounded-2xl p-8 sm:p-10">
                    <div class="mb-8 text-center lg:text-left">
                        <div class="lg:hidden inline-flex h-12 w-12 items-center justify-center rounded-xl bg-gradient-to-br from-cyan-400/20 to-violet-500/20 border border-cyan-400/30 mb-4">
                            <span class="font-display font-bold text-cyan-600 dark:text-cyan-300">ER</span>
                        </div>
                        <h2 class="font-display text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white"><?php echo t('login_title'); ?></h2>
                        <p class="mt-2 text-sm text-slate-600 dark:text-slate-400"><?php echo t('login_subtitle'); ?></p>
                    </div>

                    <?php if ($error): ?>
                    <div class="mb-5 rounded-xl border border-red-400/30 bg-red-500/10 px-4 py-3 text-sm text-red-800 dark:text-red-200 flex items-start gap-2">
                        <span class="text-red-600 dark:text-red-400 shrink-0">⚠️</span>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                    <?php endif; ?>

                    <form method="post" class="space-y-5" autocomplete="on">
                        <?php echo CSRFProtection::tokenField(); ?>

                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2"><?php echo t('email_or_nis'); ?></label>
                            <div class="relative">
                                <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500 pointer-events-none">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                                </span>
                                <input
                                    class="input-glow w-full rounded-xl pl-11 pr-4 py-3 text-sm text-slate-800 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-650"
                                    type="text"
                                    name="email"
                                    required
                                    autofocus
                                    placeholder="nama@sekolah.sch.id / 123456"
                                    value="<?php echo $emailValue; ?>"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2"><?php echo t('password'); ?></label>
                            <div class="relative">
                                <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500 pointer-events-none">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                </span>
                                <input
                                    id="passwordInput"
                                    class="input-glow w-full rounded-xl pl-11 pr-11 py-3 text-sm text-slate-800 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-600"
                                    type="password"
                                    name="password"
                                    required
                                    placeholder="••••••••"
                                />
                                <button type="button" id="togglePassword" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-cyan-600 dark:hover:text-cyan-300 transition-colors p-1" tabindex="-1" aria-label="Toggle password">
                                    <svg id="eyeIcon" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="btn-neon w-full rounded-xl py-3.5 text-sm font-semibold text-white tracking-wide mt-2">
                            <?php echo t('sign_in'); ?> →
                        </button>
                        
                        <div class="mt-4 text-center">
                            <a href="<?php echo route('pages/forgot_password.php'); ?>" class="text-sm font-semibold text-cyan-600 dark:text-cyan-400 hover:underline">
                                🔑 <?php echo t('forgot_password_link'); ?>
                            </a>
                        </div>
                    </form>

                    <p class="mt-8 text-center text-xs text-slate-500 dark:text-slate-600">
                        © <?php echo date('Y'); ?> E-Raport SMP · <?php echo t('all_rights_reserved'); ?>
                    </p>
                </div>
            </div>
        </div>
    </main>

    <script>
    (function () {
        const root = document.documentElement;
        const key = 'eraport-theme';

        var pwd = document.getElementById('passwordInput');
        var toggle = document.getElementById('togglePassword');
        toggle?.addEventListener('click', function () {
            if (!pwd) return;
            var isHidden = pwd.type === 'password';
            pwd.type = isHidden ? 'text' : 'password';
        });

        var langToggle = document.getElementById('languageToggle');
        var langDropdown = document.getElementById('languageDropdown');
        langToggle?.addEventListener('click', function (e) {
            e.stopPropagation();
            langDropdown?.classList.toggle('hidden');
        });
        document.addEventListener('click', function () {
            langDropdown?.classList.add('hidden');
        });

        var themeBtn = document.getElementById('themeToggle');
        themeBtn?.addEventListener('click', function () {
            root.classList.toggle('dark');
            localStorage.setItem(key, root.classList.contains('dark') ? 'dark' : 'light');
        });
    })();
    </script>
</body>
</html>
