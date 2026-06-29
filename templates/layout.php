<?php 
if (!isset($title)) { $title = 'E-Raport SMP'; }
$current_lang = getCurrentLanguage();
require_once __DIR__ . '/../config/school_settings.php';
$appBranding = isset($pdo) ? SchoolSettings::getBranding($pdo) : [
    'name' => 'E-Raport SMP',
    'logo_url' => null,
];
?>
<!doctype html>
<html lang="<?php echo $current_lang; ?>">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php echo htmlspecialchars($title); ?></title>
	<?php if (!empty($appBranding['logo_url'])): 
		$logoFile = __DIR__ . '/../public/' . ($appBranding['logo_path'] ?? '');
		$v = is_file($logoFile) ? filemtime($logoFile) : time();
	?>
	<link rel="icon" href="<?php echo htmlspecialchars($appBranding['logo_url']); ?>?v=<?php echo $v; ?>" />
	<?php endif; ?>
	<link rel="stylesheet" href="<?php echo route('public/tailwind.css'); ?>" />
	<link rel="stylesheet" href="<?php echo route('public/dark-mode-fixes.css'); ?>" />
	<script src="https://cdn.tailwindcss.com"></script>
	<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
	<script>
		// Tailwind theme config
		tailwind.config = {
			theme: {
				extend: {
					colors: {
						primary: {
							DEFAULT: '#2563eb',
							fg: '#ffffff'
						}
					}
				}
			},
			darkMode: 'class'
		};
	</script>
