<?php

declare(strict_types=1);

namespace App\Services\Docx;

use App\Services\ResumeRenderer;
use App\Services\Templates;

/**
 * Builds the Word version of a resume with the same template design as the PDF: header style,
 * colours, headings, entry layout, columns, icons and page backgrounds (see Theme for the values).
 * Mirrors resources/views/resume/document.php; text stays real text in reading order within each column.
 */
final class Renderer
{
    private const BULLETS = 1;
    private const SKILL_LIST = 2;

    private Package $pkg;
    private array $t;
    private array $tpl;
    private array $settings;
    private bool $images;
    private ?array $masks = null;

    private function __construct(private array $content)
    {
        $this->settings = $content['settings'];
        $this->tpl = Templates::find($this->settings['template']) ?? Templates::find('meridian');
        $this->t = Theme::for($this->tpl, $this->settings);
        $this->images = Png::available();
    }

    public static function render(array $content): string
    {
        return (new self($content))->build();
    }

    private function build(): string
    {
        $t = $this->t;
        $letter = $this->settings['page_size'] === 'Letter';
        $pageW = $letter ? 612.0 : 595.28;
        $pageH = $letter ? 792.0 : 841.89;
        $m = array_map([Wml::class, 'mm'], $t['margins']);
        $band = !empty($t['header']['band']);
        if ($band) {
            $m[0] = 0; // the band starts at the top edge; later pages get their top margin from a header
        }
        $this->pkg = new Package($pageW, $pageH, $m, $t['font'], $t['size'], $this->hex($t['color']),
            $t['size'] * $t['lineHeight'], array_values(array_unique([$t['font'], $t['headingFont']])));

        [$main, $side, $headerSummary] = ResumeRenderer::partition($this->content, $this->tpl);
        $contentW = $pageW - $m[1] - $m[3];
        $layout = $this->tpl['layout'];
        $body = '';

        if ($layout === 'sidebar') {
            $sw = Wml::mm($t['side']['width']);
            $padL = Wml::mm($t['side']['padL'] ?? 0);
            $padR = Wml::mm($t['side']['padR'] ?? 0);
            $gap = Wml::mm($t['side']['gap'] ?? 0);
            $sideXml = $this->sidebarHead($sw - $padL - $padR);
            foreach ($side as $s) {
                $sideXml .= $this->section($s, $sw - $padL - $padR, true, false);
            }
            $mainXml = '';
            foreach ($main as $i => $s) {
                $mainXml .= $this->section($s, $contentW - $sw - $gap, false, $i === 0);
            }
            $body .= Wml::table([[['xml' => self::loose($sideXml), 'pad' => [0, $padR, 0, $padL]], ['xml' => self::loose($mainXml), 'pad' => [0, 0, 0, $gap]]]], [$sw, $contentW - $sw]);
        } else {
            $body .= $this->header($contentW, $pageW, $m);
            if ($headerSummary) {
                $body .= $this->headerSummary($headerSummary);
            }
            if ($layout === 'sidebar-right' && $side) {
                $sw = Wml::mm($t['side']['width']);
                $gap = Wml::mm($t['side']['gap']);
                $mainXml = $sideXml = '';
                foreach ($main as $i => $s) {
                    $mainXml .= $this->section($s, $contentW - $sw, false, $i === 0);
                }
                foreach ($side as $i => $s) {
                    $sideXml .= $this->section($s, $sw - $gap, true, $i === 0);
                }
                $body .= Wml::p('', ['exact' => 1, 'after' => $layout === 'sidebar-right' ? 9 : 0])
                    . Wml::table([[['xml' => self::loose($mainXml)], ['xml' => self::loose($sideXml), 'pad' => [0, 0, 0, $gap]]]], [$contentW - $sw, $sw]);
            } else {
                foreach (array_merge($main, $side) as $i => $s) {
                    $body .= $this->section($s, $contentW, false, false, $i === 0);
                }
            }
        }

        $this->paint($pageW, $pageH, $m, $band);
        $c = $this->content['contact'];
        return $this->pkg->build($body, ($c['name'] ?: 'Resume') . ' — Resume', app_name(), [
            self::BULLETS => ['indent' => $t['bullets']['indent'], 'hanging' => $t['bullets']['hanging'], 'char' => '•', 'color' => null],
            self::SKILL_LIST => ['indent' => 12, 'hanging' => 9, 'char' => '•', 'color' => null],
        ]);
    }

