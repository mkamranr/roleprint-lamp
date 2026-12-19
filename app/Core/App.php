<?php

declare(strict_types=1);

namespace App\Core;

final class App
{
    private static string $basePath;
    private static array $config = [];

    public static function boot(string $basePath): void
    {
        self::$basePath = rtrim($basePath, '/');
        Env::load(self::$basePath . '/.env');
        foreach (glob(self::$basePath . '/config/*.php') as $file) {
            self::$config[basename($file, '.php')] = require $file;
        }
        date_default_timezone_set('UTC');
        mb_internal_encoding('UTF-8');

        $debug = (bool) self::config('app.debug', false);
        error_reporting(E_ALL);
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');
        ini_set('error_log', self::$basePath . '/storage/logs/php-error.log');
    }

    public static function basePath(): string
    {
        return self::$basePath;
    }

    public static function config(string $key, mixed $default = null): mixed
    {
        $value = self::$config;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    /** For tests: override config at runtime. */
    public static function setConfig(string $key, mixed $value): void
    {
        $ref = &self::$config;
        foreach (explode('.', $key) as $segment) {
            $ref = &$ref[$segment];
        }
        $ref = $value;
    }
}
