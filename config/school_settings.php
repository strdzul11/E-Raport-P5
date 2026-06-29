<?php

class SchoolSettings
{
    private const LOGO_DIR = 'uploads/school';
    private const LOGO_SETTING_KEY = 'school_logo';
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    private const MAX_BYTES = 2_097_152; // 2 MB

    public static function uploadDir(): string
    {
        return dirname(__DIR__) . '/public/' . self::LOGO_DIR;
    }

    public static function get(PDO $pdo, string $key, string $default = ''): string
    {
        try {
            $stmt = $pdo->prepare('SELECT setting_value FROM pengaturan_aplikasi WHERE setting_key = ? LIMIT 1');
            $stmt->execute([$key]);
            $row = $stmt->fetch();

            return (string) ($row['setting_value'] ?? $default);
        } catch (Throwable $e) {
            return $default;
        }
    }

    public static function set(PDO $pdo, string $key, string $value): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO pengaturan_aplikasi(setting_key, setting_value) VALUES(?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $stmt->execute([$key, $value]);
    }

    /** @return array{name:string, address:string, city:string, npsn:string, principal_title:string, logo_url:?string, logo_path:?string} */
    public static function getBranding(PDO $pdo): array
    {
        $logoPath = self::get($pdo, self::LOGO_SETTING_KEY, '');
        $logoUrl = $logoPath !== '' ? route('public/' . $logoPath) : null;

        return [
            'name' => self::get($pdo, 'school_name', 'E-Raport SMP'),
            'address' => self::get($pdo, 'school_address', 'Jl. Pendidikan No. 1'),
            'city' => self::get($pdo, 'school_city', 'Kota Contoh'),
            'npsn' => self::get($pdo, 'school_npsn', '-'),
            'principal_title' => self::get($pdo, 'school_principal_title', 'Kepala Sekolah'),
            'logo_path' => $logoPath !== '' ? $logoPath : null,
            'logo_url' => $logoUrl,
        ];
    }

    public static function ensureUploadDir(): void
    {
        $dir = self::uploadDir();
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed>|null $file $_FILES['school_logo']
     */
    public static function saveSystemSettings(PDO $pdo, array $post, ?array $file = null): void
    {
        $schoolName = trim((string) ($post['school_name'] ?? ''));
        if ($schoolName === '') {
            $schoolName = 'E-Raport SMP';
        }

        self::set($pdo, 'school_name', $schoolName);
        self::set($pdo, 'school_address', trim((string) ($post['school_address'] ?? '')));
        self::set($pdo, 'school_city', trim((string) ($post['school_city'] ?? '')));
        self::set($pdo, 'school_npsn', trim((string) ($post['school_npsn'] ?? '')));
        self::set($pdo, 'school_principal_title', trim((string) ($post['school_principal_title'] ?? 'Kepala Sekolah')) ?: 'Kepala Sekolah');
        self::set($pdo, 'default_password', trim((string) ($post['default_password'] ?? '')) ?: 'password123');
        if (isset($post['raport_deadline'])) {
            self::set($pdo, 'raport_deadline', trim((string) $post['raport_deadline']));
        }

        if (!empty($post['remove_logo'])) {
            self::deleteLogoFile($pdo);
            self::set($pdo, self::LOGO_SETTING_KEY, '');
        } elseif ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            self::handleLogoUpload($pdo, $file);
        }
    }

    /** @param array<string, mixed> $file */
    public static function handleLogoUpload(PDO $pdo, array $file): void
    {
        $errors = validateFileUpload($file, self::ALLOWED_EXTENSIONS, self::MAX_BYTES);
        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw new InvalidArgumentException(t('logo_invalid_type'));
        }

        self::ensureUploadDir();
        self::deleteLogoFile($pdo);

        $filename = 'logo.' . ($ext === 'jpeg' ? 'jpg' : $ext);
        $relativePath = self::LOGO_DIR . '/' . $filename;
        $target = self::uploadDir() . '/' . $filename;

        if (!move_uploaded_file((string) $file['tmp_name'], $target)) {
            throw new RuntimeException(t('logo_upload_failed'));
        }

        self::set($pdo, self::LOGO_SETTING_KEY, $relativePath);
    }

    public static function deleteLogoFile(PDO $pdo): void
    {
        $current = self::get($pdo, self::LOGO_SETTING_KEY, '');
        if ($current === '') {
            return;
        }
        $full = dirname(__DIR__) . '/public/' . $current;
        if (is_file($full)) {
            @unlink($full);
        }
    }
}
