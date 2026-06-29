<?php
// CSRF Protection System
class CSRFProtection {
    private static $token_name = 'csrf_token';
    private static $token_length = 32;
    
    /**
     * Generate CSRF token
     */
    public static function generateToken(): string {
        if (!isset($_SESSION[self::$token_name])) {
            $_SESSION[self::$token_name] = bin2hex(random_bytes(self::$token_length));
        }
        return $_SESSION[self::$token_name];
    }
    
    /**
     * Get CSRF token for forms
     */
    public static function getToken(): string {
        return self::generateToken();
    }
    
    /**
     * Verify CSRF token
     */
    public static function verifyToken(string $token): bool {
        if (!isset($_SESSION[self::$token_name])) {
            return false;
        }
        return hash_equals($_SESSION[self::$token_name], $token);
    }
    
    /**
     * Generate CSRF token input field
     */
    public static function tokenField(): string {
        $token = self::getToken();
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token) . '">';
    }
    
    /**
     * Verify CSRF token from POST data
     */
    public static function verifyPost(): bool {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return true; // Only verify POST requests
        }
        
        $token = $_POST['csrf_token'] ?? '';
        return self::verifyToken($token);
    }
    
    /**
     * Require CSRF verification (throws exception if invalid)
     */
    public static function requireVerification(): void {
        if (!self::verifyPost()) {
            throw new SecurityException('CSRF token verification failed');
        }
    }
}

// Security Exception class
class SecurityException extends Exception {
    public function __construct(string $message = "Security violation", int $code = 0, Throwable $previous = null) {
        parent::__construct($message, $code, $previous);
    }
}

// Input Validation System
class InputValidator {
    /**
     * Sanitize string input
     */
    public static function sanitizeString(string $input, int $max_length = 255): string {
        $input = trim($input);
        $input = htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
        return substr($input, 0, $max_length);
    }
    
    /**
     * Validate email
     */
    public static function validateEmail(string $email): bool {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
    
    /**
     * Validate password strength
     */
    public static function validatePassword(string $password): array {
        $errors = [];
        
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long';
        }
        
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Password must contain at least one uppercase letter';
        }
        
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'Password must contain at least one lowercase letter';
        }
        
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain at least one number';
        }
        
        if (!preg_match('/[^A-Za-z0-9]/', $password)) {
            $errors[] = 'Password must contain at least one special character';
        }
        
        return $errors;
    }
    
    /**
     * Validate integer
     */
    public static function validateInteger(string $input, int $min = null, int $max = null): int {
        $value = filter_var($input, FILTER_VALIDATE_INT);
        if ($value === false) {
            throw new InvalidArgumentException('Invalid integer value');
        }
        
        if ($min !== null && $value < $min) {
            throw new InvalidArgumentException("Value must be at least $min");
        }
        
        if ($max !== null && $value > $max) {
            throw new InvalidArgumentException("Value must be at most $max");
        }
        
        return $value;
    }
    
    /**
     * Validate required fields
     */
    public static function validateRequired(array $data, array $required_fields): void {
        foreach ($required_fields as $field) {
            if (!isset($data[$field]) || empty(trim($data[$field]))) {
                throw new InvalidArgumentException("Field '$field' is required");
            }
        }
    }
}

// Rate Limiting System
class RateLimiter {
    private static $max_attempts = 5;
    private static $time_window = 900; // 15 minutes
    
    /**
     * Check if IP is rate limited
     */
    public static function isRateLimited(string $ip, string $action = 'login'): bool {
        $key = "rate_limit_{$action}_{$ip}";
        
        if (!isset($_SESSION[$key])) {
            $_SESSION[$key] = ['count' => 0, 'first_attempt' => time()];
            return false;
        }
        
        $data = $_SESSION[$key];
        
        // Reset if time window has passed
        if (time() - $data['first_attempt'] > self::$time_window) {
            $_SESSION[$key] = ['count' => 0, 'first_attempt' => time()];
            return false;
        }
        
        return $data['count'] >= self::$max_attempts;
    }
    
    /**
     * Record failed attempt
     */
    public static function recordFailedAttempt(string $ip, string $action = 'login'): void {
        $key = "rate_limit_{$action}_{$ip}";
        
        if (!isset($_SESSION[$key])) {
            $_SESSION[$key] = ['count' => 1, 'first_attempt' => time()];
        } else {
            $_SESSION[$key]['count']++;
        }
    }
    
    /**
     * Clear rate limit for IP
     */
    public static function clearRateLimit(string $ip, string $action = 'login'): void {
        $key = "rate_limit_{$action}_{$ip}";
        unset($_SESSION[$key]);
    }
    
    /**
     * Get remaining attempts
     */
    public static function getRemainingAttempts(string $ip, string $action = 'login'): int {
        $key = "rate_limit_{$action}_{$ip}";
        
        if (!isset($_SESSION[$key])) {
            return self::$max_attempts;
        }
        
        $data = $_SESSION[$key];
        
        // Reset if time window has passed
        if (time() - $data['first_attempt'] > self::$time_window) {
            return self::$max_attempts;
        }
        
        return max(0, self::$max_attempts - $data['count']);
    }
}

