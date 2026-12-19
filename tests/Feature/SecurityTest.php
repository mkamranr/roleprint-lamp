<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Database;
use Tests\TestCase;

final class SecurityTest extends TestCase
{
    public function test_guests_are_redirected_to_login(): void
    {
        foreach (['/dashboard', '/profile', '/resumes', '/job-match', '/settings'] as $path) {
            $r = $this->call('GET', $path);
            $this->assertSame(302, $r->status, $path);
            $this->assertStringEndsWith('/login', $r->headers['Location']);
        }
    }

    public function test_post_without_csrf_token_is_rejected(): void
    {
        $u = $this->user();
        $r = $this->call('POST', '/applications', ['company' => 'Acme', 'job_title' => 'Dev', 'status' => 'planned'], as: $u, csrf: false);
        $this->assertSame(419, $r->status);
        $this->assertSame(0, (int) Database::value('SELECT COUNT(*) FROM applications'));
    }

    public function test_idle_sessions_are_signed_out(): void
    {
        $u = $this->user();
        \App\Core\App::setConfig('app.session_lifetime', 120);
        \App\Core\Session::put('user_id', (int) $u['id']);
        \App\Core\Session::put('session_version', (int) $u['session_version']);
        \App\Core\Session::put('_last_activity', time() - 60);
        \App\Core\Auth::refresh();
        $this->assertNotNull(\App\Core\Auth::user(), 'recent activity keeps the session');

        \App\Core\Session::put('_last_activity', time() - 121 * 60);
        \App\Core\Auth::refresh();
        $this->assertNull(\App\Core\Auth::user(), 'idle beyond SESSION_LIFETIME signs out');
        $this->assertNull(\App\Core\Session::get('user_id'));
    }

    public function test_database_update_is_admin_only_and_idempotent(): void
    {
        $u = $this->user();
        $this->assertSame(403, $this->call('POST', '/admin/migrate', as: $u)->status);
        $admin = $this->user('admin@example.com', false, 'admin');
        $this->assertSame([], \App\Core\Migrator::pending());
        $this->assertSame(302, $this->call('POST', '/admin/migrate', as: $admin)->status);
        $this->assertSame(200, $this->call('GET', '/admin/diagnostics', as: $admin)->status);
    }

    public function test_non_admins_cannot_reach_admin(): void
    {
        $u = $this->user();
        $this->assertSame(403, $this->call('GET', '/admin', as: $u)->status);
        $admin = $this->user('admin@example.com', false, 'admin');
        $this->assertSame(200, $this->call('GET', '/admin', as: $admin)->status);
    }

    public function test_security_headers_are_sent(): void
    {
        $r = $this->call('GET', '/login');
        $this->assertSame(200, $r->status);
        $this->assertArrayHasKey('Content-Security-Policy', $r->headers);
        $this->assertSame('nosniff', $r->headers['X-Content-Type-Options'] ?? null);
    }

    public function test_login_is_rate_limited(): void
    {
        $this->user();
        for ($i = 0; $i < 7; $i++) {
            $this->call('POST', '/login', ['email' => 'a@example.com', 'password' => 'wrong-password']);
        }
        $this->assertStringContainsString('Too many sign-in attempts', json_encode(\App\Core\Session::get('_flash_next')));
        // Even the right password is refused while locked out.
        $this->call('POST', '/login', ['email' => 'a@example.com', 'password' => 'password-123456']);
        $this->assertNull(\App\Core\Session::get('user_id'));
    }

    public function test_back_redirect_never_follows_another_host(): void
    {
        $this->assertNull(safe_referer('https://evil.example/phish'));
        $this->assertSame('/profile?x=1', safe_referer('http://roleprint.test/profile?x=1'));
        $this->assertSame('/resumes', safe_referer('/resumes'));
    }

    public function test_html_in_resume_content_is_escaped_in_preview(): void
    {
        $html = \App\Services\ResumeRenderer::html(['contact' => ['name' => '<script>alert(1)</script>'], 'sections' => []], 'preview');
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_javascript_urls_are_dropped(): void
    {
        $this->assertSame('', \App\Services\ResumeBuilder::safeUrl('javascript:alert(1)'));
        $this->assertNotSame('', \App\Services\ResumeBuilder::safeUrl('https://example.com'));
    }
}