    /* ---------- header ---------- */

    private function header(float $w, float $pageW, array $m): string
    {
        $t = $this->t;
        $h = $t['header'];
        $c = $this->content['contact'];
        if (!empty($h['band'])) {
            $inner = $this->nameBlock('left', []) . $this->contactBlock('left', [], $pageW - Wml::mm(32));
            return Wml::table([[['xml' => $inner, 'fill' => $this->hex($this->settings['accent']), 'pad' => [Wml::mm(11), Wml::mm(16), Wml::mm(9), Wml::mm(16)]]]], [$pageW], ['indent' => -$m[3]])
                . Wml::p('', ['exact' => 1, 'after' => $h['after']]);
        }
        if (!empty($h['split'])) {
            $rw = $w * .38;
            $right = '';
            foreach (ResumeRenderer::contactItems($c) as $item) {
                $right .= Wml::p([$this->run($this->nbsp($item['text']), $t['contact']), $this->tpl['icons'] ? $this->run(' ', $t['contact']) . $this->icon($item['icon'], $t['contact']['iconColor']) : ''],
                    ['align' => 'right', 'after' => 4, 'exact' => $t['contact']['size'] * 1.42]);
            }
            return Wml::table([[['xml' => $this->nameBlock('left', [])], ['xml' => $right, 'pad' => [6, 0, 0, 0]]]], [$w - $rw, $rw]);
        }
        $align = $h['align'];
        $p = [];
        if ($h['border']) {
            [$bw, $bc, $pad] = $h['border'];
            if ($h['borderSide'] === 'left') {
                $p = ['border' => ['left' => [$bw, $this->hex($bc), $pad]], 'left' => $pad + $bw];
            } else {
                $p = ['border' => ['bottom' => [$bw, $this->hex($bc), $pad]]];
            }
        }
        $avail = $w - ($p['left'] ?? 0) - (!empty($t['contact']['bar']) ? 12 : 0);
        $xml = $this->nameBlock($align, $p) . $this->contactBlock($align, $p, $avail);
        return $xml . Wml::p('', ['exact' => 1, 'after' => max(0, $h['after'] - 1)]);
    }

    /** Name and headline paragraphs. */
    private function nameBlock(string $align, array $p, ?array $name = null, ?array $headline = null): string
    {
        $t = $this->t;
        $c = $this->content['contact'];
        $name ??= $t['name'];
        $headline ??= $t['headline'];
        $xml = Wml::p($this->run($c['name'], $name + ['heading' => $name['heading'] ?? true]), $p + ['align' => $name['align'] ?? $align, 'exact' => $name['size'] * 1.22]);
        if ($c['headline']) {
            $xml .= Wml::p($this->run($c['headline'], $headline), $p + ['align' => $headline['align'] ?? $align, 'before' => $headline['before'] ?? 2,
                'after' => $headline['after'] ?? 0, 'exact' => $headline['size'] * 1.3]);
        }
        return $xml;
    }

    /**
     * The contact line(s) under the name. Lines are broken here, between items, using the font's real
     * widths: Word would otherwise happily break between an icon and its text.
     */
    private function contactBlock(string $align, array $p, float $avail): string
    {
        $t = $this->t;
        $cs = $t['contact'];
        $items = ResumeRenderer::contactItems($this->content['contact']);
        if (!$items) {
            return '';
        }
        $withIcons = $this->tpl['icons'] && $this->tpl['header'] !== 'centered';
        $measure = fn (string $s) => FontMetrics::width($s, $t['font'], !empty($cs['bold']), $cs['size']);
        $sepW = $measure($cs['sep']);
        $avail *= 0.97; // room for rounding and Word's own spacing
        $runs = [];
        $x = 0.0;
        foreach ($items as $i => $item) {
            $text = $this->nbsp($item['text']);
            $w = $measure($text) + ($withIcons ? 8.6 + $measure("\u{00A0}") : 0);
            if ($i > 0) {
                if ($x + $sepW + $w > $avail) {
                    $runs[] = $this->run("\n", $cs);
                    $x = 0.0;
                } else {
                    $runs[] = $this->run($cs['sep'], ['color' => $cs['sepColor']] + $cs);
                    $x += $sepW;
                }
            }
            if ($withIcons) {
                $runs[] = $this->icon($item['icon'], $cs['iconColor']) . $this->run("\u{00A0}", $cs);
            }
            $runs[] = $this->run($text, $cs);
            $x += $w;
        }
        $o = $p + ['align' => $align, 'before' => $cs['before'], 'exact' => $cs['size'] * 1.6];
        if (!empty($cs['bar'])) {
            $bar = $this->hex($cs['bar']);
            $o['shading'] = $bar;
            $o['border'] = ['top' => [0.5, $bar, 3], 'bottom' => [0.5, $bar, 3], 'left' => [0.5, $bar, 6], 'right' => [0.5, $bar, 6]];
            $o['left'] = 6;
            $o['right'] = 6;
            $o['before'] = $cs['before'] + 3;
        }
        return Wml::p($runs, $o);
    }

