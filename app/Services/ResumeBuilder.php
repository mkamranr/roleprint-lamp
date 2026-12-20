<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Builds a resume content snapshot (schema v1) from Career DNA.
 *
 * Content shape:
 *  contact  {name, headline, email, phone, location, website, linkedin, github, work_authorization}
 *  sections [{id, type, label, visible, text?, items?: Entry[]}]
 *  settings {template, accent, font, density, date_format, spelling, page_size}
 *  meta     {country, target_role, job_description_id}
 *
 * Entry: {k, sid, title, subtitle, org, location, start, end, current, date, description, bullets[], tags[], url, visible}
 * `sid` ("experience:12") links each entry back to its Career DNA source for traceability.
 */
final class ResumeBuilder
{
    public const SCHEMA = 1;

    public const DEFAULT_ORDER = ['summary', 'experience', 'skills', 'education', 'projects', 'certifications', 'languages', 'awards', 'volunteering', 'publications'];

    public const DEFAULT_LABELS = [
        'summary' => 'Professional Summary',
        'experience' => 'Experience',
        'skills' => 'Skills',
        'education' => 'Education',
        'projects' => 'Projects',
        'certifications' => 'Certifications',
        'languages' => 'Languages',
        'awards' => 'Awards',
        'volunteering' => 'Volunteering',
        'publications' => 'Publications',
    ];

    /**
     * @param array $options country (code), template, target_role,
     *                       rank (callable(string type, array entry): float) to reorder entries/bullets by relevance
     */
    public static function fromProfile(array $dna, array $options = []): array
    {
        $pack = !empty($options['country']) ? CountryPacks::find($options['country']) : null;
        $order = $pack['section_order'] ?? self::DEFAULT_ORDER;
        $labels = array_merge(self::DEFAULT_LABELS, $pack['section_labels'] ?? []);
        $p = $dna['profile'];

        $sections = [];
        foreach ($order as $type) {
            if ($type === 'summary') {
                $sections[] = ['id' => 'summary', 'type' => 'summary', 'label' => $labels['summary'], 'visible' => true, 'text' => (string) $p['summary']];
                continue;
            }
            $rows = array_values(array_filter($dna[$type] ?? [], fn ($r) => ($r['visibility'] ?? 'default') !== 'hidden' && ($r['visibility'] ?? '') !== 'private'));
            $items = array_map(fn ($row) => self::entry($type, $row), $rows);
            if (isset($options['rank']) && is_callable($options['rank'])) {
                $items = self::rank($type, $items, $options['rank']);
            }
            $sections[] = ['id' => $type, 'type' => $type, 'label' => $labels[$type] ?? ucfirst($type), 'visible' => count($items) > 0, 'items' => $items];
        }

        return [
            'schema' => self::SCHEMA,
            'contact' => [
                'name' => (string) $p['full_name'],
                'headline' => (string) ($options['target_role'] ?? '') ?: (string) $p['headline'],
                'email' => (string) $p['email'],
                'phone' => (string) $p['phone'],
                'location' => (string) $p['location'],
                'website' => (string) $p['website'],
                'linkedin' => (string) $p['linkedin_url'],
                'github' => (string) $p['github_url'],
                'work_authorization' => '',
            ],
            'sections' => $sections,
            'settings' => self::defaultSettings($options['template'] ?? 'meridian', $pack),
            'meta' => [
                'country' => $pack['code'] ?? null,
                'target_role' => $options['target_role'] ?? null,
                'job_description_id' => $options['job_description_id'] ?? null,
            ],
        ];
    }

    public static function defaultSettings(string $template, ?array $pack = null): array
    {
        $tpl = Templates::find($template) ?? Templates::find('meridian');
        return [
            'template' => $tpl['slug'],
            'accent' => $tpl['default_accent'],
            'font' => $tpl['default_font'],
            'density' => 'normal',
            'date_format' => $pack['date_format'] ?? 'M Y',
            'spelling' => $pack['spelling'] ?? 'en-US',
            'page_size' => $pack['page_size'] ?? 'A4',
        ];
    }

