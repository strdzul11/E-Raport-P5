<?php
require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/school_settings.php';
require_once __DIR__ . '/../templates/language_switcher.php';

$loginBranding = SchoolSettings::getBranding($pdo);
$error = '';
$success = '';
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');

$tokenData = null;
if (!empty($token)) {
    $stmt = $pdo->prepare('
        SELECT * 
        FROM reset_password 
        WHERE token = ? AND used = 0 
        LIMIT 1
    ');
    $stmt->execute([$token]);
    $tokenData = $stmt->fetch();

    if ($tokenData) {
        // Timezone-safe expiration check in PHP
        $expires = strtotime($tokenData['expires_at']);
        if (time() > $expires) {
            $error = t('reset_link_expired');
            $tokenData = null;
        }
    } else {
        $error = t('reset_link_expired');
    }
} else {
    $error = t('reset_link_expired');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenData) {
    try {
        CSRFProtection::requireVerification();

        $newPwd = $_POST['password_baru'] ?? '';
        $confirmPwd = $_POST['konfirmasi_password_baru'] ?? '';

        if (empty($newPwd) || empty($confirmPwd)) {
            throw new InvalidArgumentException('Semua field password wajib diisi.');
        }

        if ($newPwd !== $confirmPwd) {
            throw new InvalidArgumentException(t('password_confirm_error'));
        }

        // Verify criteria
        $validationErrors = InputValidator::validatePassword($newPwd);
        if (!empty($validationErrors)) {
            throw new InvalidArgumentException(t('password_criteria_error'));
        }

        $userId = $tokenData['user_id'];

        // Update password hash
        $newHash = password_hash($newPwd, PASSWORD_BCRYPT, ['cost' => 10]);
        $update = $pdo->prepare('UPDATE pengguna SET password_hash = ? WHERE id = ?');
        $update->execute([$newHash, $userId]);

        // Mark token as used
        $markUsed = $pdo->prepare('UPDATE reset_password SET used = 1 WHERE token = ?');
        $markUsed->execute([$token]);

        // Invalidate all active sessions for the user
        $sessionKill = $pdo->prepare('UPDATE log_aktivitas SET is_active = 0 WHERE user_id = ?');
        $sessionKill->execute([$userId]);

        // Log password reset activity
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $logReset = $pdo->prepare('
            INSERT INTO log_aktivitas (user_id, activity_type, ip_address, user_agent, city, session_id, is_active)
            VALUES (?, "password_reset", ?, ?, "Bandung", ?, 0)
        ');
        $logReset->execute([$userId, $ip, $_SERVER['HTTP_USER_AGENT'] ?? '', session_id()]);

        $_SESSION['flash_success'] = t('password_reset_success');
        header('Location: ' . route('pages/login.php'));
        exit;
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Exception $e) {
        $error = 'Gagal mereset password. Silakan coba lagi.';
    }
}

$current_lang = getCurrentLanguage();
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
    <title>Reset Password — <?php echo htmlspecialchars($loginBranding['name']); ?></title>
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
        <div class="w-full max-w-md mx-auto">
            <div class="glass-card relative rounded-2xl p-8 sm:p-10">
                <div class="mb-6 text-center">
                    <div class="inline-flex h-12 w-12 items-center justify-center rounded-xl bg-gradient-to-br from-cyan-400/20 to-violet-500/20 border border-cyan-400/30 mb-4">
                        <span class="text-xl">🔒</span>
                    </div>
                    <h2 class="font-display text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white">Reset Password</h2>
                    <p class="mt-2 text-sm text-slate-600 dark:text-slate-400 leading-normal">
                        Silakan masukkan password baru Anda yang kuat di bawah ini.
                    </p>
                </div>

                <!-- Alert messages -->
                <?php if ($error): ?>
                    <div class="mb-5 rounded-xl border border-red-400/30 bg-red-500/10 px-4 py-3 text-sm text-red-800 dark:text-red-200 flex items-start gap-2">
                        <span class="text-red-600 dark:text-red-400 shrink-0">⚠️</span>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                <?php endif; ?>

                <!-- Reset Form -->
                <?php if ($tokenData && !$success): ?>
                    <form method="post" class="space-y-5">
                        <?php echo CSRFProtection::tokenField(); ?>
                        <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

                        <!-- Password Baru -->
                        <div class="space-y-2">
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2"><?php echo t('new_password'); ?></label>
                            <div class="relative">
                                <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500 pointer-events-none">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                </span>
                                <input type="password" name="password_baru" id="password_baru" required autofocus
                                       class="input-glow w-full rounded-xl pl-11 pr-11 py-3 text-sm text-slate-800 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-600"
                                       placeholder="••••••••">
                                <button type="button" onclick="togglePwdVisibility('password_baru', 'eye_new')" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-cyan-600 dark:hover:text-cyan-300 transition-colors p-1" tabindex="-1">
                                    <span id="eye_new" class="text-sm font-mono">👁️</span>
                                </button>
                            </div>

                            <!-- Real-time strength segments bar -->
                            <div class="pt-2 flex items-center gap-1.5 select-none">
                                <div id="strength_seg_1" class="h-1.5 rounded-full flex-1 bg-slate-200 dark:bg-slate-700 transition-colors duration-300"></div>
                                <div id="strength_seg_2" class="h-1.5 rounded-full flex-1 bg-slate-200 dark:bg-slate-700 transition-colors duration-300"></div>
                                <div id="strength_seg_3" class="h-1.5 rounded-full flex-1 bg-slate-200 dark:bg-slate-700 transition-colors duration-300"></div>
                                <div id="strength_seg_4" class="h-1.5 rounded-full flex-1 bg-slate-200 dark:bg-slate-700 transition-colors duration-300"></div>
                            </div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium">Kekuatan: <span id="strength_label" class="font-bold">Belum diisi</span></p>
                        </div>

                        <!-- Checklist Syarat Password -->
                        <div class="bg-slate-50/50 dark:bg-slate-900/30 border border-slate-200/50 dark:border-slate-850 rounded-xl p-4 text-xs space-y-2 select-none">
                            <div id="req_length" class="flex items-center gap-2 text-slate-450 dark:text-slate-500 transition-colors duration-200">
                                <span class="check-icon font-mono text-sm">○</span>
                                <span><?php echo t('req_min_8_chars'); ?></span>
                            </div>
                            <div id="req_number" class="flex items-center gap-2 text-slate-450 dark:text-slate-500 transition-colors duration-200">
                                <span class="check-icon font-mono text-sm">○</span>
                                <span><?php echo t('req_contain_number'); ?></span>
                            </div>
                            <div id="req_symbol" class="flex items-center gap-2 text-slate-450 dark:text-slate-500 transition-colors duration-200">
                                <span class="check-icon font-mono text-sm">○</span>
                                <span><?php echo t('req_contain_symbol'); ?></span>
                            </div>
                            <div id="req_capital" class="flex items-center gap-2 text-slate-450 dark:text-slate-500 transition-colors duration-200">
                                <span class="check-icon font-mono text-sm">○</span>
                                <span><?php echo t('req_contain_capital'); ?></span>
                            </div>
                        </div>

                        <!-- Konfirmasi Password Baru -->
                        <div class="space-y-2">
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2"><?php echo t('confirm_new_password'); ?></label>
                            <div class="relative">
                                <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500 pointer-events-none">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                </span>
                                <input type="password" name="konfirmasi_password_baru" id="konfirmasi_password_baru" required
                                       class="input-glow w-full rounded-xl pl-11 pr-11 py-3 text-sm text-slate-800 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-650"
                                       placeholder="••••••••">
                                <button type="button" onclick="togglePwdVisibility('konfirmasi_password_baru', 'eye_confirm')" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-cyan-600 dark:hover:text-cyan-300 transition-colors p-1" tabindex="-1">
                                    <span id="eye_confirm" class="text-sm font-mono">👁️</span>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="btn-neon w-full rounded-xl py-3.5 text-sm font-semibold text-white tracking-wide mt-2">
                            Reset Password Sekarang →
                        </button>
                    </form>
                <?php endif; ?>

                <div class="mt-6 text-center">
                    <a href="<?php echo route('pages/login.php'); ?>" class="text-sm font-semibold text-cyan-600 dark:text-cyan-400 hover:underline">
                        ← Kembali ke Halaman Login
                    </a>
                </div>

                <p class="mt-8 text-center text-xs text-slate-500 dark:text-slate-600">
                    © <?php echo date('Y'); ?> E-Raport SMP · Semua Hak Dilindungi
                </p>
            </div>
        </div>
    </main>

    <script>
    function togglePwdVisibility(inputId, eyeId) {
        const el = document.getElementById(inputId);
        const eye = document.getElementById(eyeId);
        if (!el || !eye) return;
        if (el.type === 'password') {
            el.type = 'text';
            eye.textContent = '🙈';
        } else {
            el.type = 'password';
            eye.textContent = '👁️';
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        // Theme switcher
        const root = document.documentElement;
        const key = 'eraport-theme';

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

        const pwdInput = document.getElementById('password_baru');
        if (!pwdInput) return;

        const requirements = {
            length: { regex: /.{8,}/, el: document.getElementById('req_length') },
            number: { regex: /[0-9]/, el: document.getElementById('req_number') },
            symbol: { regex: /[^A-Za-z0-9]/, el: document.getElementById('req_symbol') },
            capital: { regex: /[A-Z]/, el: document.getElementById('req_capital') }
        };
        const segments = [
            document.getElementById('strength_seg_1'),
            document.getElementById('strength_seg_2'),
            document.getElementById('strength_seg_3'),
            document.getElementById('strength_seg_4')
        ];
        const strengthLabel = document.getElementById('strength_label');

        pwdInput.addEventListener('input', function() {
            const val = pwdInput.value;
            let score = 0;
            
            for (const key in requirements) {
                const req = requirements[key];
                if (req.regex.test(val)) {
                    req.el.classList.remove('text-slate-450', 'dark:text-slate-500');
                    req.el.classList.add('text-emerald-500');
                    req.el.querySelector('.check-icon').textContent = '✓';
                    score++;
                } else {
                    req.el.classList.remove('text-emerald-500');
                    req.el.classList.add('text-slate-450', 'dark:text-slate-500');
                    req.el.querySelector('.check-icon').textContent = '○';
                }
            }

            // Reset segments colors
            segments.forEach(seg => {
                seg.className = 'h-1.5 rounded-full flex-1 bg-slate-200 dark:bg-slate-700 transition-colors duration-300';
            });

            if (val.length === 0) {
                strengthLabel.textContent = 'Belum diisi';
                strengthLabel.className = 'text-xs text-slate-500';
            } else if (score === 1) {
                strengthLabel.textContent = 'Lemah';
                strengthLabel.className = 'text-xs text-rose-500 font-bold';
                segments[0].classList.add('bg-rose-500');
                segments[0].classList.remove('bg-slate-200', 'dark:bg-slate-700');
            } else if (score >= 2 && score <= 3) {
                strengthLabel.textContent = 'Sedang';
                strengthLabel.className = 'text-xs text-amber-500 font-bold';
                for (let i = 0; i < score; i++) {
                    segments[i].classList.add('bg-amber-500');
                    segments[i].classList.remove('bg-slate-200', 'dark:bg-slate-700');
                }
            } else if (score === 4) {
                strengthLabel.textContent = 'Kuat';
                strengthLabel.className = 'text-xs text-emerald-500 font-bold';
                segments.forEach(seg => {
                    seg.classList.add('bg-emerald-500');
                    seg.classList.remove('bg-slate-200', 'dark:bg-slate-700');
                });
            }
        });
    });
    </script>

</body>
</html>
