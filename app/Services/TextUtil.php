<?php

declare(strict_types=1);

namespace App\Services;

final class TextUtil
{
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = str_replace(['’', '‘', '–', '—', "\u{00A0}"], ["'", "'", '-', '-', ' '], $text);
        return preg_replace('/\s+/u', ' ', $text) ?? $text;
    }

    /** Whole-term, case-insensitive match that copes with terms like "C++", "Node.js", ".NET". */
    public static function containsTerm(string $haystack, string $term): bool
    {
        $term = trim(self::normalize($term));
        if ($term === '') {
            return false;
        }
        $pattern = '/(?<![\p{L}\p{N}+#])' . preg_quote($term, '/') . '(?![\p{L}\p{N}+#])/u';
        return (bool) preg_match($pattern, self::normalize($haystack));
    }

    public static function lines(string $text): array
    {
        $lines = preg_split('/\R/u', $text) ?: [];
        $lines = array_map(fn ($l) => trim(preg_replace('/^\s*([•▪◦●\-\*–·]|\d+[.)])\s*/u', '', $l) ?? $l), $lines);
        return array_values(array_filter($lines, fn ($l) => $l !== ''));
    }

    public static function words(string $text): int
    {
        return count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }
}
