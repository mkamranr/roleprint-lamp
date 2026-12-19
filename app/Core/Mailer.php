<?php

declare(strict_types=1);

namespace App\Core;

use PHPMailer\PHPMailer\PHPMailer;

/** Sends transactional mail via SMTP, or writes it to storage/logs/mail.log with MAIL_DRIVER=log. */
final class Mailer
{
    public static function send(string $to, string $subject, string $text): bool
    {
        $cfg = config('mail');
        if ($cfg['driver'] === 'log') {
            $entry = sprintf("[%s] To: %s\nSubject: %s\n\n%s\n%s\n", now(), $to, $subject, $text, str_repeat('-', 60));
            return (bool) file_put_contents(storage_path('logs/mail.log'), $entry, FILE_APPEND | LOCK_EX);
        }
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $cfg['host'];
            $mail->Port = (int) $cfg['port'];
            $mail->SMTPAuth = $cfg['username'] !== '';
            $mail->Username = $cfg['username'];
            $mail->Password = $cfg['password'];
            $mail->SMTPSecure = $cfg['encryption'] ?: '';
            $mail->CharSet = 'UTF-8';
            $mail->setFrom($cfg['from_address'], $cfg['from_name']);
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->Body = $text;
            $mail->send();
            return true;
        } catch (\Throwable $e) {
            error_log('Mail failure: ' . $e->getMessage());
            return false;
        }
    }
}
