<?php
require_once __DIR__ . '/lib/phpqrcode.php';

/**
 * QR Code & barcode helpers for raport signatures.
 */
class BarcodeGenerator
{
    /** QR Code (kotak) — untuk tanda tangan raport. */
    public static function qrDataUri(string $text, int $size = 4, int $margin = 2): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'eraport_qr_');
        if ($tmp === false) {
            throw new RuntimeException('Gagal membuat file sementara QR Code.');
        }

        try {
            LocalQRcode::png($text, $tmp, QR_ECLEVEL_M, $size, $margin);
            $png = file_get_contents($tmp);
            if ($png === false || $png === '') {
                throw new RuntimeException('Gagal membuat gambar QR Code.');
            }
        } finally {
            @unlink($tmp);
        }

        return 'data:image/png;base64,' . base64_encode($png);
    }

    /** @deprecated Gunakan qrDataUri() untuk tanda tangan raport. */
    public static function code128DataUri(string $text, int $height = 56, int $moduleWidth = 2): string
    {
        return self::qrDataUri($text);
    }
}