    private function headerSummary(array $s): string
    {
        $xml = '';
        foreach (preg_split('/\R/u', trim($s['text'])) ?: [] as $i => $line) {
            $xml .= Wml::p($this->run($line, ['size' => 9.8, 'color' => '1f2937']), ['before' => $i === 0 ? 12 : 0, 'right' => Wml::mm(22), 'exact' => 9.8 * 1.42]);
        }
        return $xml;
    }

    /** Sidebar templates: name, headline and contact details at the top of the side column. */
    private function sidebarHead(float $w): string
    {
        $t = $this->t;
        $sd = $t['side'];
        $name = array_replace($t['name'], $sd['name'] ?? []);
        $headline = array_replace($t['headline'], $sd['headline'] ?? []);
        $xml = $this->nameBlock('left', [], $name, $headline);
        $items = ResumeRenderer::contactItems($this->content['contact']);
        if ($items) {
            $color = $sd['contactColor'] ?? '334155';
            $size = $sd['contactSize'] ?? 8.4;
            if ($this->tpl['icons']) {
                $xml .= $this->heading('Contact', true, false);
            } else {
                $xml .= Wml::p('', ['exact' => 1, 'after' => 4]);
            }
            foreach ($items as $item) {
                $xml .= Wml::p([$this->tpl['icons'] ? $this->icon($item['icon'], $color) . $this->run("\u{00A0}", ['size' => $size]) : '', $this->run($item['text'], ['size' => $size, 'color' => $color])],
                    ['after' => $this->tpl['icons'] ? 4 : 2, 'exact' => $size * 1.42]);
            }
        }
        return $xml;
    }

    /* ---------- sections ---------- */

    private function section(array $s, float $w, bool $side, bool $firstInColumn, bool $firstAfterHeader = false): string
    {
        $xml = $this->heading($s['label'], $side, $firstInColumn, $firstAfterHeader);
        if ($s['type'] === 'summary') {
            foreach (preg_split('/\R/u', trim($s['text'])) ?: [] as $line) {
                $xml .= Wml::p($this->run($line, ['color' => $this->textColor($side, $this->t['summary']['color'])]), []);
            }
            return $xml;
        }
        if (!$side && in_array($s['type'], $this->tpl['grid_sections'], true)) {
            return $xml . $this->itemGrid($s['items'], $w);
        }
        if ($s['type'] === 'languages' && !$side && $this->tpl['languages']) {
            return $xml . $this->languageGrid($s['items'], $w);
        }
        if (in_array($s['type'], ['skills', 'languages'], true)) {
            return $xml . $this->skills($s, $w, $side);
        }
        $style = $side ? 'side' : $this->tpl['entry'];
        if ($style === 'dated') {
            return $xml . $this->datedEntries($s['items'], $w);
        }
        foreach ($s['items'] as $i => $it) {
            $xml .= $this->entry($it, $style, $w, $i === 0, $side);
        }
        return $xml;
    }

