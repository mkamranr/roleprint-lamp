<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Migrator;
use RuntimeException;
use ZipArchive;

/**
 * Portable backups for hosts without shell access.
 *
 * A backup is a zip holding manifest.json, one JSON-lines file per table (db/<table>.jsonl)
 * and the private upload files (files/uploads/...). Because rows are stored as JSON rather
 * than SQL, a backup taken on MySQL restores on SQLite and vice versa, and an older backup
 * restores into a newer schema (new columns take their defaults).
 *
 * If BACKUP_PASSWORD is set, every entry is AES-256 encrypted (opens in 7-Zip and similar).
 */
final class BackupService
{
    /** Rows that are worthless after a restore. */
    private const SKIP_TABLES = ['migrations', 'rate_limits'];
    private const FORMAT = 1;

    public static function dir(): string
    {
        $dir = storage_path('backups');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        if (!is_file($dir . '/.htaccess')) {
            file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
        }
        return $dir;
    }

    /** @return list<array{name:string,size:int,created:int,kind:string}> newest first */
    public static function list(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/roleprint-backup-*.zip') ?: [] as $f) {
            $name = basename($f);
            $out[] = [
                'name' => $name,
                'size' => (int) filesize($f),
                'created' => (int) filemtime($f),
                'kind' => str_contains($name, '-auto') ? 'Automatic' : (str_contains($name, '-prerestore') ? 'Before restore' : (str_contains($name, '-preupdate') ? 'Before update' : 'Manual')),
            ];
        }
        usort($out, fn ($a, $b) => $b['created'] <=> $a['created'] ?: strcmp($b['name'], $a['name']));
        return $out;
    }

    /** Resolves a backup name from user input to a path inside the backup folder, or null. */
    public static function path(string $name): ?string
    {
        if (!preg_match('/^roleprint-backup-[A-Za-z0-9\-]+\.zip$/', $name)) {
            return null;
        }
        $path = self::dir() . '/' . $name;
        return is_file($path) ? $path : null;
    }

    public static function tables(): array
    {
        $tables = Database::driver() === 'sqlite'
            ? array_column(Database::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"), 'name')
            : array_map(fn ($r) => array_values($r)[0], Database::select('SHOW TABLES'));
        return array_values(array_diff($tables, self::SKIP_TABLES));
    }

    /** Creates a backup and returns its file name. $tag: manual | auto | prerestore | preupdate. */
    public static function create(string $tag = 'manual', ?string $targetDir = null): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is required for backups.');
        }
        $dir = $targetDir ?? self::dir();
        $stem = 'roleprint-backup-' . gmdate('Ymd-His') . ($tag === 'manual' ? '' : '-' . $tag);
        $name = $stem . '.zip';
        for ($n = 2; is_file($dir . '/' . $name); $n++) {
            $name = "$stem-$n.zip"; // two backups in the same second (e.g. a quick retry)
        }
        $path = $dir . '/' . $name;
        $tmp = [];
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Could not create the backup file.');
        }
        try {
            $counts = [];
            foreach (self::tables() as $table) {
                $file = tempnam(sys_get_temp_dir(), 'rpb');
                $tmp[] = $file;
                $fh = fopen($file, 'wb');
                $counts[$table] = 0;
                $last = 0;
                $hasId = self::hasIdColumn($table);
                // Stream in chunks so large tables never sit in memory at once.
                do {
                    $rows = $hasId
                        ? Database::select("SELECT * FROM $table WHERE id > ? ORDER BY id LIMIT 500", [$last])
                        : ($counts[$table] === 0 ? Database::select("SELECT * FROM $table") : []);
                    foreach ($rows as $row) {
                        fwrite($fh, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
                        $counts[$table]++;
                        $last = $hasId ? (int) $row['id'] : $last;
                    }
                } while ($hasId && count($rows) === 500);
                fclose($fh);
                self::add($zip, "db/$table.jsonl", $file);
            }
            $files = 0;
            $uploads = storage_path('private/uploads');
            foreach (glob($uploads . '/*') ?: [] as $f) {
                if (is_file($f) && !str_starts_with(basename($f), '.')) {
                    self::add($zip, 'files/uploads/' . basename($f), $f);
                    $files++;
                }
            }
            $manifest = [
                'format' => self::FORMAT,
                'app' => 'roleprint',
                'version' => trim((string) @file_get_contents(base_path('VERSION'))),
                'created_at' => gmdate('c'),
                'driver' => Database::driver(),
                'migrations' => array_column(Database::select('SELECT migration FROM migrations ORDER BY migration'), 'migration'),
                'tables' => $counts,
                'files' => $files,
                'encrypted' => self::password() !== '',
            ];
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            // The manifest stays readable so a backup can be identified without the password.
            if (!$zip->close()) {
                throw new RuntimeException('Could not finish writing the backup file.');
            }
        } catch (\Throwable $e) {
            @$zip->close();
            @unlink($path);
            throw $e;
        } finally {
            foreach ($tmp as $f) {
                @unlink($f);
            }
        }
        @chmod($path, 0640);
        return $name;
    }

    /** Reads and checks a backup's manifest without changing anything. */
    public static function inspect(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('This is not a valid zip file.');
        }
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $zip->close();
        if (!is_array($manifest) || ($manifest['app'] ?? '') !== 'roleprint' || !isset($manifest['tables'])) {
            throw new RuntimeException('This file is not a Roleprint backup.');
        }
        if ((int) ($manifest['format'] ?? 0) > self::FORMAT) {
            throw new RuntimeException('This backup was made by a newer version of Roleprint. Update the app first.');
        }
        $unknown = array_diff($manifest['migrations'] ?? [], array_map(fn ($f) => basename($f, '.php'), glob(base_path('database/migrations/*.php'))));
        if ($unknown) {
            throw new RuntimeException('This backup was made by a newer version of Roleprint (unknown database changes). Update the app first.');
        }
        return $manifest;
    }

    /**
     * Replaces all data with the backup's contents. Everything happens in one transaction for
     * the database; upload files are swapped only after the database part succeeds.
     */
    public static function restore(string $path): array
    {
        $manifest = self::inspect($path);
        Migrator::run();
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::RDONLY);
        if (($manifest['encrypted'] ?? false)) {
            if (self::password() === '') {
                $zip->close();
                throw new RuntimeException('This backup is encrypted. Set BACKUP_PASSWORD in .env to the password used when it was made.');
            }
            $zip->setPassword(self::password());
        }
        // Check every table entry is readable before touching any data.
        foreach (array_keys($manifest['tables']) as $table) {
            $probe = @$zip->getStream("db/$table.jsonl");
            if ($probe === false) {
                $zip->close();
                throw new RuntimeException(($manifest['encrypted'] ?? false)
                    ? 'The backup could not be decrypted. Check that BACKUP_PASSWORD matches the password used when it was made.'
                    : "The backup is missing data for $table.");
            }
            fclose($probe);
        }
        $pdo = Database::connection();
        $driver = Database::driver();
        $current = self::tables();
        // Site state that belongs to "now", not to the backup.
        $maintenance = (bool) Database::value("SELECT is_enabled FROM feature_flags WHERE flag_key = 'maintenance'");
        $restored = [];
        try {
            if ($driver === 'sqlite') {
                $pdo->exec('PRAGMA foreign_keys = OFF');
            } else {
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            }
            Database::transaction(function () use ($zip, $manifest, $current, &$restored) {
                foreach ($current as $table) {
                    Database::execute("DELETE FROM $table");
                }
                foreach (array_keys($manifest['tables']) as $table) {
                    if (!in_array($table, $current, true)) {
                        continue; // table removed in a later version
                    }
                    $stream = $zip->getStream("db/$table.jsonl");
                    if ($stream === false) {
                        throw new RuntimeException("The backup is missing data for $table.");
                    }
                    $cols = self::columns($table);
                    $n = 0;
                    while (($line = fgets($stream)) !== false) {
                        if (trim($line) === '') {
                            continue;
                        }
                        $row = json_decode($line, true);
                        if (!is_array($row)) {
                            fclose($stream);
                            throw new RuntimeException("The backup data for $table is damaged" . (($manifest['encrypted'] ?? false) ? ' or the password is wrong' : '') . '.');
                        }
                        Database::insert($table, array_intersect_key($row, array_flip($cols)));
                        $n++;
                    }
                    fclose($stream);
                    if ($n !== (int) $manifest['tables'][$table]) {
                        throw new RuntimeException("The backup data for $table is incomplete" . (($manifest['encrypted'] ?? false) ? ' or the password is wrong' : '') . '.');
                    }
                    $restored[$table] = $n;
                }
            });
        } finally {
            if ($driver === 'sqlite') {
                $pdo->exec('PRAGMA foreign_keys = ON');
            } else {
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            }
        }
        \App\Core\Flags::reset();
        \App\Core\Flags::set('maintenance', $maintenance);
        self::endAllSessions();

        if ($driver === 'mysql') {
            // Keep AUTO_INCREMENT ahead of restored ids (MySQL does this itself on insert, but be explicit).
            foreach (array_keys($restored) as $table) {
                $max = (int) Database::value("SELECT COALESCE(MAX(id), 0) FROM $table");
                if ($max > 0 && self::hasIdColumn($table)) {
                    $pdo->exec("ALTER TABLE $table AUTO_INCREMENT = " . ($max + 1));
                }
            }
        }

        // Swap upload files: extract to a staging folder, then replace.
        $uploads = storage_path('private/uploads');
        $staging = storage_path('private/uploads-restore-' . bin2hex(random_bytes(4)));
        mkdir($staging, 0750, true);
        $files = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);
            if (!str_starts_with($entry, 'files/uploads/')) {
                continue;
            }
            $base = basename($entry);
            if ($base === '' || str_starts_with($base, '.') || !preg_match('/^[A-Za-z0-9._\-]+$/', $base)) {
                continue;
            }
            $data = $zip->getFromIndex($i);
            if ($data === false) {
                continue;
            }
            file_put_contents($staging . '/' . $base, $data);
            $files++;
        }
        $zip->close();
        foreach (glob($uploads . '/*') ?: [] as $f) {
            if (is_file($f) && !str_starts_with(basename($f), '.')) {
                @unlink($f);
            }
        }
        foreach (glob($staging . '/*') ?: [] as $f) {
            rename($f, $uploads . '/' . basename($f));
        }
        @rmdir($staging);

        return ['tables' => $restored, 'files' => $files, 'manifest' => $manifest];
    }

    /**
     * After a restore, user ids may belong to different people than before, so no existing
     * session may survive: delete stored sessions and move every session_version far forward.
     */
    private static function endAllSessions(): void
    {
        Database::execute('UPDATE users SET session_version = session_version + ?', [random_int(1000, 1000000)]);
        foreach (glob(storage_path('sessions/sess_*')) ?: [] as $f) {
            @unlink($f);
        }
    }

    /** Deletes the oldest automatic backups beyond the retention count. */
    public static function prune(int $keep): int
    {
        $auto = array_values(array_filter(self::list(), fn ($b) => $b['kind'] !== 'Manual'));
        $deleted = 0;
        foreach (array_slice($auto, max(0, $keep)) as $b) {
            if (@unlink(self::dir() . '/' . $b['name'])) {
                $deleted++;
            }
        }
        return $deleted;
    }

    private static function password(): string
    {
        return (string) config('app.backup_password', '');
    }

    private static function add(ZipArchive $zip, string $entry, string $file): void
    {
        $zip->addFile($file, $entry);
        if (self::password() !== '') {
            $zip->setEncryptionName($entry, ZipArchive::EM_AES_256, self::password());
        }
    }

    private static function columns(string $table): array
    {
        if (Database::driver() === 'sqlite') {
            return array_column(Database::select("PRAGMA table_info($table)"), 'name');
        }
        return array_column(Database::select("SHOW COLUMNS FROM $table"), 'Field');
    }

    private static function hasIdColumn(string $table): bool
    {
        return in_array('id', self::columns($table), true);
    }
}
