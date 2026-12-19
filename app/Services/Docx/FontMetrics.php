<?php

declare(strict_types=1);

namespace App\Services\Docx;

/**
 * Text widths from the embedded TrueType fonts (cmap + hmtx), so the Word export can decide line
 * breaks itself where Word would otherwise split an icon from its text. Kerning is ignored.
 */
final class FontMetrics
{
    /** @var array<string, array{0: int, 1: array<int, int>, 2: array<int, int>}> unitsPerEm, cmap, advances */
    private static array $fonts = [];

    public static function width(string $text, string $family, bool $bold, float $size): float
    {
        $file = Package::FONTS[$family][$bold ? 1 : 0] ?? null;
        if ($file === null) {
            return mb_strlen($text) * $size * 0.55;
        }
        [$upm, $cmap, $adv] = self::$fonts[$file] ??= self::load(base_path('resources/docx/fonts/' . $file));
        $units = 0;
        $fallback = $adv[$cmap[0x6E] ?? 0] ?? $upm / 2; // "n"
        foreach (mb_str_split($text) as $ch) {
            $g = $cmap[mb_ord($ch)] ?? null;
            $units += $g === null ? (in_array(mb_ord($ch), [0x2060, 0x200B], true) ? 0 : $fallback) : ($adv[$g] ?? end($adv));
        }
        return $units / $upm * $size;
    }

    private static function load(string $path): array
    {
        $d = (string) file_get_contents($path);
        $tables = [];
        $n = unpack('n', $d, 4)[1];
        for ($i = 0; $i < $n; $i++) {
            $rec = unpack('a4tag/Nsum/Noff/Nlen', $d, 12 + 16 * $i);
            $tables[$rec['tag']] = $rec['off'];
        }
        $upm = unpack('n', $d, $tables['head'] + 18)[1];
        $numH = unpack('n', $d, $tables['hhea'] + 34)[1];
        $numGlyphs = unpack('n', $d, $tables['maxp'] + 4)[1];
        $adv = [];
        for ($g = 0; $g < $numH; $g++) {
            $adv[$g] = unpack('n', $d, $tables['hmtx'] + 4 * $g)[1];
        }
        for ($g = $numH; $g < $numGlyphs; $g++) {
            $adv[$g] = $adv[$numH - 1];
        }
        return [$upm, self::cmap($d, $tables['cmap']), $adv];
    }

    /** Unicode cmap, format 12 if present, else format 4. */
    private static function cmap(string $d, int $off): array
    {
        $count = unpack('n', $d, $off + 2)[1];
        $sub = [];
        for ($i = 0; $i < $count; $i++) {
            $r = unpack('nplat/nenc/Noff', $d, $off + 4 + 8 * $i);
            $sub[] = $off + $r['off'];
        }
        $map = [];
        foreach ($sub as $s) {
            if (unpack('n', $d, $s)[1] === 12) {
                $groups = unpack('N', $d, $s + 12)[1];
                for ($i = 0; $i < $groups; $i++) {
                    $g = unpack('Nstart/Nend/Nglyph', $d, $s + 16 + 12 * $i);
                    for ($c = $g['start']; $c <= $g['end']; $c++) {
                        $map[$c] = $g['glyph'] + $c - $g['start'];
                    }
                }
                return $map;
            }
        }
        foreach ($sub as $s) {
            if (unpack('n', $d, $s)[1] !== 4) {
                continue;
            }
            $segX2 = unpack('n', $d, $s + 6)[1];
            $ends = $s + 14;
            $starts = $ends + $segX2 + 2;
            $deltas = $starts + $segX2;
            $ranges = $deltas + $segX2;
            for ($i = 0; $i < $segX2 / 2; $i++) {
                $end = unpack('n', $d, $ends + 2 * $i)[1];
                $start = unpack('n', $d, $starts + 2 * $i)[1];
                $delta = unpack('n', $d, $deltas + 2 * $i)[1];
                $ro = unpack('n', $d, $ranges + 2 * $i)[1];
                for ($c = $start; $c <= $end && $c !== 0xFFFF; $c++) {
                    if ($ro === 0) {
                        $g = ($c + $delta) & 0xFFFF;
                    } else {
                        $g = unpack('n', $d, $ranges + 2 * $i + $ro + 2 * ($c - $start))[1];
                        $g = $g ? ($g + $delta) & 0xFFFF : 0;
                    }
                    $map[$c] = $g;
                }
            }
            return $map;
        }
        return $map;
    }
}