</head>
<body class="min-h-screen flex flex-col bg-gradient-to-br from-slate-50 to-slate-100 text-slate-900 dark:from-slate-900 dark:to-slate-950 dark:text-slate-100">
	<header class="sticky top-0 z-30 bg-white/40 dark:bg-slate-900/40 backdrop-blur-md border-b border-slate-200/40 dark:border-slate-800/40 shadow-sm transition-colors duration-200">
		<div class="max-w-7xl mx-auto px-4 py-3 flex items-center justify-between">
			<a href="<?php echo route('index.php'); ?>" class="flex items-center gap-2.5 min-w-0">
				<?php if ($appBranding['logo_url']): ?>
				<img src="<?php echo htmlspecialchars($appBranding['logo_url']); ?>" alt="" class="h-9 w-9 rounded-lg object-contain bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shrink-0" />
				<?php else: ?>
				<span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-primary/10 text-primary shrink-0 text-sm font-bold"><?php echo htmlspecialchars(mb_substr($appBranding['name'], 0, 2)); ?></span>
				<?php endif; ?>
				<span class="font-semibold text-lg tracking-tight truncate max-w-[200px] sm:max-w-none"><?php echo htmlspecialchars($appBranding['name']); ?></span>
			</a>
			<nav class="flex items-center gap-3">
				<button id="mobileMenuBtn" class="lg:hidden px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800" title="Menu">☰</button>
				<?php include __DIR__ . '/language_switcher.php'; echo renderLanguageSwitcher(); ?>
				<?php include __DIR__ . '/notification_bell.php'; echo renderNotificationBell(); ?>
				<button id="themeToggle" class="relative inline-flex items-center justify-center p-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-white/50 dark:bg-slate-900/50 hover:bg-slate-100 dark:hover:bg-slate-800 hover:scale-105 active:scale-95 transition-all duration-300 text-slate-500 dark:text-slate-400 focus:outline-none overflow-hidden group shadow-sm" title="<?php echo t('theme'); ?>">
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
				<?php if (isLoggedIn()): ?>
					<span class="hidden sm:inline text-sm text-slate-600 dark:text-slate-300"><?php echo t('role'); ?>: <b><?php echo t($_SESSION['user']['role']); ?></b></span>
					<a class="px-3 py-1.5 rounded-md bg-primary text-white hover:bg-blue-700" 
					   href="<?php echo route('pages/logout.php'); ?>"
					   data-confirm="<?php echo htmlspecialchars(t('logout_confirm_message')); ?>"
					   data-confirm-title="<?php echo htmlspecialchars(t('logout_confirm_title')); ?>"
					   data-confirm-yes="<?php echo htmlspecialchars(t('logout_confirm_yes')); ?>"
					   data-confirm-no="<?php echo htmlspecialchars(t('logout_confirm_no')); ?>"
					   data-confirm-type="question"><?php echo t('logout'); ?></a>
				<?php else: ?>
					<a class="px-3 py-1.5 rounded-md bg-primary text-white hover:bg-blue-700" href="<?php echo route('pages/login.php'); ?>"><?php echo t('login'); ?></a>
				<?php endif; ?>
			</nav>
		</div>
	</header>
	<main class="relative flex-1">
		<div class="pointer-events-none absolute inset-0 bg-[radial-gradient(60%_40%_at_100%_0%,rgba(37,99,235,0.18),transparent_60%),radial-gradient(40%_30%_at_0%_100%,rgba(14,165,233,0.18),transparent_60%)]"></div>
		<?php if (isLoggedIn()): ?>
		<div class="flex">
			<?php $sidebarVariant='desktop'; include __DIR__ . '/sidebar.php'; ?>
			<div class="min-w-0 flex-1">
				<div class="max-w-7xl mx-auto px-4 py-8 pb-24">
					<?php
					if (!empty($_SESSION['flash_success'])) {
						$__flashOk = (string) $_SESSION['flash_success'];
						unset($_SESSION['flash_success']);
						?>
						<script>
							window.addEventListener('DOMContentLoaded', () => {
								Swal.fire({
									icon: 'success',
									title: 'Berhasil',
									text: <?php echo json_encode($__flashOk); ?>,
									timer: 3000,
									timerProgressBar: true,
									toast: true,
									position: 'top-end',
									showConfirmButton: false,
									background: document.documentElement.classList.contains('dark') ? '#1e293b' : '#ffffff',
									color: document.documentElement.classList.contains('dark') ? '#f3f4f6' : '#1f2937'
								});
							});
						</script>
						<?php
					}
					if (!empty($_SESSION['flash_error'])) {
						$__flashErr = (string) $_SESSION['flash_error'];
						unset($_SESSION['flash_error']);
						?>
						<script>
							window.addEventListener('DOMContentLoaded', () => {
								Swal.fire({
									icon: 'error',
									title: 'Error',
									text: <?php echo json_encode($__flashErr); ?>,
									timer: 4000,
									timerProgressBar: true,
									toast: true,
									position: 'top-end',
									showConfirmButton: false,
									background: document.documentElement.classList.contains('dark') ? '#1e293b' : '#ffffff',
									color: document.documentElement.classList.contains('dark') ? '#f3f4f6' : '#1f2937'
								});
							});
						</script>
						<?php
					}
					if (!empty($_SESSION['flash_warning'])) {
						$__flashWarn = (string) $_SESSION['flash_warning'];
						unset($_SESSION['flash_warning']);
						?>
						<script>
							window.addEventListener('DOMContentLoaded', () => {
								Swal.fire({
									icon: 'warning',
									title: 'Peringatan',
									text: <?php echo json_encode($__flashWarn); ?>,
									timer: 5000,
									timerProgressBar: true,
									toast: true,
									position: 'top-end',
									showConfirmButton: false,
									background: document.documentElement.classList.contains('dark') ? '#1e293b' : '#ffffff',
									color: document.documentElement.classList.contains('dark') ? '#f3f4f6' : '#1f2937'
								});
							});
						</script>
						<?php
					}
					?>
					<?php if (isset($content)) { echo $content; } ?>
				</div>
			</div>
		</div>
		<?php $sidebarVariant='mobile'; include __DIR__ . '/sidebar.php'; ?>
		<?php else: ?>
			<div class="relative max-w-7xl mx-auto px-4 py-8 pb-24">
				<?php if (isset($content)) { echo $content; } ?>
			</div>
		<?php endif; ?>
	</main>
	<footer class="sticky bottom-0 z-30 border-t border-slate-200/40 dark:border-slate-800/40 bg-white/45 dark:bg-slate-900/45 backdrop-blur-md py-4 text-center text-xs text-slate-500 dark:text-slate-400 transition-colors duration-200">
		&copy; <?php echo date('Y'); ?> E-Raport SMP - <?php echo t('all_rights_reserved'); ?>
	</footer>
	<script>
		(function(){
			const root = document.documentElement;
			const key = 'eraport-theme';
			if(localStorage.getItem(key)==='dark' || (!localStorage.getItem(key) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
				root.classList.add('dark');
			}
			document.getElementById('themeToggle')?.addEventListener('click', function(){
				root.classList.toggle('dark');
				localStorage.setItem(key, root.classList.contains('dark') ? 'dark' : 'light');
			});

			// Mobile sidebar toggle
			const btn = document.getElementById('mobileMenuBtn');
			const sidebar = document.getElementById('mobileSidebar');
			btn?.addEventListener('click', () => { sidebar?.classList.remove('hidden'); });
			sidebar?.addEventListener('click', (e) => {
				const target = e.target;
				if (target && target.getAttribute && target.getAttribute('data-close') === 'mobileSidebar') {
					sidebar.classList.add('hidden');
				}
			});

			// Language dropdown toggle
			const languageToggle = document.getElementById('languageToggle');
			const languageDropdown = document.getElementById('languageDropdown');
			languageToggle?.addEventListener('click', (e) => {
				e.stopPropagation();
				languageDropdown?.classList.toggle('hidden');
			});
			
			// Close language dropdown when clicking outside
			document.addEventListener('click', () => {
				languageDropdown?.classList.add('hidden');
			});

			// SweetAlert confirm interceptors
			document.addEventListener('click', function(e) {
				let target = e.target.closest('[data-confirm]');
				if (!target || target.tagName === 'FORM') return;

				e.preventDefault();
				
				let message = target.getAttribute('data-confirm');
				let title = target.getAttribute('data-confirm-title') || 'Apakah Anda yakin?';
				let confirmText = target.getAttribute('data-confirm-yes') || 'Ya';
				let cancelText = target.getAttribute('data-confirm-no') || 'Batal';
				let type = target.getAttribute('data-confirm-type') || 'warning';

				Swal.fire({
					title: title,
					text: message,
					icon: type,
					showCancelButton: true,
					confirmButtonColor: '#0891b2',
					cancelButtonColor: '#e11d48',
					confirmButtonText: confirmText,
					cancelButtonText: cancelText,
					background: document.documentElement.classList.contains('dark') ? '#1e293b' : '#ffffff',
					color: document.documentElement.classList.contains('dark') ? '#f3f4f6' : '#1f2937'
				}).then((result) => {
					if (result.isConfirmed) {
						if (target.tagName === 'A') {
							window.location.href = target.href;
						} else if (target.form) {
							let name = target.getAttribute('name');
							let value = target.getAttribute('value');
							if (name && value) {
								let hidden = document.createElement('input');
								hidden.type = 'hidden';
								hidden.name = name;
								hidden.value = value;
								target.form.appendChild(hidden);
							}
							let formConfirm = target.form.getAttribute('data-confirm');
							if (formConfirm) target.form.removeAttribute('data-confirm');
							target.form.submit();
							if (formConfirm) target.form.setAttribute('data-confirm', formConfirm);
						}
					}
				});
			});

			document.addEventListener('submit', function(e) {
				let form = e.target;
				if (form.hasAttribute('data-confirm')) {
					e.preventDefault();
					
					let message = form.getAttribute('data-confirm');
					let title = form.getAttribute('data-confirm-title') || 'Apakah Anda yakin?';
					let confirmText = form.getAttribute('data-confirm-yes') || 'Ya';
					let cancelText = form.getAttribute('data-confirm-no') || 'Batal';
					let type = form.getAttribute('data-confirm-type') || 'warning';

					Swal.fire({
						title: title,
						text: message,
						icon: type,
						showCancelButton: true,
						confirmButtonColor: '#0891b2',
						cancelButtonColor: '#e11d48',
						confirmButtonText: confirmText,
						cancelButtonText: cancelText,
						background: document.documentElement.classList.contains('dark') ? '#1e293b' : '#ffffff',
						color: document.documentElement.classList.contains('dark') ? '#f3f4f6' : '#1f2937'
					}).then((result) => {
						if (result.isConfirmed) {
							form.removeAttribute('data-confirm');
							form.submit();
						}
					});
				}
			});
		})();
	</script>
</body>
</html>


