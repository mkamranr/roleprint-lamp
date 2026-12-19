<?php

declare(strict_types=1);

namespace App\Core;

/** Authenticated encryption (AES-256-GCM) for secrets at rest, keyed from APP_KEY. */
final class Crypto
{
    private static function key(): string
    {
        $raw = (string) config('app.key');
        if ($raw === '') {
            throw new \RuntimeException('APP_KEY is not set. Run: php bin/console key:generate');
        }
        $bytes = str_starts_with($raw, 'base64:') ? base64_decode(substr($raw, 7), true) : $raw;
        return hash('sha256', 'roleprint-secrets|' . $bytes, true);
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed.');
        }
        return 'v1:' . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $payload): ?string
    {
        if (!str_starts_with($payload, 'v1:')) {
            return null;
        }
        $raw = base64_decode(substr($payload, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain;
    }

    /** "sk-…a1b2" style indicator; never reveals the key. */
    public static function mask(?string $secret): string
    {
        if (!$secret) {
            return '';
        }
        return '••••' . substr($secret, -4);
    }
}
