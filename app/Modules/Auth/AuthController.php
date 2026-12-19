<?php

declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Mailer;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\ValidationException;
use App\Modules\Controller;
use App\Services\DemoSeeder;

final class AuthController extends Controller
{
    public function showLogin(Request $request): Response
    {
        return $this->view('auth/login', ['title' => 'Sign in'], 'layouts/auth');
    }

    public function login(Request $request): Response
    {
        $email = mb_strtolower($request->str('email'));
        $key = 'login:' . $email . '|' . $request->ip();
        if (!RateLimiter::hit($key, 6, 300) || !RateLimiter::hit('login-ip:' . $request->ip(), 30, 300)) {
            throw new ValidationException(['email' => ['Too many sign-in attempts. Please wait a few minutes and try again.']]);
        }
        $user = Database::first('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL', [$email]);
        // Constant-ish time: always verify a hash.
        $hash = $user['password_hash'] ?? '$2y$10$usesomesillystringforsaltDnVv7nqWZK0Rk.Z9GJu9hOqHIOgJ9fKu';
        if (!password_verify($request->str('password'), $hash) || !$user) {
            Audit::log('auth.login_failed', 'user', $user['id'] ?? null, [], $user['id'] ?? null);
            throw new ValidationException(['email' => ['These details do not match our records.']]);
        }
        if ($user['status'] !== 'active') {
            throw new ValidationException(['email' => ['This account is not active. Please contact support.']]);
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Database::update('users', ['password_hash' => password_hash($request->str('password'), PASSWORD_DEFAULT)], ['id' => $user['id']]);
        }
        RateLimiter::clear($key);
        Auth::login($user);
        Audit::log('auth.login', 'user', (int) $user['id']);
        $intended = Session::get('_intended');
        Session::forget('_intended');
        return $this->redirect(is_string($intended) && str_starts_with($intended, '/') && !str_starts_with($intended, '//') ? $intended : '/dashboard');
    }

    public function showRegister(Request $request): Response
    {
        if (!config('app.registration_open')) {
            throw new HttpException(403, 'Registration is currently closed.');
        }
        return $this->view('auth/register', ['title' => 'Create your account'], 'layouts/auth');
    }

