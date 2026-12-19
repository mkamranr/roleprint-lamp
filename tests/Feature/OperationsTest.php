<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\App;
use App\Core\Database;
use App\Core\Flags;
use Tests\TestCase;

final class OperationsTest extends TestCase
{
    public function test_maintenance_mode_blocks_users_but_not_admins_or_login(): void
    {
        $u = $this->user();
        $admin = $this->user('admin@example.com', false, 'admin');
        $this->assertSame(302, $this->call('POST', '/admin/maintenance', ['on' => '1'], as: $admin)->status);
        $this->assertTrue(Flags::enabled('maintenance'));

        $res = $this->call('GET', '/dashboard', as: $u);
        $this->assertSame(503, $res->status);
        $this->assertSame('600', $res->headers['Retry-After']);
        $this->assertSame(503, $this->call('POST', '/resumes', ['title' => 'x'], as: $u)->status);
        $this->assertSame(200, $this->call('GET', '/login')->status);
        $this->assertSame(200, $this->call('GET', '/health')->status);
        $this->assertSame(200, $this->call('GET', '/admin', as: $admin)->status);

        $this->call('POST', '/admin/maintenance', ['on' => '0'], as: $admin);
        Flags::reset();
        $this->assertNotSame(503, $this->call('GET', '/dashboard', as: $u)->status);
    }

    public function test_only_admins_toggle_maintenance_or_read_logs(): void
    {
        $u = $this->user();
        $this->assertSame(403, $this->call('POST', '/admin/maintenance', ['on' => '1'], as: $u)->status);
        $this->assertFalse(Flags::enabled('maintenance'));
        $this->assertSame(403, $this->call('GET', '/admin/logs', as: $u)->status);
        $this->assertSame(403, $this->call('POST', '/admin/logs/clear', as: $u)->status);
        $this->assertSame(403, $this->call('POST', '/admin/diagnostics/mail', as: $u)->status);
        $admin = $this->user('admin@example.com', false, 'admin');
        $this->assertSame(200, $this->call('GET', '/admin/logs', as: $admin)->status);
        $this->assertSame(302, $this->call('POST', '/admin/diagnostics/mail', as: $admin)->status);
    }

    public function test_web_cron_needs_the_exact_secret(): void
    {
        App::setConfig('app.cron_secret', '');
        $this->assertSame(404, $this->call('GET', '/cron/anything')->status, 'disabled without a secret');
        App::setConfig('app.cron_secret', 'short');
        $this->assertSame(404, $this->call('GET', '/cron/short')->status, 'too-short secrets are refused');
        $secret = str_repeat('a1b2c3', 5);
        App::setConfig('app.cron_secret', $secret);
        App::setConfig('app.backup_daily', false);
        $this->assertSame(404, $this->call('GET', '/cron/' . strrev($secret))->status);
        $res = $this->call('GET', '/cron/' . $secret);
        $this->assertSame(200, $res->status);
        $this->assertStringStartsWith('OK', $res->body);
        $this->assertSame(1, (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'cron.run'"));
    }

    public function test_activation_funnel_counts_users_not_content(): void
    {
        $this->user('one@example.com');
        $this->user('two@example.com', false);
        $admin = $this->user('admin@example.com', false, 'admin');
        $res = $this->call('GET', '/admin', ['days' => '30'], as: $admin);
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('Activation', $res->body);
        $this->assertStringContainsString('Signed up', $res->body);
    }

    public function test_legal_and_help_pages_are_public_and_linked(): void
    {
        foreach (['/privacy', '/terms', '/help'] as $page) {
            $res = $this->call('GET', $page);
            $this->assertSame(200, $res->status, $page);
            $this->assertStringNotContainsString('Administrators only', $res->body, 'setup notice is never shown to visitors');
        }
        $this->assertStringContainsString('/terms', $this->call('GET', '/register')->body);
        $u = $this->user();
        $this->assertSame(200, $this->call('GET', '/help', as: $u)->status);
        $admin = $this->user('admin@example.com', false, 'admin');
        App::setConfig('app.operator_name', '');
        $this->assertStringContainsString('Administrators only', $this->call('GET', '/privacy', as: $admin)->body);
    }
}