    public static function entry(string $type, array $r): array
    {
        $e = [
            'k' => substr(bin2hex(random_bytes(6)), 0, 10),
            'sid' => $type . ':' . $r['id'],
            'title' => '', 'subtitle' => '', 'org' => '', 'location' => '',
            'start' => '', 'end' => '', 'current' => false, 'date' => '',
            'description' => '', 'bullets' => [], 'tags' => [], 'url' => '', 'visible' => true,
        ];
        switch ($type) {
            case 'experience':
                $e['title'] = $r['job_title'];
                $e['org'] = $r['employer'];
                $e['location'] = (string) $r['location'];
                $e['start'] = (string) $r['start_date'];
                $e['end'] = (string) $r['end_date'];
                $e['current'] = (bool) $r['is_current'];
                $e['description'] = (string) $r['description'];
                $e['bullets'] = array_column($r['bullets'] ?? [], 'bullet_text');
                $e['tags'] = $r['technologies'] ?? json_decode((string) ($r['technologies_json'] ?? '[]'), true) ?: [];
                break;
            case 'education':
                $e['title'] = trim(($r['qualification'] ?? '') . (!empty($r['field_of_study']) ? ', ' . $r['field_of_study'] : ''), ', ') ?: $r['institution'];
                $e['org'] = $r['institution'];
                $e['location'] = (string) $r['location'];
                $e['start'] = (string) $r['start_date'];
                $e['end'] = (string) $r['end_date'];
                $e['bullets'] = TextUtil::lines((string) $r['details']);
                break;
            case 'projects':
                $e['title'] = $r['name'];
                $e['subtitle'] = (string) $r['role'];
                $e['url'] = (string) $r['url'];
                $e['start'] = (string) $r['start_date'];
                $e['end'] = (string) $r['end_date'];
                $e['bullets'] = TextUtil::lines((string) $r['description']);
                $e['tags'] = $r['technologies'] ?? json_decode((string) ($r['technologies_json'] ?? '[]'), true) ?: [];
                break;
            case 'skills':
                $e['title'] = $r['name'];
                $e['subtitle'] = (string) $r['category'];
                break;
            case 'certifications':
                $e['title'] = $r['name'];
                $e['org'] = (string) $r['issuer'];
                $e['date'] = (string) $r['issued_date'];
                $e['url'] = (string) $r['credential_url'];
                break;
            case 'languages':
                $e['title'] = $r['name'];
                $e['subtitle'] = (string) $r['level'];
                break;
            case 'awards':
                $e['title'] = $r['title'];
                $e['org'] = (string) $r['issuer'];
                $e['date'] = (string) $r['award_date'];
                $e['description'] = (string) $r['description'];
                break;
            case 'volunteering':
                $e['title'] = $r['role'];
                $e['org'] = $r['organization'];
                $e['start'] = (string) $r['start_date'];
                $e['end'] = (string) $r['end_date'];
                $e['description'] = (string) $r['description'];
                break;
            case 'publications':
                $e['title'] = $r['title'];
                $e['org'] = (string) $r['publisher'];
                $e['date'] = (string) $r['pub_date'];
                $e['url'] = (string) $r['url'];
                break;
        }
        return $e;
    }

    /** Reorder skills/projects by relevance and bullets within each role; chronological order of roles is preserved. */
    private static function rank(string $type, array $items, callable $score): array
    {
        foreach ($items as &$item) {
            if ($item['bullets']) {
                $scored = array_map(fn ($b, $i) => [$b, $score('bullet', ['text' => $b]), $i], $item['bullets'], array_keys($item['bullets']));
                usort($scored, fn ($a, $b) => [$b[1], $a[2]] <=> [$a[1], $b[2]]);
                $item['bullets'] = array_column($scored, 0);
            }
        }
        unset($item);
        if (in_array($type, ['skills', 'projects', 'certifications'], true)) {
            $indexed = array_map(fn ($it, $i) => [$it, $score($type, $it), $i], $items, array_keys($items));
            usort($indexed, fn ($a, $b) => [$b[1], $a[2]] <=> [$a[1], $b[2]]);
            $items = array_column($indexed, 0);
        }
        return $items;
    }