    private function heading(string $label, bool $side, bool $firstInColumn, bool $firstAfterHeader = false): string
    {
        $t = $this->t;
        $hs = $t['heading'];
        if ($side && !empty($t['side']['heading'])) {
            $hs = array_replace($hs, $t['side']['heading']);
        }
        $before = $firstInColumn ? 0 : ($side && isset($t['side']['sectionBefore']) ? $t['side']['sectionBefore'] : $t['section']['before']);
        $o = ['before' => $before, 'after' => $hs['after'], 'keepNext' => true, 'align' => $hs['align'], 'exact' => $hs['size'] * 1.35];
        $border = [];
        if ($hs['border']) {
            [$bw, $bc, $pad] = $hs['border'];
            $border['bottom'] = [$bw, $this->hex($bc), $pad, $hs['border'][3] ?? 'single'];
        }
        if (!$side && !$firstAfterHeader && !$firstInColumn && $t['section']['rule']) {
            [$bw, $bc, $pad] = $t['section']['rule'];
            $border['top'] = [$bw, $this->hex($bc), $pad];
        }
        if ($border) {
            $o['border'] = $border;
        }
        if ($hs['shading']) {
            $o['shading'] = $this->hex($hs['shading']);
            $o['border'] = ['top' => [0.5, $this->hex($hs['shading']), 3], 'bottom' => [0.5, $this->hex($hs['shading']), 3]];
            $o['left'] = $o['right'] = 0;
            $o['exact'] = $hs['size'] * 1.4;
            $label = '  ' . $label;
        }
        return Wml::p($this->run($label, $hs), $o);
    }

    private function skills(array $s, float $w, bool $side): string
    {
        $t = $this->t;
        $isLang = $s['type'] === 'languages';
        $sd = $t['side'] ?? [];
        $size = $side ? ($sd['skillSize'] ?? null) : $t['skill']['size'];
        $color = $this->textColor($side, $t['skill']['color']);
        $base = array_filter(['size' => $size, 'color' => $color]);
        $labelRuns = function (array $it) use ($isLang, $base): array {
            if (!$isLang) {
                return [$this->run($it['title'], $base)];
            }
            return [$this->run($it['title'], $base + ['bold' => true]), $it['subtitle'] ? $this->run(' (' . $it['subtitle'] . ')', $base) : ''];
        };
        $style = $side ? ($this->tpl['skills'] === 'bullets' ? 'bullets' : 'line') : $this->tpl['skills'];
        if ($side && !empty($sd['plainSkills'])) {
            return implode('', array_map(fn ($it) => Wml::p($this->run($it['title'] . ($isLang && $it['subtitle'] ? ' (' . $it['subtitle'] . ')' : ''), ['size' => 9, 'bold' => true, 'color' => $color]), ['after' => 3]), $s['items']));
        }
        if ($style === 'bullets') {
            return implode('', array_map(fn ($it) => Wml::p($labelRuns($it), ['num' => [self::SKILL_LIST, 0], 'after' => 2]), $s['items']));
        }
        if ($style === 'grid2' || $style === 'grid4') {
            $cols = $style === 'grid2' ? 2 : 4;
            $rowsN = (int) ceil(count($s['items']) / $cols);
            $rows = [];
            for ($r = 0; $r < $rowsN; $r++) {
                $row = [];
                for ($c = 0; $c < $cols; $c++) {
                    $it = $s['items'][$c * $rowsN + $r] ?? null;
                    $row[] = ['xml' => $it ? Wml::p(array_merge($cols === 2 ? [$this->run('•  ', $base)] : [], $labelRuns($it)), ['after' => 2.5]) : '', 'pad' => [0, 6, 0, 0]];
                }
                $rows[] = $row;
            }
            return Wml::table($rows, array_fill(0, $cols, $w / $cols));
        }
        if ($isLang) {
            $runs = [];
            foreach ($s['items'] as $i => $it) {
                if ($i > 0) {
                    $runs[] = $this->run(' · ', $base);
                }
                array_push($runs, ...$labelRuns($it));
            }
            return Wml::p($runs, []);
        }
        $sep = $style === 'comma' ? ', ' : ' · ';
        $groups = [];
        foreach ($s['items'] as $it) {
            $groups[$it['subtitle'] ?: ''][] = $it['title'];
        }
        if ($side || (count($groups) === 1 && isset($groups['']))) {
            return Wml::p($this->run(implode($sep, array_merge(...array_values($groups))), $base), ['after' => $t['skill']['after']]);
        }
        $xml = '';
        foreach ($groups as $cat => $names) {
            $xml .= Wml::p([$cat !== '' ? $this->run($cat . ': ', $base + ['bold' => true, 'color' => $t['skill']['catColor']]) : '', $this->run(implode(', ', $names), $base)], ['after' => $t['skill']['after']]);
        }
        return $xml;
    }

