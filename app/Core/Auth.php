<?php

declare(strict_types=1);

namespace App\Core;

final class Auth
{
    private static ?array $user = null;
    private static bool $resolved = false;

    public static function user(): ?array
    {
        if (!self::$resolved) {
            self::$resolved = true;
            $id = Session::get('user_id');
            // Idle timeout: sign out after SESSION_LIFETIME minutes without a request.
            $last = (int) Session::get('_last_activity', 0);
            $idle = max(5, (int) config('app.session_lifetime', 120)) * 60;
            if ($id && $last && time() - $last > $idle) {
                Session::invalidate();
                Session::flash('info', 'You were signed out after a period of inactivity. Please sign in again.');
                $id = null;
            }
            if ($id) {
                Session::put('_last_activity', time());
                $user = Database::first('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL', [$id]);
                // Logout-all-sessions: a bumped session_version invalidates older sessions.
                if ($user && (int) $user['session_version'] === (int) Session::get('session_version') && $user['status'] === 'active') {
                    self::$user = $user;
                } else {
                    Session::invalidate();
                }
            }
        }
        return self::$user;
    }

    public static function id(): int
    {
        $user = self::user();
        if (!$user) {
            throw new HttpException(401, 'Please sign in.');
        }
        return (int) $user['id'];
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'admin';
    }

    public static function login(array $user): void
    {
        Session::regenerate();
        Session::put('user_id', (int) $user['id']);
        Session::put('session_version', (int) $user['session_version']);
        Session::put('_last_activity', time());
        self::$user = $user;
        self::$resolved = true;
        Database::update('users', ['last_login_at' => now()], ['id' => $user['id']]);
    }

    public static function logout(): void
    {
        Session::invalidate();
        self::$user = null;
        self::$resolved = true;
    }

    public static function refresh(): void
    {
        self::$resolved = false;
        self::$user = null;
    }

    /** For tests. */
    public static function actingAs(?array $user): void
    {
        self::$user = $user;
        self::$resolved = true;
    }
}