// Error Handler
class ErrorHandler {
    private static $log_file = __DIR__ . '/../logs/error.log';
    
    /**
     * Initialize error handling
     */
    public static function init(): void {
        // Create logs directory if it doesn't exist
        $log_dir = dirname(self::$log_file);
        if (!is_dir($log_dir)) {
            mkdir($log_dir, 0755, true);
        }
        
        // Set error handler
        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
    }
    
    /**
     * Handle PHP errors
     */
    public static function handleError(int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }
        
        $error = [
            'type' => 'Error',
            'severity' => $severity,
            'message' => $message,
            'file' => $file,
            'line' => $line,
            'timestamp' => date('Y-m-d H:i:s'),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ];
        
        self::logError($error);
        
        // Don't execute PHP internal error handler
        return true;
    }
    
    /**
     * Handle uncaught exceptions
     */
    public static function handleException(Throwable $exception): void {
        $error = [
            'type' => 'Exception',
            'class' => get_class($exception),
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $exception->getTraceAsString(),
            'timestamp' => date('Y-m-d H:i:s'),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ];
        
        self::logError($error);
        
        // Show user-friendly error page
        http_response_code(500);
        include __DIR__ . '/../templates/error.php';
        exit;
    }
    
    /**
     * Log error to file
     */
    private static function logError(array $error): void {
        $log_entry = json_encode($error) . "\n";
        file_put_contents(self::$log_file, $log_entry, FILE_APPEND | LOCK_EX);
    }
    
    /**
     * Get recent errors
     */
    public static function getRecentErrors(int $limit = 50): array {
        if (!file_exists(self::$log_file)) {
            return [];
        }
        
        $lines = file(self::$log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $errors = [];
        
        foreach (array_slice($lines, -$limit) as $line) {
            $error = json_decode($line, true);
            if ($error) {
                $errors[] = $error;
            }
        }
        
        return array_reverse($errors);
    }
}

// Backup System
class BackupSystem {
    private static $backup_dir = __DIR__ . '/../backups';
    
    /**
     * Create database backup
     */
    public static function createDatabaseBackup(): string {
        global $DB_HOST, $DB_NAME, $DB_USER, $DB_PASS;
        
        // Create backup directory
        if (!is_dir(self::$backup_dir)) {
            mkdir(self::$backup_dir, 0755, true);
        }
        
        $timestamp = date('Y-m-d_H-i-s');
        $filename = "backup_{$DB_NAME}_{$timestamp}.sql";
        $filepath = self::$backup_dir . '/' . $filename;
        
        // Create mysqldump command
        $command = sprintf(
            'mysqldump -h%s -u%s -p%s %s > %s',
            escapeshellarg($DB_HOST),
            escapeshellarg($DB_USER),
            escapeshellarg($DB_PASS),
            escapeshellarg($DB_NAME),
            escapeshellarg($filepath)
        );
        
        // Execute backup
        exec($command, $output, $return_code);
        
        if ($return_code !== 0) {
            throw new Exception('Database backup failed');
        }
        
        return $filepath;
    }
    
    /**
     * Get list of backups
     */
    public static function getBackups(): array {
        if (!is_dir(self::$backup_dir)) {
            return [];
        }
        
        $files = glob(self::$backup_dir . '/backup_*.sql');
        $backups = [];
        
        foreach ($files as $file) {
            $backups[] = [
                'filename' => basename($file),
                'filepath' => $file,
                'size' => filesize($file),
                'created' => filemtime($file)
            ];
        }
        
        // Sort by creation time (newest first)
        usort($backups, function($a, $b) {
            return $b['created'] - $a['created'];
        });
        
        return $backups;
    }
    
    /**
     * Restore database from backup
     */
    public static function restoreDatabase(string $backup_file): void {
        global $DB_HOST, $DB_NAME, $DB_USER, $DB_PASS;
        
        if (!file_exists($backup_file)) {
            throw new Exception('Backup file not found');
        }
        
        $command = sprintf(
            'mysql -h%s -u%s -p%s %s < %s',
            escapeshellarg($DB_HOST),
            escapeshellarg($DB_USER),
            escapeshellarg($DB_PASS),
            escapeshellarg($DB_NAME),
            escapeshellarg($backup_file)
        );
        
        exec($command, $output, $return_code);
        
        if ($return_code !== 0) {
            throw new Exception('Database restore failed');
        }
    }
    
    /**
     * Clean old backups (keep last 30 days)
     */
    public static function cleanOldBackups(): int {
        if (!is_dir(self::$backup_dir)) {
            return 0;
        }
        
        $files = glob(self::$backup_dir . '/backup_*.sql');
        $deleted = 0;
        $cutoff_time = time() - (30 * 24 * 60 * 60); // 30 days ago
        
        foreach ($files as $file) {
            if (filemtime($file) < $cutoff_time) {
                if (unlink($file)) {
                    $deleted++;
                }
            }
        }
        
        return $deleted;
    }
}
?>
