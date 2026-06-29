<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/bootstrap.php';

// Optional local env (copy .env.example → .env)
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value, " \t\"'");
        if ($key !== '' && getenv($key) === false) {
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }
}

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/languages.php';
require_once __DIR__ . '/download.php';
require_once __DIR__ . '/p5.php';

$DB_HOST = getenv('DB_HOST') ?: '127.0.0.1';
$DB_NAME = getenv('DB_NAME') ?: 'eraport_smp';
$DB_USER = getenv('DB_USER') ?: 'root';
$DB_PASS = getenv('DB_PASS') ?: '';

try {
    $pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('Database connection failed: ' . htmlspecialchars($e->getMessage()));
}

require_once __DIR__ . '/schema.php';
Schema::bootstrap($pdo);

function app_base_path(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $env = getenv('APP_BASE_PATH');
    if ($env !== false && $env !== '') {
        $cached = rtrim(str_replace('\\', '/', $env), '/');

        return $cached;
    }

    $projectRoot = realpath(dirname(__DIR__));
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    if ($projectRoot && $docRoot && str_starts_with($projectRoot, $docRoot)) {
        $cached = str_replace('\\', '/', substr($projectRoot, strlen($docRoot)));
        if ($cached === '/') {
            $cached = '';
        }

        return $cached;
    }

    $cached = '/E-raport';

    return $cached;
}

function isLoggedIn(): bool
{
    if (!isset($_SESSION['user'])) {
        return false;
    }

    $timeout = 8 * 60 * 60;
    if (isset($_SESSION['user']['last_activity']) && (time() - $_SESSION['user']['last_activity']) > $timeout) {
        session_destroy();

        return false;
    }

    $_SESSION['user']['last_activity'] = time();

    // Verify session active status against database (multi-session invalidation check)
    global $pdo;
    if (isset($pdo) && isset($_SESSION['user']['id'])) {
        try {
            $stmt = $pdo->prepare('
                SELECT is_active 
                FROM log_aktivitas 
                WHERE user_id = ? AND session_id = ? AND activity_type = "login_success" 
                ORDER BY id DESC LIMIT 1
            ');
            $stmt->execute([$_SESSION['user']['id'], session_id()]);
            $isActive = $stmt->fetchColumn();
            if ($isActive === 0 || $isActive === '0') {
                session_destroy();
                return false;
            }
        } catch (Throwable $e) {
            // Ignore if DB not ready
        }
    }

    // Force change password redirect
    if (!empty($_SESSION['user']['force_change_password'])) {
        $currentScript = $_SERVER['SCRIPT_NAME'] ?? '';
        if (
            strpos($currentScript, 'security.php') === false && 
            strpos($currentScript, 'logout.php') === false && 
            strpos($currentScript, 'login.php') === false
        ) {
            $_SESSION['flash_warning'] = 'Anda menggunakan password default. Silakan ganti password terlebih dahulu demi keamanan akun.';
            header('Location: ' . route('pages/siswa/security.php'));
            exit;
        }
    }

    return true;
}

function requireRole(array $roles): void
{
    if (!isLoggedIn() || !in_array($_SESSION['user']['role'], $roles, true)) {
        header('Location: ' . route('pages/login.php'));
        exit;
    }
}

function route(string $path): string
{
    $base = app_base_path();
    $path = ltrim(str_replace('\\', '/', $path), '/');
    if ($base === '') {
        return '/' . $path;
    }

    return $base . '/' . $path;
}

function app_debug_enabled(): bool
{
    $v = getenv('APP_DEBUG');
    if ($v === false || $v === '') {
        return false;
    }

    return in_array(strtolower((string) $v), ['1', 'true', 'yes', 'on'], true);
}

/** Auto DDL on request — enable only in dev (APP_SCHEMA_AUTO=1). Production: use php database/migrate.php */
function app_schema_auto_migrate(): bool
{
    $v = getenv('APP_SCHEMA_AUTO');
    if ($v === false || $v === '') {
        return app_debug_enabled();
    }

    return in_array(strtolower((string) $v), ['1', 'true', 'yes', 'on'], true);
}

function require_csrf_or_redirect(string $relativeRoutePath): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    try {
        CSRFProtection::requireVerification();
    } catch (SecurityException $e) {
        $_SESSION['flash_error'] = t('csrf_verification_failed');
        header('Location: ' . route($relativeRoutePath));
        exit;
    }
}

function secureRedirect(string $url): void
{
    if (strpos($url, 'http') === 0 && !strpos($url, $_SERVER['HTTP_HOST'])) {
        $url = route('index.php');
    }
    header('Location: ' . $url);
    exit;
}

function sanitizeOutput(string $string): string
{
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

function validateFileUpload(array $file, array $allowed_types = ['jpg', 'jpeg', 'png', 'pdf'], int $max_size = 5242880): array
{
    $errors = [];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'File upload error';

        return $errors;
    }

    $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($file_extension, $allowed_types, true)) {
        $errors[] = 'File type not allowed';
    }

    if ($file['size'] > $max_size) {
        $errors[] = 'File too large';
    }

    return $errors;
}
