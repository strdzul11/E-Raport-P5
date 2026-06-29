<?php
require __DIR__ . '/../../config/config.php';

// Simple one-time seeder for default passwords. Remove this file after running once.

$defaults = [
    'admin@example.com' => 'admin123',
    'kepsek@example.com' => 'kepsek123',
    'guru@example.com' => 'guru123',
    'siswa@example.com' => 'siswa123',
];

$updated = 0;
foreach ($defaults as $email => $plain) {
    $stmt = $pdo->prepare('UPDATE pengguna SET password_hash = ? WHERE email = ?');
    $stmt->execute([password_hash($plain, PASSWORD_BCRYPT), $email]);
    $updated += $stmt->rowCount();
}

echo "Updated $updated pengguna. You can now login with the default credentials. Please delete this file: pages/dev/seed_passwords.php";