    public function register(Request $request): Response
    {
        if (!config('app.registration_open')) {
            throw new HttpException(403, 'Registration is currently closed.');
        }
        RateLimiter::enforce('register:' . $request->ip(), 10, 3600);
        $data = Validator::validate($request->all(), [
            'name' => 'required|max:120',
            'email' => 'required|email|max:190',
            'password' => 'required|min:10|max:200|confirmed',
            'terms' => 'required',
        ], ['terms' => 'Agreement to the terms of use']);
        $email = mb_strtolower($data['email']);
        if (Database::value('SELECT id FROM users WHERE email = ?', [$email])) {
            throw new ValidationException(['email' => ['An account with this email already exists. Try signing in or resetting your password.']]);
        }
        $id = Database::transaction(function () use ($data, $email) {
            $id = Database::insert('users', [
                'name' => $data['name'],
                'email' => $email,
                'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),
                'role' => (int) Database::value('SELECT COUNT(*) FROM users') === 0 ? 'admin' : 'user',
                'status' => 'active',
                'session_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            Database::insert('user_settings', ['user_id' => $id, 'preferred_language' => 'en-US', 'created_at' => now(), 'updated_at' => now()]);
            return $id;
        });
        $user = Database::first('SELECT * FROM users WHERE id = ?', [$id]);
        self::sendVerification($user);
        Auth::login($user);
        Audit::log('auth.registered', 'user', $id);
        return $this->redirect('/onboarding')->with('success', 'Welcome to ' . app_name() . '! We sent a verification link to ' . $email . '.');
    }

    public static function sendVerification(array $user): void
    {
        $token = self::issueToken((int) $user['id'], 'verify', 60 * 24 * 3);
        Mailer::send($user['email'], 'Verify your email for ' . app_name(),
            "Hi {$user['name']},\n\nPlease confirm your email address by opening this link:\n" . absolute_url('verify-email/' . $token) . "\n\nThe link expires in 3 days. If you didn't create an account, you can ignore this email.");
    }

    public function resendVerification(Request $request): Response
    {
        RateLimiter::enforce('verify-resend:' . $this->uid(), 3, 3600);
        self::sendVerification(Auth::user());
        return $this->back($request)->with('success', 'Verification email sent.');
    }

    public function verify(Request $request, string $token): Response
    {
        $row = self::consumeToken($token, 'verify');
        if (!$row) {
            return $this->redirect(Auth::check() ? '/dashboard' : '/login')->with('error', 'This verification link is invalid or has expired.');
        }
        Database::update('users', ['email_verified_at' => now(), 'updated_at' => now()], ['id' => $row['user_id']]);
        Audit::log('auth.email_verified', 'user', (int) $row['user_id'], [], (int) $row['user_id']);
        return $this->redirect(Auth::check() ? '/dashboard' : '/login')->with('success', 'Your email address is verified.');
    }

    public function showForgot(Request $request): Response
    {
        return $this->view('auth/forgot', ['title' => 'Reset your password'], 'layouts/auth');
    }

    public function sendReset(Request $request): Response
    {
        RateLimiter::enforce('reset:' . $request->ip(), 5, 900);
        $data = Validator::validate($request->all(), ['email' => 'required|email']);
        $user = Database::first('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL', [mb_strtolower($data['email'])]);
        if ($user && RateLimiter::hit('reset-user:' . $user['id'], 3, 900)) {
            $token = self::issueToken((int) $user['id'], 'reset', 60);
            Mailer::send($user['email'], 'Reset your ' . app_name() . ' password',
                "Hi {$user['name']},\n\nUse this link to choose a new password (valid for 60 minutes, single use):\n" . absolute_url('reset-password/' . $token) . "\n\nIf you didn't request this, you can ignore this email.");
            Audit::log('auth.reset_requested', 'user', (int) $user['id'], [], (int) $user['id']);
        }
        // Same response whether or not the account exists (no account enumeration).
        return $this->redirect('/login')->with('success', 'If an account exists for that email, a reset link is on its way.');
    }

    public function showReset(Request $request, string $token): Response
    {
        return $this->view('auth/reset', ['title' => 'Choose a new password', 'token' => $token], 'layouts/auth');
    }

    public function reset(Request $request): Response
    {
        RateLimiter::enforce('reset-submit:' . $request->ip(), 10, 900);
        $data = Validator::validate($request->all(), ['token' => 'required', 'password' => 'required|min:10|max:200|confirmed']);
        $row = self::consumeToken($data['token'], 'reset');
        if (!$row) {
            return $this->redirect('/forgot-password')->with('error', 'This reset link is invalid or has expired. Please request a new one.');
        }
        // Bump session_version: signs out every other session.
        Database::execute('UPDATE users SET password_hash = ?, session_version = session_version + 1, updated_at = ? WHERE id = ?', [password_hash($data['password'], PASSWORD_DEFAULT), now(), $row['user_id']]);
        Audit::log('auth.password_reset', 'user', (int) $row['user_id'], [], (int) $row['user_id']);
        return $this->redirect('/login')->with('success', 'Your password has been changed. Please sign in.');
    }

    public function logout(Request $request): Response
    {
        Audit::log('auth.logout', 'user', $this->uid());
        Auth::logout();
        return $this->redirect('/');
    }

    /** Guest/demo mode: a throwaway account with synthetic data (ACC-05). */
    public function demo(Request $request): Response
    {
        if (!config('app.demo_mode')) {
            throw new HttpException(404);
        }
        RateLimiter::enforce('demo:' . $request->ip(), 5, 3600);
        $email = 'demo-' . bin2hex(random_bytes(6)) . '@demo.invalid';
        $id = DemoSeeder::createUser($email, bin2hex(random_bytes(16)));
        DemoSeeder::seedProfile($id);
        Auth::login(Database::first('SELECT * FROM users WHERE id = ?', [$id]));
        return $this->redirect('/dashboard')->with('success', 'You are exploring a demo account with sample data. Nothing here is real.');
    }

    public static function issueToken(int $userId, string $type, int $minutes): string
    {
        $token = bin2hex(random_bytes(32));
        Database::execute('DELETE FROM user_tokens WHERE user_id = ? AND type = ?', [$userId, $type]);
        Database::insert('user_tokens', [
            'user_id' => $userId,
            'type' => $type,
            'token_hash' => hash('sha256', $token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + $minutes * 60),
            'created_at' => now(),
        ]);
        return $token;
    }

    /** Single-use, expiring tokens; only the hash is stored. */
    public static function consumeToken(string $token, string $type): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $row = Database::first('SELECT * FROM user_tokens WHERE token_hash = ? AND type = ? AND used_at IS NULL AND expires_at > ?', [hash('sha256', $token), $type, now()]);
        if (!$row) {
            return null;
        }
        $claimed = Database::execute('UPDATE user_tokens SET used_at = ? WHERE id = ? AND used_at IS NULL', [now(), $row['id']]);
        return $claimed === 1 ? $row : null;
    }
}
