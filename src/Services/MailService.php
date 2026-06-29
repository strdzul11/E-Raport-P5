<?php

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class MailService
{
    /**
     * Checks if SMTP configurations are set in .env.
     */
    public static function isSmtpConfigured(): bool
    {
        $host = getenv('SMTP_HOST');
        $user = getenv('SMTP_USER');
        $pass = getenv('SMTP_PASS');
        return !empty($host) && !empty($user) && !empty($pass);
    }

    /**
     * Send a password reset email using SMTP if configured, or return false.
     */
    public static function sendPasswordResetLink(string $toEmail, string $studentName, string $resetLink): bool
    {
        if (!self::isSmtpConfigured()) {
            return false;
        }

        $mail = new PHPMailer(true);

        try {
            // Server settings
            $mail->isSMTP();
            $mail->Host       = getenv('SMTP_HOST');
            $mail->SMTPAuth   = true;
            $mail->Username   = getenv('SMTP_USER');
            $mail->Password   = getenv('SMTP_PASS');
            
            $port = getenv('SMTP_PORT') ?: 587;
            $mail->Port       = (int) $port;

            $secure = strtolower(getenv('SMTP_SECURE') ?: 'tls');
            if ($secure === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($secure === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mail->SMTPSecure = '';
                // Disable SMTPAuth if secure is empty and user/pass not configured (not common)
                $mail->SMTPAuth   = !empty(getenv('SMTP_USER'));
            }

            // Sender and Recipient
            $fromEmail = getenv('MAIL_FROM_EMAIL') ?: 'no-reply@sekolah.sch.id';
            $fromName  = getenv('MAIL_FROM_NAME') ?: 'E-Raport Sekolah';
            $mail->setFrom($fromEmail, $fromName);
            $mail->addAddress($toEmail);

            // Content
            $mail->isHTML(true);
            $mail->Subject = 'Reset Password E-Raport - ' . $studentName;

            // HTML Body
            $mail->Body    = "
                <div style='font-family: sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e5e7eb; border-radius: 8px;'>
                    <h2 style='color: #1e3a8a;'>Reset Password E-Raport</h2>
                    <p>Halo <strong>" . htmlspecialchars($studentName) . "</strong>,</p>
                    <p>Kami menerima permintaan untuk melakukan reset password akun E-Raport Anda.</p>
                    <p>Silakan klik tombol di bawah ini untuk mengatur ulang password Anda. Tautan ini hanya berlaku selama 1 jam.</p>
                    <div style='margin: 25px 0; text-align: center;'>
                        <a href='" . htmlspecialchars($resetLink) . "' style='background-color: #2563eb; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block;'>Reset Password Anda</a>
                    </div>
                    <p style='color: #6b7280; font-size: 13px;'>Jika Anda tidak meminta reset password ini, silakan abaikan email ini atau hubungi pihak sekolah.</p>
                    <hr style='border: none; border-top: 1px solid #e5e7eb; margin: 20px 0;'>
                    <p style='color: #9ca3af; font-size: 11px;'>Email ini dikirim secara otomatis oleh Sistem E-Raport Sekolah.</p>
                </div>
            ";

            // Plain text body for non-HTML mail clients
            $mail->AltBody = "Halo " . $studentName . ",\n\nKami menerima permintaan untuk melakukan reset password akun E-Raport Anda.\n\nSilakan klik tautan berikut untuk mereset password Anda:\n" . $resetLink . "\n\nTautan ini berlaku selama 1 jam.\n\nJika Anda tidak meminta ini, abaikan email ini.\n\nSalam,\nSistem E-Raport";

            $mail->send();
            return true;
        } catch (\Exception $e) {
            error_log("MailService Error: " . $mail->ErrorInfo . " | Exception: " . $e->getMessage());
            return false;
        }
    }
}
