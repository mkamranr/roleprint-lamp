<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Flags;
use App\Core\Migrator;
use RuntimeException;
use ZipArchive;

/**
 * One-click updates from GitHub releases.
 *
 * check()   asks GitHub for the latest release and caches the answer (daily cron + Admin → Updates).
 * install() backs up, downloads and verifies the release zip, turns on maintenance mode and swaps
 *           the code folders. .env and storage/ (settings, uploads, backups) are never moved.
 * finish()  runs in the next request, on the new code: database update, maintenance off.
 * A failure puts the previous code back; if the database had been changed, the pre-update
 * backup is restored as well.
 */
final class Updater
{
    /** Tests: fn (string $url): array{status:int, body:string, location?:string}. */
    public static ?\Closure $http = null;
    /** Tests: the app folder to update (defaults to the real one). */
    public static ?string $root = null;
    /** Tests: the folder the web server serves (defaults to the running script's folder). */
    public static ?string $webRoot = null;

    private const HOSTS = ['api.github.com', 'github.com', 'objects.githubusercontent.com', 'release-assets.githubusercontent.com'];
    private const MAX_ZIP = 300 * 1048576;
    private const UNDO_DAYS = 7;
    /** Top-level entries that belong to this server and are never replaced. */
    private const KEEP = ['storage', '.env', '.git'];

    public static function root(): string
    {
        return rtrim(self::$root ?? base_path(), '/\\');
    }

    public static function current(): string
    {
        return trim((string) @file_get_contents(self::root() . '/VERSION')) ?: '0.0.0';
    }

    private static function work(): string
    {
        $dir = self::root() . '/storage/updates';
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        if (!is_file($dir . '/.htaccess')) {
            file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
        }
        return $dir;
    }

