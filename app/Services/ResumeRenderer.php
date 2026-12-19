<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\View;

/**
 * Renders resume content to a self-contained HTML document.
 * The same HTML feeds the live preview (mode "preview") and Dompdf (mode "pdf"),
 * which keeps the preview faithful to the exported PDF.
 */
final class ResumeRenderer
{
    public static function html(array $content, string $mode = 'preview'): string
    {
        $content = ResumeBuilder::sanitize($content);
        $settings = $content['settings'];
        $template = Templates::find($settings['template']);
        $css = self::css($template, $settings, $mode);

        [$main, $side, $headerSummary] = self::partition($content, $template);

        return View::renderFile('resume/document', [
            'c' => $content,
            'contact' => $content['contact'],
            'settings' => $settings,
            'template' => $template,
            'mainSections' => $main,
            'sideSections' => $side,
            'headerSummary' => $headerSummary,
            'css' => $css,
            'mode' => $mode,
            'fmt' => fn (?string $start, ?string $end = null, bool $current = false) => $end === null && !$current
                ? fmt_month($start, $settings['date_format'])
                : fmt_date_range($start, $end, $current, $settings['date_format']),
        ]);
    }

    /**
     * Visible, non-empty sections split into [main, side, header summary].
     * Two-column templates move short list sections into the side column, but only as many as fit
     * beside page 1: the side column cannot continue onto later pages, so the rest stay in the main column.
     */
    private static function partition(array $content, array $template): array
    {
        $visible = array_values(array_filter($content['sections'], function ($s) {
            if (!$s['visible']) {
                return false;
            }
            if ($s['type'] === 'summary') {
                return trim($s['text']) !== '';
            }
            return count(array_filter($s['items'], fn ($i) => $i['visible'])) > 0;
        }));
        foreach ($visible as &$s) {
            if (isset($s['items'])) {
                $s['items'] = array_values(array_filter($s['items'], fn ($i) => $i['visible']));
            }
        }
        unset($s);
        $headerSummary = null;
        if ($template['summary_in_header']) {
            foreach ($visible as $i => $s) {
                if ($s['type'] === 'summary') {
                    $headerSummary = $s;
                    unset($visible[$i]);
                    $visible = array_values($visible);
                    break;
                }
            }
        }
        if (!Templates::isTwoColumn($template) || !$template['side']) {
            return [$visible, [], $headerSummary];
        }
        $side = $template['side'];
        self::$sideChars = (int) $side['chars'];
        $budget = (int) $side['lines'] - ($template['layout'] === 'sidebar'
            ? self::sidebarHeaderLines($content['contact'])
            : self::topHeaderLines($content['contact'], $headerSummary));
        $bulletSkills = $template['skills'] === 'bullets';
        $main = $sideOut = [];
        foreach ($visible as $s) {
            $lines = in_array($s['type'], $side['types'], true) ? self::sidebarLines($s, $bulletSkills) : PHP_INT_MAX;
            if ($lines <= $budget) {
                $sideOut[] = $s;
                $budget -= $lines;
            } else {
                $main[] = $s;
            }
        }
        return [$main, $sideOut, $headerSummary];
    }

    /** Approximate characters per side-column line; set per template before estimating. */
    private static int $sideChars = 30;

    private static function wrapLines(string $text, ?int $chars = null): int
    {
        $text = trim($text);
        return $text === '' ? 0 : max(1, (int) ceil(mb_strlen($text) / ($chars ?? self::$sideChars)));
    }

    private static function sidebarHeaderLines(array $contact): int
    {
        $lines = 2 * self::wrapLines((string) ($contact['name'] ?? '')) + self::wrapLines((string) ($contact['headline'] ?? '')) + 2;
        foreach (['email', 'phone', 'location', 'linkedin', 'website', 'github', 'work_authorization'] as $k) {
            $lines += self::wrapLines((string) ($contact[$k] ?? ''));
        }
        return $lines;
    }

    /** Height of a full-width header (name, contact, optional summary) in side-column lines. */
    private static function topHeaderLines(array $contact, ?array $summary): int
    {
        $contactRows = count(array_filter(['email', 'phone', 'location', 'linkedin', 'website', 'github'], fn ($k) => trim((string) ($contact[$k] ?? '')) !== ''));
        $lines = 6 + max(0, $contactRows - 3);
        if ($summary) {
            foreach (preg_split('/\R/u', (string) $summary['text']) ?: [] as $para) {
                $lines += (int) ceil(self::wrapLines($para, 105) * 1.15);
            }
            $lines += 2;
        }
        return $lines;
    }

    /** Estimated height of a section in the sidebar, in lines (title included). */
    public static function sidebarLines(array $s, bool $bulletSkills = false): int
    {
        $lines = 3; // title, rule and spacing
        if ($bulletSkills && in_array($s['type'], ['skills', 'languages'], true)) {
            foreach ($s['items'] as $i) {
                $lines += self::wrapLines($i['title'] . ($i['subtitle'] ? ' (' . $i['subtitle'] . ')' : ''), self::$sideChars - 3);
            }
            return $lines;
        }
        if (in_array($s['type'], ['skills', 'languages'], true)) {
            $text = implode(' · ', array_map(fn ($i) => $i['title'] . ($s['type'] === 'languages' && $i['subtitle'] ? ' (' . $i['subtitle'] . ')' : ''), $s['items']));
            return $lines + self::wrapLines($text);
        }
        foreach ($s['items'] as $i) {
            // title + subtitle, then date, org line, description, bullets, tools, link, spacing
            $lines += self::wrapLines(trim($i['title'] . ' · ' . ($i['subtitle'] ?? ''), ' ·')) + 2
                + self::wrapLines(implode(', ', array_filter([$i['org'] ?? '', $i['location'] ?? ''])))
                + self::wrapLines((string) ($i['description'] ?? ''))
                + self::wrapLines('Tools: ' . implode(', ', (array) ($i['tags'] ?? []))) * (empty($i['tags']) ? 0 : 1)
                + self::wrapLines((string) ($i['url'] ?? ''));
            foreach ((array) ($i['bullets'] ?? []) as $b) {
                $lines += self::wrapLines((string) $b);
            }
        }
        return $lines;
    }