    /** Short items (courses, awards) in three columns. */
    private function itemGrid(array $items, float $w): string
    {
        $g = $this->t['grid'];
        $rows = [];
        foreach (array_chunk($items, 3) as $chunk) {
            $row = [];
            foreach (array_pad($chunk, 3, null) as $it) {
                if (!$it) {
                    $row[] = ['xml' => ''];
                    continue;
                }
                $meta = implode(' · ', array_filter([$it['org'], $it['date'] ? fmt_month($it['date'], $this->settings['date_format']) : '']));
                $xml = Wml::p($this->run($it['title'], $g['title']), ['exact' => $g['title']['size'] * 1.3]);
                if ($meta) {
                    $xml .= Wml::p($this->run($meta, $g['meta']), ['before' => 2]);
                }
                if ($it['url']) {
                    $xml .= Wml::p($this->run(ResumeRenderer::displayUrl($it['url']), $g['meta']), []);
                }
                $row[] = ['xml' => $xml, 'pad' => [0, 12, 7, 0]];
            }
            $rows[] = $row;
        }
        return Wml::table($rows, [$w / 3, $w / 3, $w / 3], ['cantSplit' => true]);
    }

    private function languageGrid(array $items, float $w): string
    {
        $l = $this->t['lang'];
        $dots = $this->tpl['languages'] === 'dots';
        $rows = [];
        foreach (array_chunk($items, 3) as $chunk) {
            $row = [];
            foreach (array_pad($chunk, 3, null) as $it) {
                if (!$it) {
                    $row[] = ['xml' => ''];
                    continue;
                }
                $cw = $w / 3 - 12;
                if ($dots) {
                    $n = self::langLevel((string) $it['subtitle']);
                    $left = Wml::p($this->run($it['title'], $l['name']), []) . ($it['subtitle'] ? Wml::p($this->run($it['subtitle'], $l['level']), []) : '');
                    $right = $n && $this->images ? Wml::p($this->dots($n), ['align' => 'right']) : '';
                    $inner = Wml::table([[['xml' => $left, 'valign' => 'center'], ['xml' => $right, 'valign' => 'center']]], [$cw - 62, 62]);
                } else {
                    $inner = Wml::p([$this->run($it['title'], $l['name']), $this->run("\t" . $it['subtitle'], $l['level'])], ['tabs' => [[$cw, 'right']]]);
                }
                $row[] = ['xml' => $inner, 'pad' => [0, 12, 7, 0]];
            }
            $rows[] = $row;
        }
        return Wml::table($rows, [$w / 3, $w / 3, $w / 3], ['cantSplit' => true]);
    }

    /* ---------- entries ---------- */

