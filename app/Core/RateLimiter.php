<?php

declare(strict_types=1);

namespace App\Core;

/** Database-backed fixed-window rate limiter (no Redis on shared hosting). */
final class RateLimiter
{
    public static function hit(string $key, int $maxAttempts, int $decaySeconds): bool
    {
        $hash = hash('sha256', $key);
        $now = time();
        $row = Database::first('SELECT * FROM rate_limits WHERE key_hash = ?', [$hash]);
        if (!$row || (int) $row['reset_at'] <= $now) {
            Database::execute('DELETE FROM rate_limits WHERE key_hash = ?', [$hash]);
            Database::insert('rate_limits', ['key_hash' => $hash, 'attempts' => 1, 'reset_at' => $now + $decaySeconds]);
            return true;
        }
        if ((int) $row['attempts'] >= $maxAttempts) {
            return false;
        }
        Database::execute('UPDATE rate_limits SET attempts = attempts + 1 WHERE key_hash = ?', [$hash]);
        return true;
    }

    public static function enforce(string $key, int $maxAttempts, int $decaySeconds): void
    {
        if (!self::hit($key, $maxAttempts, $decaySeconds)) {
            throw new HttpException(429);
        }
    }

    public static function clear(string $key): void
    {
        Database::execute('DELETE FROM rate_limits WHERE key_hash = ?', [hash('sha256', $key)]);
    }
}
