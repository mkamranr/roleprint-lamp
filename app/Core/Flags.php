<?php

declare(strict_types=1);

namespace App\Core;

/** Site-wide switches stored in feature_flags (cached per request). */
final class Flags
{
    private static array $cache = [];

    public static function enabled(string $key): bool
    {
        if (!array_key_exists($key, self::$cache)) {
            try {
                self::$cache[$key] = (bool) Database::value('SELECT is_enabled FROM feature_flags WHERE flag_key = ?', [$key]);
            } catch (\Throwable) {
                self::$cache[$key] = false;
            }
        }
        return self::$cache[$key];
    }

    public static function set(string $key, bool $on): void
    {
        if (Database::value('SELECT id FROM feature_flags WHERE flag_key = ?', [$key])) {
            Database::execute('UPDATE feature_flags SET is_enabled = ?, updated_at = ? WHERE flag_key = ?', [(int) $on, now(), $key]);
        } else {
            Database::insert('feature_flags', ['flag_key' => $key, 'is_enabled' => (int) $on, 'updated_at' => now()]);
        }
        self::$cache[$key] = $on;
    }

    public static function reset(): void
    {
        self::$cache = [];
    }
}
