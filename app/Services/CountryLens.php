<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Country Lens (spec §2.4): proposes changes for a market and explains each one.
 * Nothing is applied without the user's choice.
 */
final class CountryLens
{
    public static function review(array $content, array $pack): array
    {
        $content = ResumeBuilder::sanitize($content);
        $changes = [];

        $currentOrder = array_map(fn ($s) => $s['type'], $content['sections']);
        $targetOrder = array_values(array_filter($pack['section_order'], fn ($t) => in_array($t, $currentOrder, true)));
        if (array_values(array_intersect($currentOrder, $targetOrder)) !== $targetOrder) {
            $changes[] = ['key' => 'order', 'title' => 'Use the typical section order', 'detail' => implode(' → ', array_map(fn ($t) => $pack['section_labels'][$t] ?? $t, array_slice($targetOrder, 0, 6))) . '…', 'why' => 'A familiar order helps local recruiters find information quickly.'];
        }
        $relabel = [];
        foreach ($content['sections'] as $s) {
            $target = $pack['section_labels'][$s['type']] ?? null;
            if ($target && $target !== $s['label']) {
                $relabel[] = "“{$s['label']}” → “{$target}”";
            }
        }
        if ($relabel) {
            $changes[] = ['key' => 'labels', 'title' => 'Use local section headings', 'detail' => implode(', ', array_slice($relabel, 0, 5)), 'why' => 'Terminology differs between markets (e.g. “CV” vs “Resume”, “Key Skills”).'];
        }
        if ($content['settings']['date_format'] !== $pack['date_format']) {
            $changes[] = ['key' => 'date_format', 'title' => 'Use the local date style', 'detail' => date($content['settings']['date_format'], mktime(0, 0, 0, 3, 1, 2024)) . ' → ' . date($pack['date_format'], mktime(0, 0, 0, 3, 1, 2024)), 'why' => 'Consistent, locally familiar dates are easier to read.'];
        }
        if ($content['settings']['page_size'] !== $pack['page_size']) {
            $changes[] = ['key' => 'page_size', 'title' => 'Use ' . $pack['page_size'] . ' paper', 'detail' => $content['settings']['page_size'] . ' → ' . $pack['page_size'], 'why' => 'Printed copies and PDF viewers in this market default to ' . $pack['page_size'] . '.'];
        }
        $spelling = self::spellingChanges($content, $pack['spelling']);
        if ($spelling) {
            $changes[] = ['key' => 'spelling', 'title' => 'Switch to ' . ($pack['spelling'] === 'en-GB' ? 'UK' : 'US') . ' spelling', 'detail' => implode(', ', array_slice(array_map(fn ($a, $b) => "$a → $b", array_keys($spelling), $spelling), 0, 8)) . (count($spelling) > 8 ? '…' : ''), 'why' => 'Spelling that matches the market reads as more polished. Proper nouns and quoted titles are left alone where possible — review afterwards.', 'count' => count($spelling)];
        } elseif ($content['settings']['spelling'] !== $pack['spelling']) {
            $changes[] = ['key' => 'spelling', 'title' => 'Mark this version as ' . $pack['spelling'], 'detail' => 'No spelling differences found.', 'why' => 'Future checks will use the right variant.'];
        }

        $warnings = [];
        $c = $content['contact'];
        if ($pack['photo']['policy'] === 'discouraged') {
            $warnings[] = ['level' => 'info', 'text' => 'Photos are generally discouraged in this market. ' . $pack['photo']['explanation']];
        }
        if (in_array('nationality', $pack['personal_details']['avoid'], true) && preg_match('/\bnationality\b|\bcitizen(ship)?\b/i', Exporter::text($content))) {
            $warnings[] = ['level' => 'warning', 'text' => 'Your resume mentions nationality or citizenship, which is usually omitted in this market unless the employer asks.'];
        }
        if (preg_match('/\b(date of birth|d\.o\.b|born on|marital status|married|single|religion)\b/i', Exporter::text($content))) {
            $warnings[] = ['level' => 'warning', 'text' => 'Your resume appears to contain personal details (such as date of birth, marital status or religion). ' . $pack['personal_details']['explanation']];
        }
        $optional = $pack['optional_fields'] ?? [];
        return ['changes' => $changes, 'warnings' => $warnings, 'optional_fields' => $optional, 'spelling_map' => $spelling];
    }

    public static function apply(array $content, array $pack, array $accepted): array
    {
        $content = ResumeBuilder::sanitize($content);
        if (in_array('order', $accepted, true)) {
            $rank = array_flip($pack['section_order']);
            usort($content['sections'], fn ($a, $b) => ($rank[$a['type']] ?? 99) <=> ($rank[$b['type']] ?? 99));
        }
        if (in_array('labels', $accepted, true)) {
            foreach ($content['sections'] as &$s) {
                $s['label'] = $pack['section_labels'][$s['type']] ?? $s['label'];
            }
            unset($s);
        }
        if (in_array('date_format', $accepted, true)) {
            $content['settings']['date_format'] = $pack['date_format'];
        }
        if (in_array('page_size', $accepted, true)) {
            $content['settings']['page_size'] = $pack['page_size'];
        }
        if (in_array('spelling', $accepted, true)) {
            $content = self::convertSpelling($content, $pack['spelling']);
            $content['settings']['spelling'] = $pack['spelling'];
        }
        $content['meta']['country'] = $pack['code'];
        return $content;
    }

    private static function map(string $target): array
    {
        static $usGb = null;
        $usGb ??= json_decode((string) file_get_contents(base_path('resources/data/spelling-us-gb.json')), true) ?: [];
        return $target === 'en-GB' ? $usGb : array_flip($usGb);
    }

    /** @return array<string,string> words found → replacement */
    public static function spellingChanges(array $content, string $target): array
    {
        $map = self::map($target);
        $text = mb_strtolower(Exporter::text($content));
        $found = [];
        foreach ($map as $from => $to) {
            if (preg_match('/\b' . preg_quote($from, '/') . '\b/u', $text)) {
                $found[$from] = $to;
            }
        }
        return $found;
    }

    public static function convertSpelling(array $content, string $target): array
    {
        $map = self::map($target);
        $fix = function (string $text) use ($map): string {
            return preg_replace_callback('/\b[\p{L}]+\b/u', function ($m) use ($map) {
                $w = $m[0];
                $lower = mb_strtolower($w);
                if (!isset($map[$lower])) {
                    return $w;
                }
                $r = $map[$lower];
                if ($w === mb_strtoupper($w) && mb_strlen($w) > 1) {
                    return mb_strtoupper($r);
                }
                return ctype_upper(mb_substr($w, 0, 1)) ? mb_strtoupper(mb_substr($r, 0, 1)) . mb_substr($r, 1) : $r;
            }, $text) ?? $text;
        };
        $content['contact']['headline'] = $fix($content['contact']['headline']);
        foreach ($content['sections'] as &$s) {
            if (isset($s['text'])) {
                $s['text'] = $fix($s['text']);
            }
            foreach ($s['items'] ?? [] as &$it) {
                // Organisation names and titles of publications are proper nouns: leave them.
                $it['title'] = in_array($s['type'], ['experience', 'volunteering'], true) ? $fix($it['title']) : $it['title'];
                $it['description'] = $fix($it['description']);
                $it['bullets'] = array_map($fix, $it['bullets']);
            }
            unset($it);
        }
        unset($s);
        return $content;
    }
}
