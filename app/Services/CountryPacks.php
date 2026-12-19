<?php

declare(strict_types=1);

namespace App\Services;

/** Country packs are versioned JSON data in resources/country-packs, never hard-coded branching. */
final class CountryPacks
{
    private static ?array $packs = null;

    public static function all(): array
    {
        if (self::$packs === null) {
            self::$packs = [];
            foreach (glob(base_path('resources/country-packs/*.json')) as $file) {
                $pack = json_decode((string) file_get_contents($file), true);
                if (is_array($pack) && isset($pack['code'])) {
                    self::$packs[$pack['code']] = $pack;
                }
            }
            uasort(self::$packs, fn ($a, $b) => strcmp($a['name'], $b['name']));
        }
        return self::$packs;
    }

    public static function find(?string $code): ?array
    {
        return $code ? (self::all()[strtoupper($code)] ?? null) : null;
    }

    public static function options(): array
    {
        return array_map(fn ($p) => $p['name'], self::all());
    }

    public static function flag(?string $code): string
    {
        if (!$code || strlen($code) !== 2) {
            return '';
        }
        $code = strtoupper($code);
        return mb_chr(0x1F1E6 + ord($code[0]) - 65) . mb_chr(0x1F1E6 + ord($code[1]) - 65);
    }

    public static function lengthFor(array $pack, ?string $stage): string
    {
        $key = match ($stage) {
            'student', 'graduate', 'early' => 'early',
            'senior', 'executive' => 'senior',
            default => 'mid',
        };
        return $pack['length_guidance'][$key] ?? '';
    }
}