    /**
     * Applies rewrites the user chose (AI-09: only on explicit approval). Each replaces an existing summary or bullet
     * whose text matches "original"; a "summary" entry (original = '') sets the summary. Returns [content, applied count].
     * @param list<array{original?:mixed, text?:mixed}> $rewrites
     */
    public static function applyRewrites(array $content, array $rewrites, string $summary = ''): array
    {
        $norm = fn ($s) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $s) ?? ''), 'UTF-8');
        $map = [];
        foreach (array_slice($rewrites, 0, 20) as $w) {
            $text = is_array($w) && is_string($w['text'] ?? null) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $w['text']) ?? ''), 0, 1200) : '';
            if ($text !== '' && is_string($w['original'] ?? null) && trim($w['original']) !== '') {
                $map[$norm($w['original'])] = $text;
            }
        }
        $summary = mb_substr(trim((string) $summary), 0, 1500);
        $applied = 0;
        $hasSummary = false;
        foreach ($content['sections'] as &$s) {
            if ($s['type'] === 'summary') {
                $hasSummary = true;
                if ($summary !== '') {
                    $s['text'] = $summary;
                    $s['visible'] = true;
                    $applied++;
                } elseif (isset($map[$norm($s['text'] ?? '')])) {
                    $s['text'] = $map[$norm($s['text'])];
                    $applied++;
                }
                continue;
            }
            foreach ($s['items'] ?? [] as $i => $item) {
                foreach ($item['bullets'] ?? [] as $b => $bullet) {
                    if (isset($map[$norm($bullet)])) {
                        $s['items'][$i]['bullets'][$b] = $map[$norm($bullet)];
                        $applied++;
                    }
                }
            }
        }
        unset($s);
        if ($summary !== '' && !$hasSummary) {
            array_unshift($content['sections'], ['id' => 'summary', 'type' => 'summary', 'label' => self::DEFAULT_LABELS['summary'], 'visible' => true, 'text' => $summary]);
            $applied++;
        }
        return [$content, $applied];
    }

    /** Defensive normaliser for content arriving from the editor: drops unknown keys and coerces types. */
    public static function sanitize(array $content): array
    {
        $str = fn ($v, $max = 2000) => mb_substr(is_scalar($v) ? trim((string) $v) : '', 0, $max);
        $contactKeys = ['name', 'headline', 'email', 'phone', 'location', 'website', 'linkedin', 'github', 'work_authorization'];
        $contact = [];
        foreach ($contactKeys as $k) {
            $contact[$k] = $str($content['contact'][$k] ?? '', 255);
        }
        $sections = [];
        $seen = [];
        foreach ((array) ($content['sections'] ?? []) as $s) {
            $type = (string) ($s['type'] ?? '');
            if (!in_array($type, array_merge(['summary', 'custom'], ProfileSections::TYPES), true)) {
                continue;
            }
            $id = preg_replace('/[^a-z0-9_-]/', '', (string) ($s['id'] ?? $type)) ?: $type;
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $section = ['id' => $id, 'type' => $type, 'label' => $str($s['label'] ?? '', 80) ?: (self::DEFAULT_LABELS[$type] ?? 'Section'), 'visible' => (bool) ($s['visible'] ?? true)];
            if ($type === 'summary') {
                $section['text'] = $str($s['text'] ?? '', 3000);
            } else {
                $section['items'] = [];
                foreach (array_slice((array) ($s['items'] ?? []), 0, 100) as $it) {
                    $section['items'][] = [
                        'k' => preg_replace('/[^a-z0-9]/', '', (string) ($it['k'] ?? '')) ?: substr(bin2hex(random_bytes(6)), 0, 10),
                        'sid' => preg_replace('/[^a-z:0-9]/', '', (string) ($it['sid'] ?? '')),
                        'title' => $str($it['title'] ?? '', 255),
                        'subtitle' => $str($it['subtitle'] ?? '', 255),
                        'org' => $str($it['org'] ?? '', 255),
                        'location' => $str($it['location'] ?? '', 120),
                        'start' => preg_match('/^\d{4}-\d{2}$/', (string) ($it['start'] ?? '')) ? $it['start'] : '',
                        'end' => preg_match('/^\d{4}-\d{2}$/', (string) ($it['end'] ?? '')) ? $it['end'] : '',
                        'current' => (bool) ($it['current'] ?? false),
                        'date' => preg_match('/^\d{4}-\d{2}$/', (string) ($it['date'] ?? '')) ? $it['date'] : '',
                        'description' => $str($it['description'] ?? '', 2000),
                        'bullets' => array_values(array_filter(array_map(fn ($b) => $str($b, 600), array_slice((array) ($it['bullets'] ?? []), 0, 30)), fn ($b) => $b !== '')),
                        'tags' => array_values(array_filter(array_map(fn ($b) => $str($b, 60), array_slice((array) ($it['tags'] ?? []), 0, 40)))),
                        'url' => self::safeUrl($str($it['url'] ?? '', 255)),
                        'visible' => (bool) ($it['visible'] ?? true),
                    ];
                }
            }
            $sections[] = $section;
        }
        $s = (array) ($content['settings'] ?? []);
        $template = Templates::find((string) ($s['template'] ?? '')) ?? Templates::find('meridian');
        $settings = [
            'template' => $template['slug'],
            'accent' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($s['accent'] ?? '')) ? $s['accent'] : $template['default_accent'],
            'font' => in_array($s['font'] ?? '', ['sans', 'serif', 'humanist'], true) ? $s['font'] : $template['default_font'],
            'density' => in_array($s['density'] ?? '', ['compact', 'normal', 'relaxed'], true) ? $s['density'] : 'normal',
            'date_format' => in_array($s['date_format'] ?? '', ['M Y', 'F Y', 'm/Y', 'Y-m', 'Y'], true) ? $s['date_format'] : 'M Y',
            'spelling' => in_array($s['spelling'] ?? '', ['en-US', 'en-GB'], true) ? $s['spelling'] : 'en-US',
            'page_size' => in_array($s['page_size'] ?? '', ['A4', 'Letter'], true) ? $s['page_size'] : 'A4',
        ];
        $meta = (array) ($content['meta'] ?? []);
        return [
            'schema' => self::SCHEMA,
            'contact' => $contact,
            'sections' => $sections,
            'settings' => $settings,
            'meta' => [
                'country' => isset($meta['country']) && preg_match('/^[A-Z]{2}$/', (string) $meta['country']) ? $meta['country'] : null,
                'target_role' => isset($meta['target_role']) ? $str($meta['target_role'], 160) : null,
                'job_description_id' => isset($meta['job_description_id']) ? (int) $meta['job_description_id'] : null,
                // Job Match answers used for this resume only (never in the profile); re-applied by "Refresh from profile".
                'job_answers' => GapAnswers::sanitizeList($meta['job_answers'] ?? []),
            ],
        ];
    }

    public static function safeUrl(string $url): string
    {
        return $url !== '' && preg_match('#^https?://#i', $url) ? $url : '';
    }
}