    private static function repo(): string
    {
        $repo = (string) config('app.update_repo', 'mkamranr/roleprint-lamp');
        if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
            throw new RuntimeException('UPDATE_REPO must look like owner/repository.');
        }
        return $repo;
    }

    // ---------------------------------------------------------------- checking

    /** Asks GitHub for the latest release. Returns it when newer than this copy, otherwise null. */
    public static function check(): ?array
    {
        $res = self::get('https://api.github.com/repos/' . self::repo() . '/releases/latest');
        if ($res['status'] === 404) {
            self::saveCache(null, null);
            return null;
        }
        if ($res['status'] !== 200) {
            throw new RuntimeException('GitHub answered with status ' . $res['status'] . '.');
        }
        $r = json_decode($res['body'], true);
        if (!is_array($r) || !isset($r['tag_name'])) {
            throw new RuntimeException('GitHub sent an unexpected answer.');
        }
        $release = null;
        $version = ltrim((string) $r['tag_name'], 'vV');
        if (empty($r['draft']) && empty($r['prerelease']) && preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            $zip = $sums = null;
            foreach ((array) ($r['assets'] ?? []) as $a) {
                if (($a['name'] ?? '') === "roleprint-$version.zip") {
                    $zip = $a;
                } elseif (($a['name'] ?? '') === 'SHA256SUMS.txt') {
                    $sums = $a;
                }
            }
            if ($zip && $sums) {
                $release = [
                    'version' => $version,
                    'name' => (string) ($r['name'] ?? $r['tag_name']),
                    'notes' => mb_substr((string) ($r['body'] ?? ''), 0, 20000),
                    'published_at' => (string) ($r['published_at'] ?? ''),
                    'url' => (string) ($r['html_url'] ?? ''),
                    'zip_url' => (string) $zip['browser_download_url'],
                    'sums_url' => (string) $sums['browser_download_url'],
                    'size' => (int) ($zip['size'] ?? 0),
                ];
            }
        }
        self::saveCache($release, null);
        return $release && version_compare($release['version'], self::current(), '>') ? $release : null;
    }

    /** check() for cron and page loads: never throws, remembers the error for the Updates page. */
    public static function checkQuietly(): ?array
    {
        try {
            return self::check();
        } catch (\Throwable $e) {
            error_log('Update check failed: ' . $e->getMessage());
            self::saveCache(self::cache()['release'] ?? null, $e->getMessage());
            return null;
        }
    }

    /** The cached result: ['checked_at' => int, 'release' => ?array, 'error' => ?string]. */
    public static function cache(): array
    {
        $empty = ['checked_at' => 0, 'release' => null, 'error' => null];
        $data = json_decode((string) @file_get_contents(self::root() . '/storage/cache/update.json'), true);
        return is_array($data) ? $data + $empty : $empty;
    }

    /** A newer release known from the last check (no network), or null. */
    public static function available(): ?array
    {
        $release = self::cache()['release'] ?? null;
        return is_array($release) && isset($release['version']) && version_compare((string) $release['version'], self::current(), '>') ? $release : null;
    }

    private static function saveCache(?array $release, ?string $error): void
    {
        $dir = self::root() . '/storage/cache';
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        file_put_contents($dir . '/update.json', json_encode(['checked_at' => time(), 'release' => $release, 'error' => $error], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    // ---------------------------------------------------------------- installing

    /** Reasons the update cannot run on this server; empty when it can. */
    public static function preflight(?array $release = null): array
    {
        $root = self::root();
        $problems = [];
        if (!config('app.updates_enabled', true)) {
            $problems[] = 'Updates from the Admin Console are turned off (UPDATES_ENABLED=false in .env).';
        }
        if (!class_exists(ZipArchive::class)) {
            $problems[] = 'The PHP zip extension is needed (cPanel → Select PHP Version → zip).';
        }
        if (self::$http === null && !function_exists('curl_init')) {
            $problems[] = 'The PHP curl extension is needed (cPanel → Select PHP Version → curl).';
        }
        if (is_dir($root . '/.git')) {
            $problems[] = 'This copy was installed with Git. Update it with Git instead (cPanel → Git Version Control → Pull); the database update then runs by itself.';
        }
        $web = self::$webRoot ?? (PHP_SAPI === 'cli' ? null : dirname((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')));
        if ($web !== null && realpath($web) !== realpath($root . '/public')) {
            $problems[] = 'The site uses the fallback layout (the web root is not roleprint/public), so the public files cannot be replaced automatically. Update by hand as described in DEPLOYMENT.md.';
        }
        $locked = [];
        if (!is_writable($root)) {
            $locked[] = basename($root) . '/';
        }
        foreach (scandir($root) ?: [] as $e) {
            if ($e === '.' || $e === '..' || in_array($e, self::KEEP, true)) {
                continue;
            }
            if (!is_writable("$root/$e")) {
                $locked[] = $e;
            }
        }
        if (!is_writable($root . '/storage')) {
            $locked[] = 'storage';
        }
        if ($locked) {
            $problems[] = 'PHP cannot write to: ' . implode(', ', array_slice($locked, 0, 6)) . '. Set folders to 755 and files to 644 in File Manager, owned by your cPanel user.';
        }
        $free = @disk_free_space($root);
        $need = max(60 * 1048576, (int) ($release['size'] ?? 0) * 4);
        if ($free !== false && $free < $need) {
            $problems[] = 'Not enough free disk space: about ' . round($need / 1048576) . ' MB is needed, ' . round($free / 1048576) . ' MB is free.';
        }
        if (($state = self::state()) && ($state['status'] ?? '') === 'installed') {
            $problems[] = 'An update is waiting to be finished. Open Admin → Updates to finish it.';
        }
        return $problems;
    }

    /**
     * The update runs as short steps, one per request, so no request comes near a time limit:
     * status started → backed_up → downloaded → unpacked → installed (→ finish() → done).
     * Each entry: the step that runs next, the label shown while it runs, and the progress after it.
     */
    private const STEPS = [
        'started' => ['backup', 'Making a backup of the database and uploads…', 25],
        'backed_up' => ['download', 'Downloading the release from GitHub…', 50],
        'downloaded' => ['unpack', 'Checking the download and unpacking it…', 70],
        'unpacked' => ['swap', 'Replacing the program files…', 85],
    ];

    /** Begins an update (or starts over after an interrupted one that had not changed anything). */
    public static function start(array $release): array
    {
        $version = (string) ($release['version'] ?? '');
        if (!preg_match('/^\d+\.\d+\.\d+$/', $version) || !version_compare($version, self::current(), '>')) {
            throw new RuntimeException('There is no newer version to install.');
        }
        return self::locked(function () use ($release, $version) {
            if ($problems = self::preflight($release)) {
                throw new RuntimeException($problems[0]);
            }
            $old = self::state();
            if ($old && isset(self::STEPS[$old['status'] ?? ''])) {
                self::remove(self::work() . '/' . $old['dir']); // an interrupted attempt: nothing was changed yet
            }
            $dir = self::work() . '/' . $version;
            self::remove($dir);
            mkdir($dir, 0750, true);
            $state = ['status' => 'started', 'release' => $release, 'from' => self::current(), 'to' => $version, 'dir' => $version, 'started_at' => time()];
            self::writeState($state);
            return self::progress($state);
        }, 'Another update is already running.');
    }

    /** Runs the next step. Returns progress; 'busy' => true when another request is running a step. */
    public static function next(): array
    {
        $result = self::locked(function () {
            $state = self::state();
            $status = $state['status'] ?? '';
            if (!isset(self::STEPS[$status])) {
                return self::progress($state); // installed, failed, done: nothing to do here
            }
            @set_time_limit(600);
            ignore_user_abort(true); // a closed tab must not stop a step half-way
            $dir = self::work() . '/' . $state['dir'];
            $version = $state['to'];
            try {
                switch (self::STEPS[$status][0]) {
                    case 'backup':
                        // If anything goes wrong later, the data can be put back.
                        $state = ['status' => 'backed_up', 'backup' => BackupService::create('preupdate')] + $state;
                        break;
                    case 'download':
                        $zip = "$dir/roleprint-$version.zip";
                        self::download((string) $state['release']['zip_url'], $zip);
                        $sums = self::get((string) $state['release']['sums_url']);
                        if ($sums['status'] !== 200 || !preg_match('/^([a-f0-9]{64})\s+\*?' . preg_quote("roleprint-$version.zip", '/') . '\s*$/mi', $sums['body'], $m)) {
                            throw new RuntimeException('The release has no checksum for its zip, so it was not installed.');
                        }
                        if (!hash_equals(strtolower($m[1]), (string) hash_file('sha256', $zip))) {
                            throw new RuntimeException('The downloaded file does not match the release checksum, so it was not installed. Try again later.');
                        }
                        $state = ['status' => 'downloaded'] + $state;
                        break;
                    case 'unpack':
                        $zip = "$dir/roleprint-$version.zip";
                        self::extract($zip, "$dir/new");
                        $new = "$dir/new/roleprint";
                        if (trim((string) @file_get_contents("$new/VERSION")) !== $version || !is_file("$new/vendor/autoload.php") || !is_file("$new/public/index.php") || !is_dir("$new/app")) {
                            throw new RuntimeException('The downloaded zip is not a complete Roleprint ' . $version . ' bundle.');
                        }
                        @unlink($zip);
                        $state = ['status' => 'unpacked'] + $state;
                        break;
                    case 'swap':
                        $state = self::swap($state, $dir);
                        break;
                }
            } catch (\Throwable $e) {
                if ($status !== 'unpacked') {
                    self::remove($dir); // nothing outside storage/updates was touched
                }
                error_log('Update to ' . $version . ' failed: ' . $e);
                $state = ['status' => 'failed', 'error' => $e->getMessage(), 'changed' => false, 'failed_at' => time()] + $state;
                self::writeState($state);
                return self::progress($state);
            }
            self::writeState($state);
            return self::progress($state);
        }, null);
        return $result ?? (['busy' => true] + self::progress(self::state()));
    }

    /** Swaps the code: maintenance on, entry by entry with a journal; on failure the old code goes back. */
    private static function swap(array $state, string $dir): array
    {
        $root = self::root();
        $new = "$dir/new/roleprint";
        // Keep visitors out while files change. Administrators can still sign in.
        $wasMaintenance = Flags::enabled('maintenance');
        Flags::set('maintenance', true);
        self::remove("$dir/old");
        mkdir("$dir/old", 0750);
        $journal = [];
        try {
            foreach (scandir($new) ?: [] as $e) {
                if ($e === '.' || $e === '..' || in_array($e, self::KEEP, true)) {
                    continue;
                }
                $had = file_exists("$root/$e") || is_link("$root/$e");
                $journal[] = ['entry' => $e, 'had' => $had];
                self::writeJson("$dir/journal.json", $journal);
                if ($had && !@rename("$root/$e", "$dir/old/$e")) {
                    throw new RuntimeException("Could not move $e aside.");
                }
                if (self::$failAt === $e || !@rename("$new/$e", "$root/$e")) {
                    throw new RuntimeException("Could not put the new $e in place.");
                }
            }
            self::copyMissing("$new/storage", "$root/storage"); // new protective files or folders only
        } catch (\Throwable $e) {
            self::restoreCode($dir);
            Flags::set('maintenance', $wasMaintenance);
            throw $e;
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        return ['status' => 'installed', 'maintenance_before' => $wasMaintenance, 'installed_at' => time()] + $state;
    }

    /** What the progress bar shows for a state. */
    public static function progress(?array $state): array
    {
        $status = (string) ($state['status'] ?? '');
        $percent = ['started' => 5, 'backed_up' => 25, 'downloaded' => 50, 'unpacked' => 70, 'installed' => 90, 'done' => 100][$status] ?? 0;
        $label = self::STEPS[$status][1] ?? match ($status) {
            'installed' => 'Updating the database…',
            'done' => 'Finished.',
            'failed' => 'The update did not complete.',
            default => '',
        };
        $out = ['status' => $status, 'percent' => $percent, 'label' => $label, 'to' => $state['to'] ?? null];
        if ($status === 'failed') {
            $out['error'] = ($state['changed'] ?? true) === false
                ? 'The update was not installed and the site is unchanged. Reason: ' . ($state['error'] ?? 'unknown')
                : (string) ($state['error'] ?? 'unknown');
        }
        return $out;
    }

    /** True while an attempt stopped before any program file changed (it can simply be started again). */
    public static function interrupted(): bool
    {
        $status = self::state()['status'] ?? '';
        return isset(self::STEPS[$status]);
    }

    /**
     * All steps up to the swap in one go (no-JavaScript fallback and tests).
     * The caller must then send the admin to finish() in a new request, so it runs on the new code.
     */
    public static function install(array $release): array
    {
        $p = self::start($release);
        while (isset(self::STEPS[$p['status']])) {
            $p = self::next();
            if (!empty($p['busy'])) {
                throw new RuntimeException('Another update is already running.');
            }
        }
        if ($p['status'] !== 'installed') {
            throw new RuntimeException((string) (self::state()['error'] ?? 'The update did not complete.'));
        }
        $state = self::state();
        return ['from' => $state['from'], 'to' => $state['to'], 'backup' => $state['backup']];
    }

    /** Runs $fn under the update lock; returns null (or throws $busyMessage) when it is held. */
    private static function locked(callable $fn, ?string $busyMessage): mixed
    {
        $lock = fopen(self::work() . '/update.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock) {
                fclose($lock);
            }
            if ($busyMessage !== null) {
                throw new RuntimeException($busyMessage);
            }
            return null;
        }
        try {
            return $fn();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Tests: make the swap fail at this entry. */
    public static ?string $failAt = null;

    /** Step 6, on the new code: database update and a quick check. Rolls everything back on failure. */
    public static function finish(): array
    {
        $state = self::state();
        if (!$state || ($state['status'] ?? '') !== 'installed') {
            throw new RuntimeException('There is no update waiting to be finished.');
        }
        $dir = self::work() . '/' . $state['dir'];
        $ran = [];
        $migrating = false;
        try {
            $migrating = (bool) Migrator::pending();
            $ran = Migrator::run();
            Database::value('SELECT 1');
            if (self::current() !== $state['to']) {
                throw new RuntimeException('The new files are not in place.');
            }
        } catch (\Throwable $e) {
            self::restoreCode($dir);
            $restored = false;
            if ($migrating) {
                try {
                    $path = BackupService::path((string) $state['backup']);
                    if ($path) {
                        BackupService::restore($path);
                        $restored = true;
                    }
                } catch (\Throwable $r) {
                    error_log('Restoring the pre-update backup failed: ' . $r->getMessage());
                }
            }
            self::writeState(['status' => 'failed', 'error' => $e->getMessage(), 'restored' => $restored, 'failed_at' => time()] + $state);
            error_log('Update to ' . $state['to'] . ' failed: ' . $e);
            throw new RuntimeException('The update to ' . $state['to'] . ' failed and version ' . $state['from'] . ' was put back' . ($restored ? ', with the data from the backup made just before' : '') . '. The site is still in maintenance mode: check Admin → Error log, then turn maintenance off in Admin → Overview. Reason: ' . $e->getMessage());
        }
        self::remove("$dir/new");
        foreach (glob(self::work() . '/*', GLOB_ONLYDIR) ?: [] as $other) {
            if (basename($other) !== $state['dir']) {
                self::remove($other); // older leftovers; only the newest update can be undone
            }
        }
        self::writeState(['status' => 'done', 'migrations' => $ran, 'finished_at' => time()] + $state);
        @file_put_contents(self::root() . '/storage/migrated-version', $state['to']);
        Flags::set('maintenance', (bool) $state['maintenance_before']);
        Audit::log('admin.updated', null, null, ['from' => $state['from'], 'to' => $state['to'], 'backup' => $state['backup'], 'migrations' => $ran]);
        return ['from' => $state['from'], 'to' => $state['to'], 'migrations' => $ran];
    }

    /** The last finished update, if it can still be undone. */
    public static function undoable(): ?array
    {
        $state = self::state();
        if (!$state || ($state['status'] ?? '') !== 'done' || ($state['finished_at'] ?? 0) < time() - 86400 * self::UNDO_DAYS) {
            return null;
        }
        return is_dir(self::work() . '/' . $state['dir'] . '/old') && self::current() === $state['to'] ? $state : null;
    }

    /** Puts the previous version back. If the update changed the database, the pre-update backup is restored too. */
    public static function undo(): array
    {
        $state = self::undoable() ?? throw new RuntimeException('There is no update that can be undone.');
        $dir = self::work() . '/' . $state['dir'];
        $path = null;
        if (!empty($state['migrations'])) {
            $path = BackupService::path((string) $state['backup']) ?? throw new RuntimeException('The backup made before the update is gone, so the data cannot be put back. Undo is not possible.');
        }
        $was = Flags::enabled('maintenance');
        Flags::set('maintenance', true);
        try {
            self::restoreCode($dir);
            if ($path) {
                BackupService::restore($path);
            }
        } finally {
            Flags::set('maintenance', $was);
        }
        self::writeState(['status' => 'undone', 'undone_at' => time()] + $state);
        @file_put_contents(self::root() . '/storage/migrated-version', $state['from']);
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        Audit::log('admin.update_undone', null, null, ['from' => $state['to'], 'to' => $state['from']]);
        return ['from' => $state['to'], 'to' => $state['from'], 'restored' => $path !== null];
    }

    public static function state(): ?array
    {
        $data = json_decode((string) @file_get_contents(self::root() . '/storage/updates/state.json'), true);
        return is_array($data) ? $data : null;
    }

    /**
     * After a manual upload: when VERSION changed since the last database update, back up and
     * apply pending migrations once, so new code never runs against an old database.
     */
    public static function autoMigrate(): void
    {
        if (defined('ROLEPRINT_TESTING') || PHP_SAPI === 'cli') {
            return;
        }
        $marker = self::root() . '/storage/migrated-version';
        $version = self::current();
        if (trim((string) @file_get_contents($marker)) === $version) {
            return;
        }
        if (($state = self::state()) && ($state['status'] ?? '') === 'installed') {
            return; // the updater's finish step handles it, with rollback
        }
        $lock = @fopen(self::root() . '/storage/migrate.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            return; // another request is doing it
        }
        try {
            if (Migrator::pending()) {
                BackupService::create('preupdate');
                $ran = Migrator::run();
                Audit::log('system.migrated', null, null, ['version' => $version, 'migrations' => $ran], null);
            }
            file_put_contents($marker, $version);
        } catch (\Throwable $e) {
            error_log('Automatic database update failed: ' . $e); // Diagnostics still offers the manual button
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    // ---------------------------------------------------------------- helpers

    /** Moves new code out and the previous code back, following the journal in reverse. */
    private static function restoreCode(string $dir): void
    {
        $root = self::root();
        $journal = json_decode((string) @file_get_contents("$dir/journal.json"), true) ?: [];
        $trash = "$dir/undone";
        self::remove($trash);
        @mkdir($trash, 0750, true);
        foreach (array_reverse($journal) as $j) {
            $e = (string) $j['entry'];
            $aside = file_exists("$dir/old/$e") || is_link("$dir/old/$e");
            if ($j['had'] && !$aside) {
                continue; // never moved aside, so the original is still in place
            }
            if (file_exists("$root/$e") || is_link("$root/$e")) {
                @rename("$root/$e", "$trash/$e");
            }
            if ($aside) {
                @rename("$dir/old/$e", "$root/$e");
            }
        }
        self::remove($trash);
    }

    /** GET with redirects followed only to GitHub hosts. */
    private static function get(string $url, ?string $saveTo = null): array
    {
        for ($hop = 0; $hop < 5; $hop++) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if (parse_url($url, PHP_URL_SCHEME) !== 'https' || !in_array($host, self::HOSTS, true)) {
                throw new RuntimeException('Refusing to download from ' . ($host ?: 'an unknown address') . '.');
            }
            $res = self::request($url, $saveTo);
            if (in_array($res['status'], [301, 302, 303, 307, 308], true) && !empty($res['location'])) {
                $url = (string) $res['location'];
                continue;
            }
            return $res;
        }
        throw new RuntimeException('Too many redirects.');
    }

    private static function download(string $url, string $path): void
    {
        $res = self::get($url, $path);
        if ($res['status'] !== 200 || !is_file($path) || filesize($path) < 100) {
            throw new RuntimeException('The download failed (status ' . $res['status'] . ').');
        }
    }

    private static function request(string $url, ?string $saveTo): array
    {
        if (self::$http) {
            $res = (self::$http)($url) + ['status' => 0, 'body' => '', 'location' => null];
            if ($saveTo !== null && $res['status'] === 200) {
                file_put_contents($saveTo, $res['body']);
            }
            return $res;
        }
        if (defined('ROLEPRINT_TESTING')) {
            throw new RuntimeException('No network in tests.');
        }
        $ch = curl_init($url);
        $fh = null;
        $headers = [];
        $opts = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $saveTo ? 300 : 15,
            CURLOPT_USERAGENT => 'Roleprint-Updater/' . self::current(),
            CURLOPT_HTTPHEADER => ['Accept: ' . (str_contains($url, 'api.github.com') ? 'application/vnd.github+json' : 'application/octet-stream')],
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$headers) {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $headers[strtolower(trim($k))] = trim($v);
                }
                return strlen($line);
            },
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => fn ($ch, $total, $now) => ($total > self::MAX_ZIP || $now > self::MAX_ZIP) ? 1 : 0,
        ];
        if ($saveTo !== null) {
            $fh = fopen($saveTo, 'wb');
            $opts[CURLOPT_FILE] = $fh;
        } else {
            $opts[CURLOPT_RETURNTRANSFER] = true;
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($fh) {
            fclose($fh);
        }
        if ($body === false) {
            throw new RuntimeException('Could not reach GitHub: ' . $error);
        }
        return ['status' => $status, 'body' => is_string($body) ? $body : '', 'location' => $headers['location'] ?? null];
    }

    /** Extracts after checking that no entry can land outside the target folder. */
    private static function extract(string $zipPath, string $to): void
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The downloaded file is not a valid zip.');
        }
        try {
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = str_replace('\\', '/', (string) $stat['name']);
                if ($name === '' || $name[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $name) || preg_match('#^[A-Za-z]:#', $name) || !str_starts_with($name, 'roleprint/')) {
                    throw new RuntimeException('The zip contains an unsafe path (' . mb_substr($name, 0, 80) . '), so it was not installed.');
                }
                $total += (int) $stat['size'];
            }
            if ($total > self::MAX_ZIP * 4) {
                throw new RuntimeException('The zip is unexpectedly large, so it was not installed.');
            }
            if (!$zip->extractTo($to)) {
                throw new RuntimeException('Could not extract the zip.');
            }
        } finally {
            $zip->close();
        }
    }

    /** Copies files that exist in $from but not in $to; never overwrites. */
    private static function copyMissing(string $from, string $to): void
    {
        if (!is_dir($from)) {
            return;
        }
        if (!is_dir($to)) {
            mkdir($to, 0755, true);
        }
        foreach (scandir($from) ?: [] as $e) {
            if ($e === '.' || $e === '..') {
                continue;
            }
            if (is_dir("$from/$e")) {
                self::copyMissing("$from/$e", "$to/$e");
            } elseif (!file_exists("$to/$e")) {
                copy("$from/$e", "$to/$e");
            }
        }
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $e) {
            if ($e !== '.' && $e !== '..') {
                self::remove("$path/$e");
            }
        }
        @rmdir($path);
    }

    private static function writeState(array $state): void
    {
        self::writeJson(self::work() . '/state.json', $state);
    }

    private static function writeJson(string $path, array $data): void
    {
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
}
