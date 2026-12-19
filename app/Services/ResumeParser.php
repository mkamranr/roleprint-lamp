<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Heuristic, conservative resume parser (spec §11.3).
 * It never guesses silently: every value carries a confidence ('high' | 'medium' | 'low')
 * and low-confidence values must be confirmed by the user on the review screen.
 */
final class ResumeParser
{
    private const HEADINGS = [
        'summary' => ['summary', 'professional summary', 'profile', 'professional profile', 'about me', 'about', 'objective', 'career objective', 'career summary', 'personal statement', 'executive summary'],
        'experience' => ['experience', 'work experience', 'professional experience', 'employment', 'employment history', 'work history', 'career history', 'relevant experience', 'professional background'],
        'education' => ['education', 'academic background', 'education and training', 'academic qualifications', 'qualifications', 'education & training'],
        'skills' => ['skills', 'technical skills', 'key skills', 'core skills', 'core competencies', 'competencies', 'areas of expertise', 'expertise', 'skills & tools', 'skills and tools', 'tools', 'technologies'],
        'projects' => ['projects', 'personal projects', 'selected projects', 'key projects', 'open source', 'portfolio'],
        'certifications' => ['certifications', 'certificates', 'licenses', 'licences', 'licenses and certifications', 'licenses & certifications', 'certifications & licenses', 'professional certifications', 'courses', 'training'],
        'languages' => ['languages', 'language skills', 'language proficiency'],
        'awards' => ['awards', 'honours', 'honors', 'awards and honours', 'awards & honors', 'achievements', 'awards & achievements'],
        'volunteering' => ['volunteering', 'volunteer experience', 'volunteer work', 'community involvement', 'voluntary work'],
        'publications' => ['publications', 'research', 'papers'],
        'references' => ['references', 'referees'],
        'interests' => ['interests', 'hobbies', 'hobbies and interests', 'personal interests'],
    ];

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'sept' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    private const DATE = '(?:(?:jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]*\.?\s*,?\s*\d{4}|\d{1,2}\s*[\/.-]\s*\d{4}|\d{4}\s*[\/.-]\s*\d{1,2}|\d{4})';
    private const END = '(?:present|current|now|today|ongoing|to date|date)';

    public static function parse(string $text): array
    {
        $raw = preg_split('/\R/u', str_replace("\t", ' ', $text)) ?: [];
        $lines = [];
        foreach ($raw as $line) {
            $clean = trim(preg_replace('/\s+/u', ' ', $line) ?? '');
            if ($clean !== '') {
                $lines[] = ['text' => self::stripBullet($clean), 'bullet' => self::isBullet($clean)];
            }
        }

        $blocks = ['_header' => []];
        $current = '_header';
        $found = [];
        foreach ($lines as $line) {
            $section = self::headingType($line['text']);
            if ($section !== null && !$line['bullet']) {
                $current = $section;
                $found[] = $section;
                $blocks[$current] ??= [];
                continue;
            }
            $blocks[$current][] = $line;
        }

        $result = [
            'contact' => self::contact($blocks['_header'], $text),
            'summary' => null,
            'experience' => [],
            'education' => [],
            'skills' => [],
            'projects' => [],
            'certifications' => [],
            'languages' => [],
            'awards' => [],
            'sections_found' => array_values(array_unique($found)),
            'unparsed' => [],
        ];

        $headerRest = array_slice($blocks['_header'], 0);
        if (!empty($blocks['summary'])) {
            $result['summary'] = ['value' => implode(' ', array_column($blocks['summary'], 'text')), 'confidence' => 'high'];
        } elseif ($para = self::looseSummary($headerRest)) {
            $result['summary'] = ['value' => $para, 'confidence' => 'low'];
        }
        $result['experience'] = self::entries($blocks['experience'] ?? [], 'experience');
        $result['education'] = self::entries($blocks['education'] ?? [], 'education');
        $result['projects'] = self::entries($blocks['projects'] ?? [], 'projects');
        $result['volunteering'] = self::entries($blocks['volunteering'] ?? [], 'experience');
        $result['skills'] = self::list($blocks['skills'] ?? []);
        $result['certifications'] = array_map(fn ($l) => ['name' => $l, 'confidence' => 'medium'], array_column($blocks['certifications'] ?? [], 'text'));
        $result['awards'] = array_map(fn ($l) => ['title' => $l, 'confidence' => 'medium'], array_column($blocks['awards'] ?? [], 'text'));
        $result['languages'] = array_map(function ($item) {
            if (preg_match('/^(.+?)\s*[\(\-–:]\s*([^)]+)\)?$/u', $item, $m)) {
                return ['name' => trim($m[1]), 'level' => trim($m[2]), 'confidence' => 'medium'];
            }
            return ['name' => $item, 'level' => '', 'confidence' => 'medium'];
        }, self::list($blocks['languages'] ?? []));
        foreach (['references', 'interests'] as $ignored) {
            foreach ($blocks[$ignored] ?? [] as $l) {
                $result['unparsed'][] = $l['text'];
            }
        }
        return $result;
    }

