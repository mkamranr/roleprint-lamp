<?php

declare(strict_types=1);

namespace App\Core;

/** Thin wrapper over native PHP sessions with flash data. */
final class Session
{
    private static bool $testing = false;

    public static function start(bool $secure): void
    {
        if (self::$testing) {
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $path = storage_path('sessions');
        if (is_dir($path) && is_writable($path)) {
            session_save_path($path);
        }
        session_name((string) config('app.session_cookie', 'roleprint_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) ((int) config('app.session_lifetime', 120) * 60));
        session_start();

        // Age flash data: anything flashed on the previous request is now readable, then discarded.
        $_SESSION['_flash_now'] = $_SESSION['_flash_next'] ?? [];
        $_SESSION['_flash_next'] = [];
    }

    /** Used by tests / CLI where no real session exists. */
    public static function fake(): void
    {
        self::$testing = true;
        $_SESSION = ['_flash_now' => [], '_flash_next' => []];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $_SESSION['_flash_now'] ?? [])) {
            return $_SESSION['_flash_now'][$key];
        }
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash_next'][$key] = $value;
    }

    public static function getFlash(string $key): mixed
    {
        return $_SESSION['_flash_now'][$key] ?? null;
    }

    public static function regenerate(): void
    {
        if (!self::$testing && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function invalidate(): void
    {
        $_SESSION = ['_flash_now' => [], '_flash_next' => []];
        self::regenerate();
    }
}
