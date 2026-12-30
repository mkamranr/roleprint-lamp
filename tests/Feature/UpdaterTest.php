<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Flags;
use App\Services\BackupService;
use App\Services\Updater;
use Tests\TestCase;
use ZipArchive;

/** One-click updates, run against a throwaway app folder and a fake GitHub. */
final class UpdaterTest extends TestCase
{
    private string $root;
    private string $zip = '';
    private array $served = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/rp-upd-' . bin2hex(random_bytes(4));
        $this->put('VERSION', "0.7.0\n");
        $this->put('.env', "APP_KEY=keep-me\n");
        $this->put('app/old.php', 'old app');
        $this->put('public/index.php', 'old index');
        $this->put('vendor/autoload.php', 'old vendor');
        $this->put('storage/private/uploads/cv.pdf', 'user upload');
        $this->put('storage/backups/.keep', '');
        Updater::$root = $this->root;
        Updater::$failAt = null;
        Updater::$http = function (string $url): array {
            $this->served[] = $url;
            return $this->served($url);
        };
    }

    protected function tearDown(): void
    {
        Updater::$root = null;
        Updater::$http = null;
        Updater::$failAt = null;
        $this->rm($this->root);
        foreach (glob(BackupService::dir() . '/roleprint-backup-*-preupdate.zip') ?: [] as $f) {
            unlink($f);
        }
        if ($this->zip && is_file($this->zip)) {
            unlink($this->zip);
        }
    }

    private function put(string $rel, string $content): void
    {
        $path = $this->root . '/' . $rel;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
    }

    private function rm(string $path): void
    {
        if (is_file($path) || is_link($path)) {
            unlink($path);
            return;
        }
        foreach (is_dir($path) ? (scandir($path) ?: []) : [] as $e) {
            if ($e !== '.' && $e !== '..') {
                $this->rm("$path/$e");
            }
        }
        if (is_dir($path)) {
            rmdir($path);
        }
    }

    /** Builds a release zip; $extra adds or overrides entries. */
    private function bundle(string $version = '0.8.0', array $extra = []): string
    {
        $this->zip = sys_get_temp_dir() . '/rp-bundle-' . bin2hex(random_bytes(4)) . '.zip';
        $z = new ZipArchive();
        $z->open($this->zip, ZipArchive::CREATE);
        $files = $extra + [
            'roleprint/VERSION' => "$version\n",
            'roleprint/app/new.php' => 'new app',
            'roleprint/public/index.php' => 'new index',
            'roleprint/vendor/autoload.php' => 'new vendor',
            'roleprint/storage/updates-test/.htaccess' => 'Require all denied',
            'roleprint/storage/private/uploads/cv.pdf' => 'must not overwrite',
            'roleprint/README.md' => str_repeat('Roleprint ', 50),
        ];
        foreach ($files as $name => $content) {
            $z->addFromString($name, $content);
        }
        $z->close();
        return (string) file_get_contents($this->zip);
    }

    private string $bundleBytes = '';
    private ?string $checksum = null;
    private array $releaseJson = [];

    private function release(string $version = '0.8.0', array $over = [], array $extra = []): void
    {
        $this->bundleBytes = $this->bundle($version, $extra);
        $this->checksum = hash('sha256', $this->bundleBytes);
        $this->releaseJson = $over + [
            'tag_name' => "v$version", 'name' => "Roleprint $version", 'draft' => false, 'prerelease' => false,
            'body' => "## What's new\n- Faster things", 'published_at' => '2027-01-05T10:00:00Z',
            'html_url' => "https://github.com/mkamranr/roleprint-lamp/releases/tag/v$version",
            'assets' => [
                ['name' => "roleprint-$version.zip", 'size' => strlen($this->bundleBytes), 'browser_download_url' => "https://github.com/mkamranr/roleprint-lamp/releases/download/v$version/roleprint-$version.zip"],
                ['name' => 'SHA256SUMS.txt', 'size' => 90, 'browser_download_url' => "https://github.com/mkamranr/roleprint-lamp/releases/download/v$version/SHA256SUMS.txt"],
            ],
        ];
    }

    private function served(string $url): array
    {
        if (str_contains($url, 'api.github.com')) {
            return ['status' => 200, 'body' => json_encode($this->releaseJson)];
        }
        if (str_starts_with($url, 'https://github.com/') && str_ends_with($url, '.zip')) {
            return ['status' => 302, 'location' => 'https://release-assets.githubusercontent.com/x/' . basename($url)];
        }
        if (str_contains($url, 'release-assets.githubusercontent.com')) {
            return ['status' => 200, 'body' => $this->bundleBytes];
        }
        if (str_ends_with($url, 'SHA256SUMS.txt')) {
            $v = ltrim($this->releaseJson['tag_name'], 'v');
            return ['status' => 200, 'body' => $this->checksum . "  roleprint-$v.zip\n"];
        }
        return ['status' => 404, 'body' => ''];
    }

    private function admin(): array
    {
        return $this->user('admin@example.com', true, 'admin');
    }

    public function test_check_finds_a_newer_release_and_admins_see_a_banner(): void
    {
        $this->release('0.8.0');
        $found = Updater::check();
        $this->assertSame('0.8.0', $found['version']);
        $this->assertSame('https://api.github.com/repos/mkamranr/roleprint-lamp/releases/latest', $this->served[0]);

        $admin = $this->admin();
        $page = $this->call('GET', '/dashboard', as: $admin)->body;
        $this->assertStringContainsString('data-update-banner', $page);
        $this->assertStringContainsString('Roleprint 0.8.0 is available', $page);
        $updates = $this->call('GET', '/admin/updates', as: $admin);
        $this->assertSame(200, $updates->status);
        $this->assertStringContainsString('Faster things', $updates->body);
        $this->assertStringContainsString('Update now', $updates->body);

        $user = $this->user('u@example.com');
        $this->assertStringNotContainsString('data-update-banner', $this->call('GET', '/dashboard', as: $user)->body);
    }

    public function test_same_older_or_prerelease_versions_are_not_offered(): void
    {
        $this->release('0.7.0');
        $this->assertNull(Updater::check());
        $this->release('0.6.0');
        $this->assertNull(Updater::check());
        $this->release('0.9.0', ['prerelease' => true]);
        $this->assertNull(Updater::check());
        $this->assertNull(Updater::available());
        $this->assertStringNotContainsString('data-update-banner', $this->call('GET', '/dashboard', as: $this->admin())->body);
    }

    public function test_network_errors_are_quiet_and_shown_on_the_updates_page(): void
    {
        Updater::$http = fn () => ['status' => 500, 'body' => ''];
        $this->assertNull(Updater::checkQuietly());
        $this->assertStringContainsString('status 500', (string) Updater::cache()['error']);
        $this->assertStringContainsString('could not reach GitHub', $this->call('GET', '/admin/updates', as: $this->admin())->body);
    }

    public function test_update_now_replaces_the_code_and_keeps_settings_and_data(): void
    {
        $this->release('0.8.0');
        Updater::check();
        $admin = $this->admin();
        $res = $this->call('POST', '/admin/updates/install', as: $admin);
        $this->assertSame(302, $res->status);
        $this->assertStringEndsWith('/admin/update/finish', $res->headers['Location']);
        $this->assertTrue(Flags::enabled('maintenance'), 'maintenance mode is on until the update is finished');

        $this->assertSame('0.8.0', trim((string) file_get_contents($this->root . '/VERSION')));
        $this->assertSame('new index', file_get_contents($this->root . '/public/index.php'));
        $this->assertFileDoesNotExist($this->root . '/app/old.php', 'folders are replaced whole');
        $this->assertSame("APP_KEY=keep-me\n", file_get_contents($this->root . '/.env'));
        $this->assertSame('user upload', file_get_contents($this->root . '/storage/private/uploads/cv.pdf'));
        $this->assertFileExists($this->root . '/storage/updates-test/.htaccess', 'new protective files are added');
        $this->assertNotEmpty(glob(BackupService::dir() . '/roleprint-backup-*-preupdate.zip'), 'a backup is made first');
        $this->assertContains('https://release-assets.githubusercontent.com/x/roleprint-0.8.0.zip', $this->served, 'follows the GitHub download redirect');

        $done = $this->call('GET', '/admin/update/finish', as: $admin);
        $this->assertSame(302, $done->status);
        $this->assertStringContainsString('Updated from 0.7.0 to 0.8.0', (string) ($_SESSION['_flash_next']['success'] ?? ''));
        $this->assertFalse(Flags::enabled('maintenance'));
        $this->assertSame('done', Updater::state()['status']);
        $this->assertSame('0.8.0', trim((string) file_get_contents($this->root . '/storage/migrated-version')));

        // Undo puts 0.7.0 back (no database changes in this update, so no restore is needed).
        $this->assertNotNull(Updater::undoable());
        $this->assertSame(302, $this->call('POST', '/admin/updates/undo', as: $admin)->status);
        $this->assertSame('0.7.0', trim((string) file_get_contents($this->root . '/VERSION')));
        $this->assertSame('old app', file_get_contents($this->root . '/app/old.php'));
        $this->assertSame("APP_KEY=keep-me\n", file_get_contents($this->root . '/.env'));
    }

    public function test_a_wrong_checksum_changes_nothing(): void
    {
        $this->release('0.8.0');
        $this->checksum = str_repeat('a', 64);
        Updater::check();
        $this->call('POST', '/admin/updates/install', as: $this->admin());
        $this->assertStringContainsString('does not match the release checksum', (string) ($_SESSION['_flash_next']['error'] ?? ''));
        $this->assertSame('0.7.0', trim((string) file_get_contents($this->root . '/VERSION')));
        $this->assertSame('old app', file_get_contents($this->root . '/app/old.php'));
        $this->assertFalse(Flags::enabled('maintenance'));
    }

    public function test_unsafe_zip_paths_are_rejected(): void
    {
        $this->release('0.8.0', [], ['roleprint/../../evil.php' => '<?php // nope']);
        $this->expectExceptionMessage('unsafe path');
        Updater::install(Updater::check());
    }

    public function test_downloads_from_other_hosts_are_refused(): void
    {
        $this->release('0.8.0');
        $this->releaseJson['assets'][0]['browser_download_url'] = 'https://evil.example/roleprint-0.8.0.zip';
        $this->expectExceptionMessage('Refusing to download from evil.example');
        Updater::install(Updater::check());
    }

    public function test_a_failed_swap_puts_the_old_code_back(): void
    {
        $this->release('0.8.0');
        Updater::$failAt = 'vendor';
        try {
            Updater::install(Updater::check());
            $this->fail('install should fail');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('vendor', $e->getMessage());
        }
        $this->assertSame('0.7.0', trim((string) file_get_contents($this->root . '/VERSION')));
        $this->assertSame('old app', file_get_contents($this->root . '/app/old.php'));
        $this->assertSame('old index', file_get_contents($this->root . '/public/index.php'));
        $this->assertSame('old vendor', file_get_contents($this->root . '/vendor/autoload.php'));
        $this->assertFileDoesNotExist($this->root . '/README.md', 'entries that were new are removed again');
        $this->assertFalse(Flags::enabled('maintenance'));
    }

    public function test_git_installs_and_disabled_updates_are_not_updated(): void
    {
        $this->release('0.8.0');
        mkdir($this->root . '/.git');
        $this->assertStringContainsString('installed with Git', implode(' ', Updater::preflight(Updater::check())));
        rmdir($this->root . '/.git');
        \App\Core\App::setConfig('app.updates_enabled', false);
        try {
            $this->assertStringContainsString('UPDATES_ENABLED=false', implode(' ', Updater::preflight(Updater::check())));
        } finally {
            \App\Core\App::setConfig('app.updates_enabled', true);
        }
    }

    public function test_the_page_runs_the_update_in_short_steps_with_progress(): void
    {
        $this->release('0.8.0');
        Updater::check();
        $admin = $this->admin();
        $this->assertStringContainsString('data-update-progress', $this->call('GET', '/admin/updates', as: $admin)->body);

        $start = json_decode($this->call('POST', '/admin/updates/install', as: $admin, json: [])->body, true);
        $this->assertSame('started', $start['status']);
        $this->assertStringEndsWith('/admin/updates/next', $start['next_url']);
        $this->assertStringEndsWith('/admin/update/finish', $start['finish_url']);
        $this->assertSame('0.7.0', trim((string) file_get_contents($this->root . '/VERSION')), 'starting changes nothing');

        $seen = [];
        $last = $start['percent'];
        for ($i = 0; $i < 6; $i++) {
            $p = json_decode($this->call('POST', '/admin/updates/next', as: $admin, json: [])->body, true);
            $seen[] = $p['status'];
            $this->assertGreaterThanOrEqual($last, $p['percent']);
            $last = $p['percent'];
            if ($p['status'] === 'backed_up' || $p['status'] === 'downloaded') {
                $this->assertFalse(Flags::enabled('maintenance'), 'the site stays up until the files are swapped');
            }
            if ($p['status'] === 'installed') {
                break;
            }
        }
        $this->assertSame(['backed_up', 'downloaded', 'unpacked', 'installed'], $seen);
        $this->assertTrue(Flags::enabled('maintenance'));
        $this->assertSame('0.8.0', trim((string) file_get_contents($this->root . '/VERSION')));

        $this->call('GET', '/admin/update/finish', as: $admin);
        $this->assertSame('done', Updater::state()['status']);
        $this->assertFalse(Flags::enabled('maintenance'));
    }

    public function test_a_failed_step_leaves_the_site_unchanged_and_can_be_retried(): void
    {
        $this->release('0.8.0');
        $good = $this->checksum;
        $this->checksum = str_repeat('b', 64);
        Updater::check();
        $admin = $this->admin();
        $this->call('POST', '/admin/updates/install', as: $admin, json: []);
        $this->call('POST', '/admin/updates/next', as: $admin, json: []); // backup
        $p = json_decode($this->call('POST', '/admin/updates/next', as: $admin, json: [])->body, true); // download
        $this->assertSame('failed', $p['status']);
        $this->assertStringContainsString('site is unchanged', $p['error']);
        $this->assertSame('0.7.0', trim((string) file_get_contents($this->root . '/VERSION')));
        $this->assertFalse(Flags::enabled('maintenance'));
        $this->assertStringContainsString('did not complete', $this->call('GET', '/admin/updates', as: $admin)->body);

        // An attempt that stopped half-way (tab closed) is noted and simply starts over.
        $this->checksum = $good;
        $this->call('POST', '/admin/updates/install', as: $admin, json: []);
        $this->call('POST', '/admin/updates/next', as: $admin, json: []);
        $this->assertTrue(Updater::interrupted());
        $this->assertStringContainsString('stopped before any files were changed', $this->call('GET', '/admin/updates', as: $admin)->body);
        Updater::install(Updater::available());
        $this->assertSame('installed', Updater::state()['status']);
    }

    public function test_hidden_elements_stay_hidden_whatever_their_display_style(): void
    {
        // The tracker's error box (.alert, display:flex) showed although it had the hidden attribute.
        $this->assertMatchesRegularExpression('/\[hidden\]\s*\{\s*display:\s*none\s*!important/', (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/app.css'));
    }

    public function test_only_admins_can_use_updates(): void
    {
        $u = $this->user('u@example.com');
        $this->assertSame(403, $this->call('GET', '/admin/updates', as: $u)->status);
        $this->assertSame(403, $this->call('POST', '/admin/updates/check', as: $u)->status);
        $this->assertSame(403, $this->call('POST', '/admin/updates/install', as: $u)->status);
        $this->assertSame(403, $this->call('POST', '/admin/updates/next', as: $u)->status);
        $this->assertSame(403, $this->call('POST', '/admin/updates/undo', as: $u)->status);
        $this->assertSame(403, $this->call('GET', '/admin/update/finish', as: $u)->status);
    }
}