    public static function headingType(string $line): ?string
    {
        $norm = trim(mb_strtolower(rtrim($line, ': ')));
        $norm = preg_replace('/\s+/', ' ', $norm) ?? $norm;
        if (mb_strlen($norm) > 40) {
            return null;
        }
        foreach (self::HEADINGS as $type => $variants) {
            if (in_array($norm, $variants, true)) {
                return $type;
            }
        }
        return null;
    }

    private static function isBullet(string $line): bool
    {
        return (bool) preg_match('/^([•▪◦●■□➢►\-\*–·o]\s|\d+[.)]\s)/u', $line);
    }

    private static function stripBullet(string $line): string
    {
        return trim(preg_replace('/^([•▪◦●■□➢►\-\*–·]|o(?=\s)|\d+[.)])\s*/u', '', $line) ?? $line);
    }

    private static function contact(array $header, string $full): array
    {
        $c = [];
        if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $full, $m)) {
            $c['email'] = ['value' => $m[0], 'confidence' => 'high'];
        }
        if (preg_match('/(?:\+\d{1,3}[\s.-]?)?(?:\(?\d{2,4}\)?[\s.-]?){2,4}\d{2,4}/', implode("\n", array_column($header, 'text')) ?: $full, $m) && strlen(preg_replace('/\D/', '', $m[0])) >= 8) {
            $c['phone'] = ['value' => trim($m[0]), 'confidence' => 'medium'];
        }
        if (preg_match('#(?:https?://)?(?:[a-z]{2,3}\.)?linkedin\.com/in/[A-Za-z0-9_%-]+/?#i', $full, $m)) {
            $c['linkedin_url'] = ['value' => self::withScheme($m[0]), 'confidence' => 'high'];
        }
        if (preg_match('#(?:https?://)?(?:www\.)?github\.com/[A-Za-z0-9_-]+/?#i', $full, $m)) {
            $c['github_url'] = ['value' => self::withScheme($m[0]), 'confidence' => 'high'];
        }
        foreach ($header as $i => $line) {
            $t = $line['text'];
            if (!isset($c['full_name']) && $i < 3 && preg_match('/^[\p{L}][\p{L}\'\.\- ]{1,60}$/u', $t) && TextUtil::words($t) >= 2 && TextUtil::words($t) <= 5 && !self::headingType($t)) {
                $c['full_name'] = ['value' => self::titleCase($t), 'confidence' => $i === 0 ? 'medium' : 'low'];
                continue;
            }
            if (isset($c['full_name']) && !isset($c['headline']) && $i <= 3 && mb_strlen($t) <= 80 && !preg_match('/@|\d{3}|https?:|linkedin|github/i', $t)) {
                $c['headline'] = ['value' => $t, 'confidence' => 'low'];
                continue;
            }
            if (!isset($c['location']) && preg_match('/^([\p{L} .\'-]+),\s*([\p{L} .\'-]+)$/u', $t) && mb_strlen($t) < 60) {
                $c['location'] = ['value' => $t, 'confidence' => 'low'];
            }
            foreach (preg_split('/\s*[|•·]\s*/u', $t) ?: [] as $part) {
                if (!isset($c['location']) && preg_match('/^[\p{L} .\'-]+,\s*[\p{L} .\'-]+$/u', $part) && mb_strlen($part) < 50 && !str_contains($part, '@')) {
                    $c['location'] = ['value' => trim($part), 'confidence' => 'low'];
                }
            }
        }
        return $c;
    }

    private static function looseSummary(array $header): ?string
    {
        $long = array_filter(array_column($header, 'text'), fn ($t) => TextUtil::words($t) >= 12 && !str_contains($t, '@'));
        return $long ? implode(' ', $long) : null;
    }

    private static function list(array $lines): array
    {
        $items = [];
        foreach ($lines as $line) {
            $text = preg_replace('/^[^:]{2,30}:\s*/u', '', $line['text']) ?? $line['text'];
            foreach (preg_split('/\s*[,;|•·]\s*/u', $text) ?: [] as $part) {
                $part = trim($part, " .\t");
                if ($part !== '' && mb_strlen($part) <= 50 && TextUtil::words($part) <= 6) {
                    $items[mb_strtolower($part)] = $part;
                }
            }
        }
        return array_values($items);
    }

    /** Split a section into entries anchored on date ranges; header lines become title/organisation. */
    private static function entries(array $lines, string $kind): array
    {
        if (!$lines) {
            return [];
        }
        $groups = [];
        $currentGroup = null;
        $pendingHeader = [];
        foreach ($lines as $line) {
            $hasDate = !$line['bullet'] && self::findDates($line['text']) !== null;
            if ($hasDate) {
                if ($currentGroup !== null) {
                    // Non-bullet lines directly above a date line belong to the next entry header.
                    $carry = [];
                    while ($currentGroup['body'] && !end($currentGroup['body'])['bullet'] && count($carry) < 2 && mb_strlen(end($currentGroup['body'])['text']) < 90) {
                        array_unshift($carry, array_pop($currentGroup['body'])['text']);
                    }
                    $groups[] = $currentGroup;
                    $pendingHeader = array_merge($carry, $pendingHeader);
                }
                $currentGroup = ['header' => array_merge($pendingHeader, [$line['text']]), 'body' => []];
                $pendingHeader = [];
                continue;
            }
            if ($currentGroup === null) {
                $pendingHeader[] = $line['text'];
                if (count($pendingHeader) > 3) {
                    array_shift($pendingHeader);
                }
                continue;
            }
            // Short non-bullet lines right after the header are part of the header (e.g. employer on its own line).
            if (!$line['bullet'] && !$currentGroup['body'] && count($currentGroup['header']) < 3 && mb_strlen($line['text']) < 70 && TextUtil::words($line['text']) <= 8) {
                $currentGroup['header'][] = $line['text'];
                continue;
            }
            $currentGroup['body'][] = $line;
        }
        if ($currentGroup !== null) {
            $groups[] = $currentGroup;
        } elseif ($pendingHeader) {
            $groups[] = ['header' => $pendingHeader, 'body' => []];
        }
        return array_map(fn ($g) => self::entry($g, $kind), $groups);
    }

    private static function entry(array $group, string $kind): array
    {
        $dates = null;
        $headerParts = [];
        foreach ($group['header'] as $h) {
            $d = self::findDates($h);
            if ($d && !$dates) {
                $dates = $d;
                $h = trim(str_replace($d['raw'], '', $h), " ,|-–—()");
            }
            if ($h !== '') {
                foreach (preg_split('/\s+(?:\||–|—|-)\s+|\s*\|\s*/u', $h) ?: [] as $part) {
                    if (trim($part) !== '') {
                        $headerParts[] = trim($part, ' ,');
                    }
                }
            }
        }
        $notes = [];
        $title = $org = $location = '';
        $conf = 'low';
        $joined = implode(' | ', $headerParts);
        if (preg_match('/^(.+?)\s+(?:at|@)\s+(.+)$/iu', $headerParts[0] ?? '', $m)) {
            [$title, $org] = [trim($m[1]), trim($m[2])];
            $conf = 'medium';
            $rest = array_slice($headerParts, 1);
        } else {
            $title = $headerParts[0] ?? '';
            $org = $headerParts[1] ?? '';
            $rest = array_slice($headerParts, 2);
            $conf = $org !== '' ? 'medium' : 'low';
        }
        // Org with a trailing ", City" → location.
        if ($org !== '' && preg_match('/^(.+?),\s*([\p{L} .\'-]{2,40})$/u', $org, $m) && $kind !== 'education') {
            [$org, $location] = [trim($m[1]), trim($m[2])];
        }
        if ($rest && !$location && mb_strlen($rest[0]) < 50) {
            $location = $rest[0];
        }
        if ($kind === 'education') {
            // Put the institution in "org" and the qualification in "title".
            $isInstitution = fn ($s) => (bool) preg_match('/universit|college|school|institut|academy|polytechnic|faculty/iu', $s);
            if ($isInstitution($title) && !$isInstitution($org)) {
                [$title, $org] = [$org, $title];
            }
            $conf = ($isInstitution($org) && $title !== '') ? 'medium' : 'low';
        }
        if ($dates === null) {
            $notes[] = 'No dates found — please add them.';
        } elseif ($dates['month_assumed']) {
            $notes[] = 'Only years were found; months are set to January. Please check.';
        }
        if ($conf === 'low') {
            $notes[] = 'Could not reliably separate title and organisation — please check.';
        }
        $bullets = [];
        $description = [];
        foreach ($group['body'] as $line) {
            if ($line['bullet'] || TextUtil::words($line['text']) >= 4) {
                $bullets[] = $line['text'];
            } else {
                $description[] = $line['text'];
            }
        }
        return [
            'title' => $title,
            'org' => $org,
            'location' => $location,
            'start' => $dates['start'] ?? '',
            'end' => $dates['end'] ?? '',
            'current' => $dates['current'] ?? false,
            'bullets' => $bullets,
            'description' => implode("\n", $description),
            'raw_header' => $joined,
            'confidence' => $dates === null ? 'low' : $conf,
            'notes' => $notes,
        ];
    }

    /** @return array{raw: string, start: string, end: string, current: bool, month_assumed: bool}|null */
    public static function findDates(string $text): ?array
    {
        $re = '/(' . self::DATE . ')\s*(?:-|–|—|to|until|till)\s*(' . self::DATE . '|' . self::END . ')/iu';
        if (preg_match($re, $text, $m)) {
            [$start, $sa] = self::toMonth($m[1]);
            $current = (bool) preg_match('/^' . self::END . '$/i', trim($m[2]));
            [$end, $ea] = $current ? ['', false] : self::toMonth($m[2]);
            if ($start === '') {
                return null;
            }
            return ['raw' => $m[0], 'start' => $start, 'end' => $end, 'current' => $current, 'month_assumed' => $sa || $ea];
        }
        // Single date (e.g. graduation "2019" or "June 2020") on a short line.
        if (mb_strlen($text) < 120 && preg_match('/\b(' . self::DATE . ')\b/iu', $text, $m) && preg_match('/\b(19[5-9]\d|20[0-4]\d)\b/', $m[1])) {
            [$end, $assumed] = self::toMonth($m[1]);
            return ['raw' => $m[0], 'start' => '', 'end' => $end, 'current' => false, 'month_assumed' => $assumed];
        }
        return null;
    }

    /** @return array{0: string, 1: bool} [YYYY-MM, monthAssumed] */
    private static function toMonth(string $raw): array
    {
        $raw = mb_strtolower(trim($raw));
        if (preg_match('/^([a-z]+)\.?\s*,?\s*(\d{4})$/', $raw, $m)) {
            $mon = self::MONTHS[substr($m[1], 0, 4)] ?? self::MONTHS[substr($m[1], 0, 3)] ?? null;
            return $mon ? [sprintf('%04d-%02d', $m[2], $mon), false] : ['', false];
        }
        if (preg_match('/^(\d{1,2})\s*[\/.-]\s*(\d{4})$/', $raw, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            return [sprintf('%04d-%02d', $m[2], $m[1]), false];
        }
        if (preg_match('/^(\d{4})\s*[\/.-]\s*(\d{1,2})$/', $raw, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return [sprintf('%04d-%02d', $m[1], $m[2]), false];
        }
        if (preg_match('/^(\d{4})$/', $raw, $m) && (int) $m[1] > 1950 && (int) $m[1] < 2100) {
            return [$m[1] . '-01', true];
        }
        return ['', false];
    }

    private static function withScheme(string $url): string
    {
        return preg_match('#^https?://#i', $url) ? $url : 'https://' . $url;
    }

    private static function titleCase(string $name): string
    {
        return $name === mb_strtoupper($name) ? mb_convert_case(mb_strtolower($name), MB_CASE_TITLE) : $name;
    }
}
