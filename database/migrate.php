<?php
/**
 * Run database migrations (CLI or browser with ?key= from APP_MIGRATE_KEY).
 *
 * Usage:
 *   php database/migrate.php
 *   php database/migrate.php --schema-only
 */

declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/config/bootstrap.php';

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    $expectedKey = getenv('APP_MIGRATE_KEY') ?: '';
    if ($expectedKey === '' || ($_GET['key'] ?? '') !== $expectedKey) {
        http_response_code(403);
        exit('Forbidden. Set APP_MIGRATE_KEY and pass ?key= for browser access.');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$DB_HOST = getenv('DB_HOST') ?: '127.0.0.1';
$DB_NAME = getenv('DB_NAME') ?: 'eraport_smp';
$DB_USER = getenv('DB_USER') ?: 'root';
$DB_PASS = getenv('DB_PASS') ?: '';

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    exit("Database connection failed: {$e->getMessage()}\n");
}

require_once $root . '/config/schema.php';

$schemaOnly = $isCli && in_array('--schema-only', $argv ?? [], true);

function log_step(string $msg): void
{
    echo $msg . PHP_EOL;
}

if (!$schemaOnly) {
    $migrations = [
        'migration_merdeka_raport.sql',
        'migration_p5.sql',
        'migration_achievements.sql',
        'migration_workflow.sql',
    ];

    foreach ($migrations as $file) {
        $path = __DIR__ . '/' . $file;
        if (!is_file($path)) {
            log_step("Skip (missing): $file");
            continue;
        }
        log_step("Running SQL: $file");
        $sql = file_get_contents($path);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            if ($statement === '' || str_starts_with($statement, '--')) {
                continue;
            }
            try {
                $pdo->exec($statement);
            } catch (PDOException $e) {
                if (str_contains($e->getMessage(), 'Duplicate') || str_contains($e->getMessage(), 'already exists')) {
                    continue;
                }
                log_step("  Warning: " . $e->getMessage());
            }
        }
    }
}

log_step('Applying PHP schema helpers (Merdeka)...');
Schema::migrateAll($pdo);
log_step('Done.');