    private function entry(array $it, string $style, float $w, bool $first, bool $side): string
    {
        $t = $this->t;
        $date = $this->dateText($it);
        $tc = fn (array $st) => $side && !empty($t['side']['dark']) ? array_replace($st, ['color' => $t['side']['text']]) : $st;
        $title = $tc($t['title']);
        if ($side && !empty($t['side']['titleSize'])) {
            $title['size'] = $t['side']['titleSize'];
        }
        $sub = $tc($t['sub'] + ['size' => null]);
        $org = $tc($t['org']);
        $orgInline = $tc($t['orgInline']);
        $dateSt = $tc($t['date']);
        $meta = $tc($t['meta']);
        $tab = [[$w, 'right']];

        // Paragraph options for this entry: the first gets the gap above it; timeline entries share a left rule.
        $base = [];
        if ($style === 'timeline') {
            // The line is drawn at (first-line start − space): x = 4pt for every paragraph of the entry.
            $base = ['border' => ['left' => [0.75, '9ca3af', 11]], 'left' => 15];
            $tab = [[$w - 15, 'right']];
        }
        $paras = [];
        $add = function (array $runs, array $o = []) use (&$paras, $base, $t) {
            if (isset($o['num'], $base['left'])) {
                // A paragraph indent replaces the list's own indent, so add them up.
                $o += ['left' => $base['left'] + $t['bullets']['indent'], 'hanging' => $t['bullets']['hanging']];
                if (isset($base['border']['left'])) {
                    $b = $base['border']['left'];
                    $b[2] += $t['bullets']['indent'] - $t['bullets']['hanging'];
                    $o['border'] = ['left' => $b];
                }
            }
            $paras[] = [$runs, $o + $base];
        };
        $subRun = $it['subtitle'] ? $this->run(' · ' . $it['subtitle'], $sub) : '';

        switch ($style) {
            case 'card':
                $add([$this->run($it['title'], $title), $subRun], ['keepNext' => true]);
                if ($it['org']) {
                    $add([$this->run($it['org'], $org)], ['keepNext' => true, 'before' => 1]);
                }
                if ($date || $it['location']) {
                    $add($this->metaRuns($date, $it['location'], $meta), ['keepNext' => true, 'before' => 2]);
                }
                break;
            case 'stacked':
                $add([$this->run($it['title'] . ($it['subtitle'] ? ' – ' . $it['subtitle'] : '') . ($it['org'] ? ' | ' . $it['org'] : ''), $title)], ['keepNext' => true]);
                if ($date || $it['location']) {
                    $add($this->metaRuns($date, $it['location'], $meta), ['keepNext' => true, 'before' => 2]);
                }
                break;
            case 'comma':
                $add([$this->run($it['title'], $title), $it['org'] ? $this->run(', ' . $it['org'] . ($it['location'] ? ' (' . $it['location'] . ')' : ''), $orgInline + ['size' => $title['size']]) : '', $subRun], ['keepNext' => true]);
                if ($date) {
                    $add([$this->run($date, $meta)], ['keepNext' => true, 'before' => 2]);
                }
                break;
            case 'side':
                $add([$this->run($it['title'], $title), $subRun], ['keepNext' => true]);
                if ($date) {
                    $add([$this->run($date, $dateSt)], ['keepNext' => true]);
                }
                if ($orgLine = implode(', ', array_filter([$it['org'], $it['location']]))) {
                    $add([$this->run($orgLine, $org)], ['keepNext' => (bool) $it['bullets']]);
                }
                break;
            default: // table, org-line, pipe, timeline
                $left = [$this->run($it['title'], $title)];
                if ($style === 'timeline' && $this->images) {
                    // The hollow marker sits on the line, hanging out of the text column like the PDF's.
                    $ring = Wml::floatingImage($this->pkg->image(Png::ring('4b5563', 'ffffff')), $this->pkg->nextId(), 4 - 3.75, ($title['size'] * $t['lineHeight'] - 7.5) / 2, 7.5, 7.5);
                    array_unshift($left, $ring);
                }
                if ($style === 'pipe' && $it['org']) {
                    $left[] = $this->run(' | ' . $it['org'], $orgInline + ['size' => $title['size']]);
                }
                $left[] = $subRun;
                $dateRuns = $date ? [$this->run("\t", $dateSt), $style === 'org-line' ? $this->icon('calendar', $dateSt['color']) . $this->run(' ', $dateSt) : '', $this->run($date, $dateSt)] : [];
                $add(array_merge($left, $dateRuns), ['keepNext' => true, 'tabs' => $tab]);
                if ($style === 'org-line' && ($it['org'] || $it['location'])) {
                    $add([$this->run($it['org'], $org), $it['location'] ? $this->run('  ', $org) . $this->icon('pin', $org['color']) . $this->run(' ' . $it['location'], $org) : ''], ['keepNext' => true]);
                } elseif ($style === 'pipe') {
                    if ($it['location']) {
                        $add([$this->run($it['location'], $org)], ['keepNext' => true]);
                    }
                } elseif ($orgLine = implode(', ', array_filter([$it['org'], $it['location']]))) {
                    $add([$this->run($orgLine, $org)], ['keepNext' => true]);
                }
        }
        $this->details($it, $add, $side);

        // Spacing and separators between entries.
        $gap = $side ? 5 : $t['entryGap'];
        if (!$first) {
            $paras[0][1]['before'] = ($paras[0][1]['before'] ?? 0) + $gap;
            if ($style === 'card') {
                $paras[0][1]['border'] = ['top' => [0.75, $this->hex($t['cardRule']), $gap, 'dashed']];
            }
        }
        $last = count($paras) - 1;
        $paras[$last][1]['keepNext'] = false;
        return implode('', array_map(fn ($p) => Wml::p($p[0], $p[1]), $paras));
    }

