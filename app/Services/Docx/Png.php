<?php

declare(strict_types=1);

namespace App\Services\Docx;

/**
 * Minimal PNG encoder (RGBA, no GD needed) for the small images in Word exports:
 * coloured contact icons, timeline dots, language dots and page backgrounds.
 */
final class Png
{
    public static function available(): bool
    {
        return function_exists('gzcompress');
    }

    /** @param string $rgba raw pixels, 4 bytes each, row by row */
    public static function encode(int $w, int $h, string $rgba): string
    {
        $raw = '';
        $row = $w * 4;
        for ($y = 0; $y < $h; $y++) {
            $raw .= "\0" . substr($rgba, $y * $row, $row);
        }
        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 6, 0, 0, 0))
            . self::chunk('IDAT', (string) gzcompress($raw, 9))
            . self::chunk('IEND', '');
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }

    /** [r, g, b] from "1f5eff" or "#1f5eff". */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    public static function solid(string $hex): string
    {
        [$r, $g, $b] = self::rgb($hex);
        return self::encode(1, 1, chr($r) . chr($g) . chr($b) . "\xff");
    }

    /** A vertical gradient, 1 pixel wide; Word stretches it over the page. */
    public static function verticalGradient(string $top, string $bottom, int $steps = 256): string
    {
        [$r1, $g1, $b1] = self::rgb($top);
        [$r2, $g2, $b2] = self::rgb($bottom);
        $px = '';
        for ($i = 0; $i < $steps; $i++) {
            $t = $i / max(1, $steps - 1);
            $px .= chr((int) round($r1 + ($r2 - $r1) * $t)) . chr((int) round($g1 + ($g2 - $g1) * $t)) . chr((int) round($b1 + ($b2 - $b1) * $t)) . "\xff";
        }
        return self::encode(1, $steps, $px);
    }

    /** An alpha mask (one byte per pixel) filled with a colour. */
    public static function fromMask(string $mask, int $size, string $hex): string
    {
        [$r, $g, $b] = self::rgb($hex);
        $rgb = chr($r) . chr($g) . chr($b);
        $px = '';
        for ($i = 0, $n = $size * $size; $i < $n; $i++) {
            $px .= $rgb . $mask[$i];
        }
        return self::encode($size, $size, $px);
    }

    /**
     * Filled circles in a row (anti-aliased by 4×4 supersampling).
     * @param list<string> $colors one hex colour per circle
     */
    public static function dots(array $colors, int $d = 32, int $gap = 10): string
    {
        $n = count($colors);
        $w = $n * $d + ($n - 1) * $gap;
        $rgbs = array_map([self::class, 'rgb'], $colors);
        $rad = $d / 2;
        $px = '';
        for ($y = 0; $y < $d; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $i = intdiv($x, $d + $gap);
                $cx = $i * ($d + $gap) + $rad;
                $cover = 0;
                for ($sy = 0; $sy < 4; $sy++) {
                    for ($sx = 0; $sx < 4; $sx++) {
                        $dx = $x + ($sx + .5) / 4 - $cx;
                        $dy = $y + ($sy + .5) / 4 - $rad;
                        $cover += ($dx * $dx + $dy * $dy) <= $rad * $rad ? 1 : 0;
                    }
                }
                [$r, $g, $b] = $rgbs[min($i, $n - 1)];
                $px .= chr($r) . chr($g) . chr($b) . chr((int) round($cover / 16 * 255));
            }
        }
        return self::encode($w, $d, $px);
    }

    /** A circle with an outline (anti-aliased), e.g. the hollow timeline markers. */
    public static function ring(string $stroke, string $fill, int $d = 30, float $width = 3): string
    {
        $cs = self::rgb($stroke);
        $cf = self::rgb($fill);
        $rad = $d / 2;
        $px = '';
        for ($y = 0; $y < $d; $y++) {
            for ($x = 0; $x < $d; $x++) {
                $in = $edge = 0;
                for ($sy = 0; $sy < 4; $sy++) {
                    for ($sx = 0; $sx < 4; $sx++) {
                        $dist = hypot($x + ($sx + .5) / 4 - $rad, $y + ($sy + .5) / 4 - $rad);
                        if ($dist <= $rad) {
                            $in++;
                            $edge += $dist > $rad - $width ? 1 : 0;
                        }
                    }
                }
                $k = $in ? $edge / $in : 0;
                foreach ([0, 1, 2] as $c) {
                    $px .= chr((int) round($cs[$c] * $k + $cf[$c] * (1 - $k)));
                }
                $px .= chr((int) round($in / 16 * 255));
            }
        }
        return self::encode($d, $d, $px);
    }
}
