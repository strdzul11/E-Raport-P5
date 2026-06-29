<?php

/**
 * QR profil penandatangan raport (wali kelas / kepala sekolah).
 */
class SignatoryQR
{
    private const SECRET = 'ERAPORT_SMP';

    public static function getBaseUrl(): string
    {
        if (!empty($_SERVER['HTTP_HOST'])) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'];
            $script = $_SERVER['SCRIPT_NAME'] ?? '';
            $base = '/E-raport';
            if ($script && preg_match('#^(/.+?)/#', $script, $m)) {
                $base = rtrim($m[1], '/');
            }

            return $scheme . '://' . $host . $base;
        }

        return 'http://localhost/E-raport';
    }

    public static function buildSignature(string $role, int $studentId, int $yearId, int $semId, int $signerId): string
    {
        $payload = sprintf('%s|%d|%d|%d|%d', strtoupper($role), $studentId, $yearId, $semId, $signerId);

        return strtoupper(substr(hash('sha256', $payload . '|' . self::SECRET), 0, 12));
    }

    public static function verifySignature(
        string $role,
        int $studentId,
        int $yearId,
        int $semId,
        int $signerId,
        string $sig
    ): bool {
        if ($sig === '') {
            return false;
        }

        return hash_equals(self::buildSignature($role, $studentId, $yearId, $semId, $signerId), strtoupper($sig));
    }

    public static function buildProfileUrl(
        string $role,
        int $studentId,
        int $yearId,
        int $semId,
        int $signerId
    ): string {
        $role = strtolower($role);
        $sig = self::buildSignature($role, $studentId, $yearId, $semId, $signerId);
        $query = http_build_query([
            'role' => $role,
            'student' => $studentId,
            'year' => $yearId,
            'sem' => $semId,
            'signer' => $signerId,
            'sig' => $sig,
        ]);

        return self::getBaseUrl() . '/pages/public/signatory.php?' . $query;
    }

    public static function roleLabel(string $role, bool $english = false): string
    {
        $role = strtolower($role);
        if ($role === 'wk') {
            return $english ? 'Homeroom Teacher' : 'Wali Kelas';
        }
        if ($role === 'ks') {
            return $english ? 'Principal' : 'Kepala Sekolah';
        }

        return $english ? 'Signatory' : 'Penandatangan';
    }

    public static function roleBadgeClass(string $role): string
    {
        return strtolower($role) === 'ks'
            ? 'bg-violet-100 text-violet-800 border-violet-200'
            : 'bg-blue-100 text-blue-800 border-blue-200';
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $initials = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $initials !== '' ? $initials : '?';
    }
}