    /** Description, bullets, tools and link, shared by every entry style. */
    private function details(array $it, callable $add, bool $side): void
    {
        $t = $this->t;
        $dark = $side && !empty($t['side']['dark']);
        if ($it['description']) {
            foreach (preg_split('/\R/u', trim($it['description'])) ?: [] as $i => $line) {
                $add([$this->run($line, ['color' => $dark ? $t['side']['text'] : $t['desc']['color']])], ['before' => $i === 0 ? 2 : 0]);
            }
        }
        foreach ($it['bullets'] as $i => $b) {
            $add([$this->run($b, array_filter(['color' => $dark ? $t['side']['text'] : $t['bullets']['color']]))],
                ['num' => [self::BULLETS, 0], 'before' => $i === 0 ? 3 : 0, 'after' => $t['bullets']['after']]);
        }
        if ($it['tags']) {
            $add([$this->run('Tools: ', ['size' => $t['tags']['size'], 'color' => $t['tags']['labelColor'], 'bold' => true]), $this->run(implode(', ', $it['tags']), ['size' => $t['tags']['size'], 'color' => $t['tags']['color']])], ['before' => 2]);
        }
        if ($it['url']) {
            $add([$this->run(ResumeRenderer::displayUrl($it['url']), ['size' => $t['tags']['size'], 'color' => $t['tags']['color']])], ['before' => 2]);
        }
    }

    /** Atlas: dates and places in a left column, a timeline with a dot per entry, details on the right. */
    private function datedEntries(array $items, float $w): string
    {
        $t = $this->t;
        $c1 = Wml::mm(44);
        $c2 = Wml::mm(8);
        $c3 = $w - $c1 - $c2;
        $line = [0.75, $this->hex($t['timeline']['line']), 0];
        $rows = [];
        foreach ($items as $it) {
            $date = $this->dateText($it);
            $when = ($date ? Wml::p($this->run($date, $t['date']), []) : '') . ($it['location'] ? Wml::p($this->run($it['location'], $t['meta']), ['before' => 3]) : '');
            $dot = $this->images ? Wml::p(Wml::image($this->pkg->image(Png::dots([$this->hex($t['timeline']['dot'])], 24, 0)), $this->pkg->nextId(), 6, 6, -0.5), ['align' => 'right', 'exact' => 13]) : '';
            $paras = [];
            $add = function (array $runs, array $o = []) use (&$paras) {
                $paras[] = [$runs, $o];
            };
            $add([$this->run($it['title'], $t['title']), $it['subtitle'] ? $this->run(' · ' . $it['subtitle'], $t['sub']) : ''], ['keepNext' => true]);
            if ($it['org']) {
                $add([$this->run($it['org'], $t['org'])], ['before' => 1]);
            }
            $this->details($it, $add, false);
            $content = self::loose(implode('', array_map(fn ($p) => Wml::p($p[0], $p[1]), $paras)));
            $rows[] = [['xml' => $when], ['xml' => $dot, 'border' => ['right' => $line]], ['xml' => $content, 'pad' => [0, 0, 7 * $t['scale'], Wml::mm(7)]]];
        }
        return Wml::table($rows, [$c1, $c2, $c3]);
    }

    /* ---------- painting ---------- */

    /** Backgrounds that repeat on every page live in the page header, like the PDF's page painter. */
    private function paint(float $pageW, float $pageH, array $m, bool $band): void
    {
        $t = $this->t;
        $tiny = ['exact' => 1, 'rPr' => ['size' => 1]];
        if ($band) {
            $this->pkg->setHeader('first', Wml::p('', $tiny));
            $this->pkg->setHeader('default', Wml::p('', $tiny + ['before' => Wml::mm($t['margins'][0])]));
            return;
        }
        if (!$t['paint'] || !$this->images) {
            return;
        }
        if (isset($t['paint']['strip'])) {
            [$wmm, $color] = $t['paint']['strip'];
            $img = Wml::backgroundImage($this->pkg->image(Png::solid($this->hex($color))), $this->pkg->nextId(), 0, 0, Wml::mm($wmm), $pageH);
        } else {
            [$top, $bottom] = $t['paint']['gradient'];
            $img = Wml::backgroundImage($this->pkg->image(Png::verticalGradient($top, $bottom)), $this->pkg->nextId(), 0, 0, $pageW, $pageH);
        }
        $this->pkg->setHeader('default', Wml::p($img, $tiny));
    }