    private static function css(array $template, array $settings, string $mode): string
    {
        $fontDir = base_path('public/assets/fonts');
        $src = fn (string $file) => $mode === 'pdf' ? 'file://' . $fontDir . '/' . $file : url('assets/fonts/' . $file);
        $faces = '';
        foreach ([['Inter', 'Inter', [400, 500, 600, 700]], ['RP Serif', 'SourceSerif4', [400, 600, 700]]] as [$family, $prefix, $weights]) {
            foreach ($weights as $w) {
                $faces .= "@font-face{font-family:'$family';font-weight:$w;font-style:normal;src:url('{$src("$prefix-$w.ttf")}') format('truetype');}\n";
            }
        }
        $base = (string) file_get_contents(base_path('resources/templates/css/base.css'));
        $tplFile = base_path('resources/templates/css/' . $template['slug'] . '.css');
        $tpl = is_file($tplFile) ? (string) file_get_contents($tplFile) : '';

        $accent = $settings['accent'];
        $vars = [
            '__ACCENT__' => $accent,
            '__ACCENT_SOFT__' => self::mix($accent, 0.9),
            '__ACCENT_MID__' => self::mix($accent, 0.75),
            '__ACCENT2__' => $template['accent2'] ?? $accent,
            '__FONT__' => $settings['font'] === 'serif' ? "'RP Serif', 'DejaVu Serif', Georgia, serif" : "'Inter', 'DejaVu Sans', Arial, sans-serif",
            '__HEADING_FONT__' => (in_array($template['slug'], ['editorial', 'executive'], true) || $template['heading_font'] === 'serif') ? "'RP Serif', 'DejaVu Serif', Georgia, serif" : ($settings['font'] === 'serif' ? "'RP Serif', Georgia, serif" : "'Inter', 'DejaVu Sans', Arial, sans-serif"),
            '__PAGE__' => $settings['page_size'] === 'Letter' ? 'letter' : 'A4',
            '__PAGE_W__' => $settings['page_size'] === 'Letter' ? '215.9mm' : '210mm',
            '__SCALE__' => ['compact' => '0.92', 'normal' => '1', 'relaxed' => '1.08'][$settings['density']],
        ];
        return $faces . strtr($base . "\n" . $tpl, $vars);
    }

    /** Mix a hex colour with white (ratio = share of white). */
    public static function mix(string $hex, float $ratio): string
    {
        $rgb = sscanf(ltrim($hex, '#'), '%02x%02x%02x');
        return sprintf('#%02x%02x%02x', ...array_map(fn ($c) => (int) round($c + (255 - $c) * $ratio), $rgb));
    }

    /** Lucide-style outline icons (MIT) for contact details and entry metadata. */
    private const ICONS = [
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'phone' => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/>',
        'pin' => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>',
        'linkedin' => '<rect x="2.5" y="2.5" width="19" height="19" rx="3"/><path d="M8 10v7M8 7v.01M12 17v-4a2 2 0 0 1 4 0v4M12 10v7"/>',
        'globe' => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/>',
        'github' => '<path d="M9 19c-4.3 1.4-4.3-2.5-6-3m12 5v-3.5c0-1 .1-1.4-.5-2 2.8-.3 5.5-1.4 5.5-6a4.6 4.6 0 0 0-1.3-3.2 4.2 4.2 0 0 0-.1-3.2s-1.1-.3-3.5 1.3a12.3 12.3 0 0 0-6.2 0C6.5 2.8 5.4 3.1 5.4 3.1a4.2 4.2 0 0 0-.1 3.2A4.6 4.6 0 0 0 4 9.5c0 4.6 2.7 5.7 5.5 6-.6.6-.6 1.2-.5 2V21"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'badge' => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
    ];

    /** An icon as an <img> data URI: Dompdf renders it, and text extraction ignores it. */
    public static function icon(string $name, string $color = '#334155'): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="' . $color . '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . (self::ICONS[$name] ?? '') . '</svg>';
        return '<img class="ico" alt="" src="data:image/svg+xml;base64,' . base64_encode($svg) . '">';
    }

    /**
     * Contact details for the header, each with the icon that suits it.
     * @return list<array{icon:string, text:string}>
     */
    public static function contactItems(array $contact): array
    {
        $out = [];
        foreach ([['email', 'mail'], ['phone', 'phone'], ['location', 'pin'], ['linkedin', 'linkedin'], ['github', 'github'], ['website', 'globe'], ['work_authorization', 'badge']] as [$k, $icon]) {
            $v = trim((string) ($contact[$k] ?? ''));
            if ($v !== '') {
                $out[] = ['icon' => $icon, 'text' => in_array($k, ['linkedin', 'github', 'website'], true) ? self::displayUrl($v) : $v];
            }
        }
        return $out;
    }

    public static function displayUrl(string $url): string
    {
        return rtrim(preg_replace('#^https?://(www\.)?#i', '', $url) ?? $url, '/');
    }
}
