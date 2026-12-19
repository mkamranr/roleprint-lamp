<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Runs database/migrations/*.php in order. Each file returns an array of SQL statements
 * written in a portable subset with dialect tokens:
 *   {PK}     auto-increment primary key      {FK}  integer column referencing another table
 *   {TABLE_OPTS} MySQL engine/charset suffix  {LONGTEXT} large text column
 */
final class Migrator
{
    public static function run(?callable $output = null): array
    {
        $pdo = Database::connection();
        $driver = Database::driver();
        $pdo->exec(self::translate('CREATE TABLE IF NOT EXISTS migrations (id {PK}, migration VARCHAR(190) NOT NULL, ran_at DATETIME NOT NULL){TABLE_OPTS}', $driver));
        $done = array_column(Database::select('SELECT migration FROM migrations'), 'migration');
        $ran = [];
        $files = glob(base_path('database/migrations/*.php'));
        sort($files);
        foreach ($files as $file) {
            $name = basename($file, '.php');
            if (in_array($name, $done, true)) {
                continue;
            }
            $statements = require $file;
            foreach ($statements as $sql) {
                $pdo->exec(self::translate($sql, $driver));
            }
            Database::insert('migrations', ['migration' => $name, 'ran_at' => now()]);
            $ran[] = $name;
            if ($output) {
                $output("Migrated: $name");
            }
        }
        return $ran;
    }

    /** Migration files not yet applied to this database. */
    public static function pending(): array
    {
        $pdo = Database::connection();
        $pdo->exec(self::translate('CREATE TABLE IF NOT EXISTS migrations (id {PK}, migration VARCHAR(190) NOT NULL, ran_at DATETIME NOT NULL){TABLE_OPTS}', Database::driver()));
        $done = array_column(Database::select('SELECT migration FROM migrations'), 'migration');
        $all = array_map(fn ($f) => basename($f, '.php'), glob(base_path('database/migrations/*.php')));
        sort($all);
        return array_values(array_diff($all, $done));
    }

    public static function translate(string $sql, string $driver): string
    {
        $map = $driver === 'sqlite'
            ? ['{PK}' => 'INTEGER PRIMARY KEY AUTOINCREMENT', '{FK}' => 'INTEGER', '{TABLE_OPTS}' => '', '{LONGTEXT}' => 'TEXT']
            : ['{PK}' => 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', '{FK}' => 'BIGINT UNSIGNED', '{TABLE_OPTS}' => ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', '{LONGTEXT}' => 'LONGTEXT'];
        return strtr($sql, $map);
    }
}
