<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\App;
use App\Core\Database;
use App\Services\BackupService;
use Tests\TestCase;

final class BackupTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (glob(BackupService::dir() . '/roleprint-backup-*.zip') ?: [] as $f) {
            unlink($f);
        }
        App::setConfig('app.backup_password', '');
    }

    protected function tearDown(): void
    {
        foreach (glob(BackupService::dir() . '/roleprint-backup-*.zip') ?: [] as $f) {
            unlink($f);
        }
        foreach (glob(storage_path('private/uploads/test-backup-*')) ?: [] as $f) {
            unlink($f);
        }
    }

    private function snapshot(): array
    {
        $out = [];
        foreach (BackupService::tables() as $t) {
            $out[$t] = Database::select("SELECT * FROM $t ORDER BY 1");
        }
        return $out;
    }

    public function test_backup_and_restore_round_trip_including_files(): void
    {
        $this->user('one@example.com');
        $this->user('two@example.com');
        file_put_contents(storage_path('private/uploads/test-backup-file.pdf'), 'original bytes');
        $before = $this->snapshot();

        $name = BackupService::create('manual');
        $path = BackupService::path($name);
        $this->assertNotNull($path);
        $manifest = BackupService::inspect($path);
        $this->assertSame(2, $manifest['tables']['users']);

        // Change everything after the backup.
        $this->user('three@example.com');
        Database::execute("UPDATE users SET name = 'Changed'");
        unlink(storage_path('private/uploads/test-backup-file.pdf'));
        file_put_contents(storage_path('private/uploads/test-backup-new.pdf'), 'new');

        \App\Core\Flags::set('maintenance', true);
        $result = BackupService::restore($path);
        $this->assertSame(2, $result['tables']['users']);
        $this->assertTrue(\App\Core\Flags::enabled('maintenance'), 'restore keeps the current maintenance setting');
        \App\Core\Flags::set('maintenance', false);
        // Every existing session is invalidated: versions moved forward.
        $versions = array_column(Database::select('SELECT session_version FROM users ORDER BY id'), 'session_version');
        foreach ($versions as $v) {
            $this->assertGreaterThan(1000, (int) $v);
        }
        Database::execute('UPDATE users SET session_version = 1');
        $after = $this->snapshot();
        unset($after['feature_flags'], $before['feature_flags']);
        $this->assertEquals($before, $after);
        $this->assertSame('original bytes', file_get_contents(storage_path('private/uploads/test-backup-file.pdf')));
        $this->assertFileDoesNotExist(storage_path('private/uploads/test-backup-new.pdf'));
        // New rows after a restore get fresh ids.
        $id = $this->user('four@example.com')['id'];
        $this->assertGreaterThan(2, $id);
    }

    public function test_encrypted_backup_needs_the_password(): void
    {
        $this->user('one@example.com');
        App::setConfig('app.backup_password', 'correct horse battery');
        $path = BackupService::path(BackupService::create('manual'));
        $zip = new \ZipArchive();
        $zip->open($path);
        $this->assertFalse(@$zip->getFromName('db/users.jsonl'), 'entries must not be readable without the password');
        $zip->close();

        App::setConfig('app.backup_password', 'wrong password');
        try {
            BackupService::restore($path);
            $this->fail('restore with the wrong password must fail');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('password', $e->getMessage());
        }
        $this->assertSame(1, (int) Database::value('SELECT COUNT(*) FROM users'), 'failed restore leaves data untouched');

        App::setConfig('app.backup_password', 'correct horse battery');
        $this->user('two@example.com');
        BackupService::restore($path);
        $this->assertSame(1, (int) Database::value('SELECT COUNT(*) FROM users'));
    }

    public function test_rejects_foreign_or_newer_backups(): void
    {
        $file = BackupService::dir() . '/roleprint-backup-20000101-000000.zip';
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::CREATE);
        $zip->addFromString('manifest.json', json_encode(['app' => 'roleprint', 'format' => 1, 'tables' => [], 'migrations' => ['2099_01_01_future']]));
        $zip->close();
        $this->expectExceptionMessage('newer version');
        BackupService::inspect($file);
    }

    public function test_admin_pages_are_admin_only_and_paths_are_safe(): void
    {
        $u = $this->user();
        $this->assertSame(403, $this->call('GET', '/admin/backups', as: $u)->status);
        $this->assertSame(403, $this->call('POST', '/admin/backups', as: $u)->status);
        $admin = $this->user('admin@example.com', false, 'admin');
        $this->assertSame(200, $this->call('GET', '/admin/backups', as: $admin)->status);
        $this->assertSame(302, $this->call('POST', '/admin/backups', as: $admin)->status);
        $name = BackupService::list()[0]['name'];
        $res = $this->call('GET', '/admin/backups/' . basename($name, '.zip') . '/download', as: $admin);
        $this->assertSame(200, $res->status);
        $this->assertNotNull($res->file);
        $this->assertSame(404, $this->call('GET', '/admin/backups/..-..-.env/download', as: $admin)->status);
        $this->assertNull(BackupService::path('../../.env'));
        // Restore needs the typed confirmation.
        $this->call('POST', '/admin/backups/restore', ['backup' => $name, 'confirm' => 'yes'], as: $admin);
        $this->assertSame(2, (int) Database::value('SELECT COUNT(*) FROM users'));
    }

    public function test_prune_keeps_manual_backups(): void
    {
        foreach (['20260101-000000-auto', '20260102-000000-auto', '20260103-000000-auto', '20260101-000000'] as $i => $n) {
            $f = BackupService::dir() . "/roleprint-backup-$n.zip";
            file_put_contents($f, 'x');
            touch($f, 1767225600 + $i * 86400);
        }
        $this->assertSame(1, BackupService::prune(2));
        $names = array_column(BackupService::list(), 'name');
        $this->assertContains('roleprint-backup-20260101-000000.zip', $names);
        $this->assertNotContains('roleprint-backup-20260101-000000-auto.zip', $names);
    }
}
