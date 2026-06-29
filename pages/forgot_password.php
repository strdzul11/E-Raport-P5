<?php
require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/school_settings.php';
require_once __DIR__ . '/../templates/language_switcher.php';

$loginBranding = SchoolSettings::getBranding($pdo);
$error = '';
$success = '';
$simulatedLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        CSRFProtection::requireVerification();

        $nisn = InputValidator::sanitizeString($_POST['nisn'] ?? '', 50);
        InputValidator::validateRequired($_POST, ['nisn']);

        // Find student and user
        $stmt = $pdo->prepare('
            SELECT s.id, s.user_id, s.name, o.mother_phone, o.father_phone, o.guardian_phone, o.mother_name, o.father_name,
                   (SELECT email FROM pengguna WHERE id = s.user_id) as email
            FROM siswa s
            LEFT JOIN orang_tua o ON o.student_id = s.id
            WHERE s.nisn = ?
            LIMIT 1
        ');
        $stmt->execute([$nisn]);
        $student = $stmt->fetch();

        if (!$student) {
            throw new InvalidArgumentException('Siswa dengan NISN tersebut tidak ditemukan.');
        }

        // Student email logic: We look for the student's email from the pengguna table.
        $studentEmail = $student['email'] ?? '';

        if (empty($studentEmail)) {
            // Mock student email for local testing if empty
            $studentEmail = strtolower(str_replace(' ', '', $student['name'])) . '@example.com';
            // Automatically save this mockup email to database so it's registered
            $updateEmail = $pdo->prepare('UPDATE pengguna SET email = ? WHERE id = ?');
            $updateEmail->execute([$studentEmail, $student['user_id']]);
        }

        // Generate reset token
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));

        $ins = $pdo->prepare('
            INSERT INTO reset_password (user_id, token, expires_at, used)
            VALUES (?, ?, ?, 0)
        ');
        $ins->execute([$student['user_id'], $token, $expires]);

        $resetLink = route('pages/reset_password.php?token=' . $token);
        
        // Construct absolute URL for the email link
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $absoluteResetLink = $scheme . '://' . $host . $resetLink;
        
        // Attempt to send real email via PHPMailer if SMTP is configured
        $emailSent = \App\Services\MailService::sendPasswordResetLink($studentEmail, $student['name'], $absoluteResetLink);
        
        if ($emailSent) {
            $simulatedLink = '';
        } else {
            $simulatedLink = $absoluteResetLink;
        }

        $success = str_replace('{email}', '<strong>' . htmlspecialchars($studentEmail) . '</strong>', t('reset_link_sent'));
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Exception $e) {
        $error = 'Gagal mengirim permintaan reset password. Coba lagi.';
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
    <title><?php echo htmlspecialchars(t('forgot_password_title')); ?> — <?php echo htmlspecialchars($loginBranding['name']); ?></title>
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
                    <h2 class="font-display text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white"><?php echo t('forgot_password_title'); ?></h2>
                    <p class="mt-2 text-sm text-slate-600 dark:text-slate-400 leading-normal">
                        <?php echo t('forgot_password_instructions'); ?>
                    </p>
                </div>

                <!-- Alert messages -->
                <?php if ($error): ?>
                    <div class="mb-5 rounded-xl border border-red-400/30 bg-red-500/10 px-4 py-3 text-sm text-red-800 dark:text-red-200 flex items-start gap-2">
                        <span class="text-red-600 dark:text-red-400 shrink-0">⚠️</span>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="space-y-4 mb-5">
                        <div class="rounded-xl border border-emerald-400/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-800 dark:text-emerald-250 flex items-start gap-2">
                            <span class="text-emerald-600 dark:text-emerald-400 shrink-0">✓</span>
                            <span><?php echo $success; ?></span>
                        </div>

                        <!-- Simulation Info (Local Testing Helper) -->
                        <?php if ($simulatedLink): ?>
                            <div class="p-4 rounded-xl bg-blue-50 dark:bg-blue-950/20 border border-blue-200/50 dark:border-blue-900/30 text-xs text-blue-800 dark:text-blue-200 space-y-2">
                                <strong class="block">🔗 [SIMULASI EMAIL SISWA]</strong>
                                <p>Karena dijalankan di localhost, silakan klik tautan di bawah ini untuk mereset password siswa:</p>
                                <a href="<?php echo $simulatedLink; ?>" class="font-mono text-cyan-600 dark:text-cyan-400 hover:underline break-all block p-2 bg-white dark:bg-slate-900 rounded border border-slate-200 dark:border-slate-750">
                                    <?php echo $simulatedLink; ?>
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- Request Form -->
                <?php if (!$success): ?>
                    <form method="post" class="space-y-5">
                        <?php echo CSRFProtection::tokenField(); ?>
                        
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">NISN Siswa</label>
                            <div class="relative">
                                <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500 pointer-events-none">
                                    <!-- ID Card / Badge Icon -->
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.33 0 4 1 4 2v1H5v-1c0-1 2.67-2 4-2z"/>
                                    </svg>
                                </span>
                                <input
                                    class="input-glow w-full rounded-xl pl-11 pr-4 py-3 text-sm text-slate-800 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-650"
                                    type="text"
                                    name="nisn"
                                    required
                                    autofocus
                                    placeholder="Masukkan 10 digit NISN"
                                />
                            </div>
                        </div>

                        <button type="submit" class="btn-neon w-full rounded-xl py-3.5 text-sm font-semibold text-white tracking-wide mt-2">
                            Kirim Link Reset →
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
    (function () {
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
    })();
    </script>
</body>
</html>