    /* ---------- small helpers ---------- */

    /** A text run from a theme style (size, colour, bold, italic, caps, letter spacing in em, heading font). */
    private function run(string $text, array $st): string
    {
        $f = [];
        if (!empty($st['size'])) {
            $f['size'] = $st['size'];
        }
        foreach (['color', 'bold', 'italic', 'caps'] as $k) {
            if (array_key_exists($k, $st) && $st[$k] !== null) {
                $f[$k] = $k === 'color' ? $this->hex((string) $st[$k]) : $st[$k];
            }
        }
        if (!empty($st['spacing'])) {
            $f['spacing'] = $st['spacing'] * ($st['size'] ?? $this->t['size']);
        }
        if (!empty($st['heading'])) {
            $f['font'] = $this->t['headingFont'];
        }
        return Wml::run($text, $f);
    }

    private function metaRuns(string $date, string $location, array $meta): array
    {
        $runs = [];
        if ($date) {
            $runs[] = $this->icon('calendar', $meta['color']) . $this->run(($this->tpl['icons'] ? ' ' : '') . $this->nbsp($date), $meta);
        }
        if ($location) {
            $runs[] = $this->run($date ? '      ' : '', $meta) . $this->icon('pin', $meta['color']) . $this->run(($this->tpl['icons'] ? ' ' : '') . $location, $meta);
        }
        return $runs;
    }

    /** A small coloured icon, if the template uses icons. */
    private function icon(string $name, string $color): string
    {
        if (!$this->tpl['icons'] || !$this->images) {
            return '';
        }
        $this->masks ??= json_decode((string) file_get_contents(base_path('resources/docx/icon-masks.json')), true);
        $mask = base64_decode($this->masks['masks'][$name] ?? '', true);
        if (!$mask) {
            return '';
        }
        $png = Png::fromMask($mask, (int) $this->masks['size'], $this->hex($color));
        return Wml::image($this->pkg->image($png), $this->pkg->nextId(), 8.6, 8.6, -1.2);
    }

    private function dots(int $n): string
    {
        $colors = [];
        for ($i = 0; $i < 5; $i++) {
            $colors[] = $i < $n ? $this->hex($this->settings['accent']) : 'e2e4e8';
        }
        return Wml::image($this->pkg->image(Png::dots($colors)), $this->pkg->nextId(), 60, 10, -1);
    }

    /** Same mapping as the PDF template: "Native" 5 … "Beginner" 1; null when the level is not recognised. */
    public static function langLevel(string $level): ?int
    {
        $l = strtolower($level);
        foreach ([5 => ['native', 'bilingual', 'mother', 'c2'], 4 => ['fluent', 'professional', 'advanced', 'proficient', 'c1'], 3 => ['conversational', 'intermediate', 'good', 'b2', 'b1'], 2 => ['limited', 'elementary', 'basic', 'a2'], 1 => ['beginner', 'a1']] as $n => $words) {
            foreach ($words as $w) {
                if (str_contains($l, $w)) {
                    return $n;
                }
            }
        }
        return null;
    }

    private function dateText(array $it): string
    {
        $f = $this->settings['date_format'];
        if ($it['start'] || $it['end'] || $it['current']) {
            return fmt_date_range($it['start'], $it['end'], $it['current'], $f);
        }
        return $it['date'] ? fmt_month($it['date'], $f) : '';
    }

    private function textColor(bool $side, ?string $color): ?string
    {
        return $side && !empty($this->t['side']['dark']) ? $this->t['side']['text'] : $color;
    }

    /**
     * Inside a table cell "keep with next" applies to the whole row: Word and LibreOffice would push a
     * one-row column layout to the next page. Cells therefore flow freely.
     */
    private static function loose(string $xml): string
    {
        return str_replace('<w:keepNext/>', '', $xml);
    }

    private function nbsp(string $s): string
    {
        return str_replace(' ', "\u{00A0}", $s);
    }

    private function hex(string $c): string
    {
        return ltrim($c, '#');
    }
}
