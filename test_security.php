<?php
require __DIR__ . '/config/config.php';

echo "<h1>E-Raport SMP - Security Test</h1>";
echo "<p>✅ Security system loaded successfully!</p>";

// Test CSRF protection
echo "<h2>CSRF Token Test</h2>";
echo "<p>Token: " . CSRFProtection::getToken() . "</p>";

// Test input validation
echo "<h2>Input Validation Test</h2>";
$test_email = "test@example.com";
$test_password = "Test123!@#";
echo "<p>Email validation: " . (InputValidator::validateEmail($test_email) ? "✅ Valid" : "❌ Invalid") . "</p>";

$password_errors = InputValidator::validatePassword($test_password);
echo "<p>Password validation: " . (empty($password_errors) ? "✅ Valid" : "❌ " . implode(", ", $password_errors)) . "</p>";

// Test rate limiting
echo "<h2>Rate Limiting Test</h2>";
$test_ip = "127.0.0.1";
echo "<p>Rate limited: " . (RateLimiter::isRateLimited($test_ip, 'login') ? "❌ Yes" : "✅ No") . "</p>";
echo "<p>Remaining attempts: " . RateLimiter::getRemainingAttempts($test_ip, 'login') . "</p>";

// Test database connection
echo "<h2>Database Connection Test</h2>";
try {
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM pengguna");
    $result = $stmt->fetch();
    echo "<p>✅ Database connected - Users count: " . $result['count'] . "</p>";
} catch (Exception $e) {
    echo "<p>❌ Database error: " . $e->getMessage() . "</p>";
}

echo "<hr>";
echo "<p><a href='pages/login.php'>Go to Login Page</a></p>";
echo "<p><a href='pages/admin/maintenance.php'>Go to Maintenance Page</a></p>";
?>
