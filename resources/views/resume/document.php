<?php
/**
 * Shared resume document (preview + PDF). Keep semantic order: header, then sections top to bottom.
 * Layout options come from the template metadata (Templates::find): header, icons, skills, entry, layout.
 * Must stay within Dompdf's CSS support: no flex/grid, so multi-column pieces use tables.
 */
use App\Services\ResumeRenderer as RR;

$contactItems = RR::contactItems($contact);
$contactBits = array_column($contactItems, 'text');
$onDark = $template['header'] === 'band';
$sideDark = ($template['paint']['strip']['color'] ?? '') === 'accent';
$ico = fn (string $name, bool $dark = false) => $template['icons'] ? RR::icon($name, $dark ? '#ffffff' : '#475569') : '';
// Contact icons can take the accent colour (or the template's fixed second accent).
$contactIconColor = match ($template['icon_color']) { 'accent' => $settings['accent'], 'accent2' => $template['accent2'] ?? $settings['accent'], default => null };
$icoContact = fn (string $name, bool $dark = false) => $contactIconColor && !$dark && $template['icons'] ? RR::icon($name, $contactIconColor) : $ico($name, $dark);
$skillStyle = $template['skills'];

/** 1–5 from a free-text language level ("Native", "C1", "Conversational" …); null when it cannot be told. */
$langLevel = function (string $level): ?int {
    $l = strtolower($level);
    foreach ([5 => ['native', 'bilingual', 'mother', 'c2'], 4 => ['fluent', 'professional', 'advanced', 'proficient', 'c1'], 3 => ['conversational', 'intermediate', 'good', 'b2', 'b1'], 2 => ['limited', 'elementary', 'basic', 'a2'], 1 => ['beginner', 'a1']] as $n => $words) {
        foreach ($words as $w) { if (str_contains($l, $w)) { return $n; } }
    }
    return null;
};
$dots = function (int $n) use ($settings): string {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="16" viewBox="0 0 96 16">';
    for ($i = 0; $i < 5; $i++) {
        $svg .= '<circle cx="' . (8 + $i * 20) . '" cy="8" r="7.5" fill="' . ($i < $n ? e($settings['accent']) : '#e2e4e8') . '"/>';
    }
    return '<img class="lang-dots" alt="" src="data:image/svg+xml;base64,' . base64_encode($svg . '</svg>') . '">';
};

/** Splits items into $cols columns, filling each column top to bottom. */
$columns = function (array $items, int $cols): array {
    $rows = (int) ceil(count($items) / $cols);
    $out = [];
    for ($r = 0; $r < $rows; $r++) {
        for ($c = 0; $c < $cols; $c++) {
            $out[$r][$c] = $items[$c * $rows + $r] ?? null;
        }
    }
    return $out;
};

$renderSkills = function (array $s, bool $side) use ($skillStyle, $columns, $template, $langLevel, $dots): string {
    $isLang = $s['type'] === 'languages';
    if ($isLang && !$side && $template['languages']) { // three columns: name and level, with optional dots
        $html = '<table class="grid3 lang-grid" role="presentation">';
        foreach (array_chunk($s['items'], 3) as $row) {
            $html .= '<tr>';
            foreach (array_pad($row, 3, null) as $it) {
                if (!$it) { $html .= '<td></td>'; continue; }
                $n = $template['languages'] === 'dots' ? $langLevel((string) $it['subtitle']) : null;
                $html .= $template['languages'] === 'level'
                    ? '<td><table class="lang-row" role="presentation"><tr><td class="lang-name">' . e($it['title']) . '</td><td class="lang-level">' . e($it['subtitle']) . '</td></tr></table></td>'
                    : '<td><table class="lang-row" role="presentation"><tr><td><span class="lang-name">' . e($it['title']) . '</span>' . ($it['subtitle'] ? '<br><span class="lang-level">' . e($it['subtitle']) . '</span>' : '') . '</td>'
                        . ($n ? '<td class="lang-dots-cell">' . $dots($n) . '</td>' : '') . '</tr></table></td>';
            }
            $html .= '</tr>';
        }
        return $html . '</table>';
    }
    $label = fn ($it) => $isLang ? '<strong>' . e($it['title']) . '</strong>' . ($it['subtitle'] ? ' (' . e($it['subtitle']) . ')' : '') : e($it['title']);
    $style = $side ? ($skillStyle === 'bullets' ? 'bullets' : 'line') : $skillStyle;
    if ($style === 'bullets') {
        return '<ul class="skill-list">' . implode('', array_map(fn ($it) => '<li>' . $label($it) . '</li>', $s['items'])) . '</ul>';
    }
    if ($style === 'grid2' || $style === 'grid4') {
        $cols = $style === 'grid2' ? 2 : 4;
        $html = '<table class="skill-grid skill-grid-' . $cols . '" role="presentation">';
        foreach ($columns($s['items'], $cols) as $row) {
            $html .= '<tr>' . implode('', array_map(fn ($it) => '<td>' . ($it ? ($cols === 2 ? '<span class="dot">•</span> ' : '') . $label($it) : '') . '</td>', $row)) . '</tr>';
        }
        return $html . '</table>';
    }
    if ($isLang) {
        return '<p class="skill-line">' . implode(' · ', array_map($label, $s['items'])) . '</p>';
    }
    $sep = $style === 'comma' ? ', ' : ' · ';
    $groups = [];
    foreach ($s['items'] as $it) { $groups[$it['subtitle'] ?: ''][] = $it['title']; }
    if ($side || (count($groups) === 1 && isset($groups['']))) {
        return '<p class="skill-line">' . e(implode($sep, array_merge(...array_values($groups)))) . '</p>';
    }
    $html = '';
    foreach ($groups as $cat => $names) {
        $html .= '<p class="skill-line">' . ($cat !== '' ? '<strong>' . e($cat) . ':</strong> ' : '') . e(implode(', ', $names)) . '</p>';
    }
    return $html;
};

$renderEntry = function (array $it, bool $side) use ($fmt, $template, $ico, $sideDark): string {
    $date = $it['start'] || $it['end'] || $it['current'] ? $fmt($it['start'], $it['end'], $it['current']) : ($it['date'] ? $fmt($it['date']) : '');
    $orgLine = implode(', ', array_filter([$it['org'], $it['location']]));
    $style = $side ? 'side' : $template['entry'];
    $dark = $side && $sideDark;
    $title = '<span class="entry-title">' . e($it['title']) . '</span>';
    $sub = $it['subtitle'] ? '<span class="entry-sub"> · ' . e($it['subtitle']) . '</span>' : '';
    // A long entry may break across pages (between bullets), otherwise one that doesn't fit leaves a big gap;
    // its heading still stays with the first bullet. Short entries are kept whole.
    $bullets = $it['bullets'] ?: [];
    $html = '<div class="entry entry-' . $style . (count($bullets) <= 3 ? ' entry-whole' : '') . '">' . ($style === 'timeline' ? '<span class="tl-dot"></span>' : '');
    $html .= $style === 'dated' ? '' : '<div class="entry-keep">';
    switch ($style) {
        case 'card': // Title, then Org in colour, then date and place with icons
            $html .= '<p class="eh-line">' . $title . $sub . '</p>';
            if ($it['org']) { $html .= '<p class="entry-org">' . e($it['org']) . '</p>'; }
            if ($date || $it['location']) {
                $html .= '<p class="entry-meta">' . ($date ? '<span class="meta-item">' . $ico('calendar') . ' ' . e($date) . '</span>' : '') . ($it['location'] ? '<span class="meta-item">' . $ico('pin') . ' ' . e($it['location']) . '</span>' : '') . '</p>';
            }
            break;
        case 'dated': // Date and place in a left column; title, org and details beside a timeline
            $html .= '<div class="ed-when">' . ($date ? '<p class="ed-date">' . e($date) . '</p>' : '') . ($it['location'] ? '<p class="ed-place">' . e($it['location']) . '</p>' : '') . '</div>'
                . '<div class="ed-body"><div class="entry-keep"><span class="tl-dot"></span><p class="eh-line">' . $title . $sub . '</p>' . ($it['org'] ? '<p class="entry-org">' . e($it['org']) . '</p>' : '');
            break;
        case 'stacked': // Title – subtitle | Org, then a meta line with date and place
            $html .= '<p class="eh-line">' . $title . ($it['subtitle'] ? '<span class="entry-title"> – ' . e($it['subtitle']) . '</span>' : '') . ($it['org'] ? '<span class="entry-title"> | ' . e($it['org']) . '</span>' : '') . '</p>';
            if ($date || $it['location']) {
                $html .= '<p class="entry-meta">' . ($date ? '<span class="meta-item">' . $ico('calendar') . ' ' . e($date) . '</span>' : '') . ($it['location'] ? '<span class="meta-item">' . $ico('pin') . ' ' . e($it['location']) . '</span>' : '') . '</p>';
            }
            break;
        case 'comma': // Title, Org (Place), then the dates on their own line
            $html .= '<p class="eh-line">' . $title . ($it['org'] ? '<span class="entry-org-inline">, ' . e($it['org']) . ($it['location'] ? ' (' . e($it['location']) . ')' : '') . '</span>' : '') . $sub . '</p>';
            if ($date) {
                $html .= '<p class="entry-meta">' . e($date) . '</p>';
            }
            break;
        case 'org-line': // Title (date right), then Org with place
        case 'pipe':     // Title | Org (date right)
        case 'timeline':
            $left = $style === 'pipe' ? $title . ($it['org'] ? '<span class="entry-org-inline"> | ' . e($it['org']) . '</span>' : '') . $sub : $title . $sub;
            $html .= '<table class="entry-head" role="presentation"><tr><td class="eh-main">' . $left . '</td>'
                . ($date ? '<td class="eh-date">' . ($style === 'org-line' ? $ico('calendar') . ' ' : '') . e($date) . '</td>' : '') . '</tr></table>';
            if ($style === 'org-line' && ($it['org'] || $it['location'])) {
                $html .= '<div class="entry-org">' . e($it['org']) . ($it['location'] ? ' <span class="meta-item">' . $ico('pin') . ' ' . e($it['location']) . '</span>' : '') . '</div>';
            } elseif ($style !== 'pipe' && $orgLine) {
                $html .= '<div class="entry-org">' . e($orgLine) . '</div>';
            } elseif ($style === 'pipe' && $it['location']) {
                $html .= '<div class="entry-org">' . e($it['location']) . '</div>';
            }
            break;
        default: // table: title + date right, then org line
            $html .= '<table class="entry-head" role="presentation"><tr><td class="eh-main">' . $title . $sub . '</td>' . ($date ? '<td class="eh-date">' . e($date) . '</td>' : '') . '</tr></table>';
            if ($orgLine) {
                $html .= '<div class="entry-org">' . e($orgLine) . '</div>';
            }
    }
    if ($it['description']) { $html .= '<p class="entry-desc">' . nl2br(e($it['description'])) . '</p>'; }
    $li = fn (array $bs) => implode('', array_map(fn ($b) => '<li>' . e($b) . '</li>', $bs));
    if ($bullets) { $html .= '<ul class="bullets">' . $li([$bullets[0]]) . '</ul>'; }
    $html .= '</div>'; // .entry-keep
    if (count($bullets) > 1) { $html .= '<ul class="bullets bullets-more">' . $li(array_slice($bullets, 1)) . '</ul>'; }
    if ($it['tags']) { $html .= '<p class="entry-tags"><span>Tools:</span> ' . e(implode(', ', $it['tags'])) . '</p>'; }
    if ($it['url']) { $html .= '<p class="entry-url">' . e(RR::displayUrl($it['url'])) . '</p>'; }
    return $html . ($style === 'dated' ? '</div>' : '') . '</div>';
};

$renderSection = function (array $s, bool $side = false) use ($renderSkills, $renderEntry, $template, $fmt): string {
    $html = '<section class="section section-' . e($s['type']) . '"><h2 class="section-title">' . e($s['label']) . '</h2>';
    if (!$side && in_array($s['type'], $template['grid_sections'], true)) { // short items (courses, awards) in three columns
        $html .= '<table class="grid3 item-grid" role="presentation">';
        foreach (array_chunk($s['items'], 3) as $row) {
            $html .= '<tr>' . implode('', array_map(function ($it) use ($fmt) {
                if (!$it) { return '<td></td>'; }
                $meta = implode(' · ', array_filter([$it['org'], $it['date'] ? $fmt($it['date']) : '']));
                return '<td><p class="grid-title">' . e($it['title']) . '</p>' . ($meta ? '<p class="grid-meta">' . e($meta) . '</p>' : '')
                    . ($it['url'] ? '<p class="grid-meta">' . e(RR::displayUrl($it['url'])) . '</p>' : '') . '</td>';
            }, array_pad($row, 3, null))) . '</tr>';
        }
        return $html . '</table></section>';
    }
    if ($s['type'] === 'summary') {
        $html .= '<p class="summary">' . nl2br(e($s['text'])) . '</p>';
    } elseif (in_array($s['type'], ['skills', 'languages'], true)) {
        $html .= $renderSkills($s, $side);
    } else {
        foreach ($s['items'] as $it) { $html .= $renderEntry($it, $side); }
    }
    return $html . '</section>';
};

/** Header markup for single-column and right-sidebar templates. */
$renderHeader = function () use ($template, $contact, $contactItems, $icoContact, $onDark, $headerSummary): string {
    $ico = $icoContact;
    $name = '<h1 class="name">' . e($contact['name']) . '</h1>' . ($contact['headline'] ? '<p class="headline">' . e($contact['headline']) . '</p>' : '');
    $summary = $headerSummary ? '<p class="summary header-summary">' . nl2br(e($headerSummary['text'])) . '</p>' : '';
    if ($template['header'] === 'split') {
        $right = implode('', array_map(fn ($c) => '<p class="contact-row">' . e($c['text']) . ' ' . $ico($c['icon']) . '</p>', $contactItems));
        return '<header class="header header-split"><table class="split" role="presentation"><tr><td class="split-l">' . $name . '</td><td class="split-r">' . $right . '</td></tr></table>' . $summary . '</header>';
    }
    $sep = $template['icon_color'] ? '<span class="sep">  </span>' : match ($template['header']) { 'centered' => '<span class="sep">  •  </span>', 'band' => '<span class="sep">    </span>', default => '<span class="sep"> | </span>' };
    $withIcons = $template['icons'] && $template['header'] !== 'centered';
    $bits = implode($sep, array_map(fn ($c) => '<span class="contact-item">' . ($withIcons ? $ico($c['icon'], $onDark) . ' ' : '') . e($c['text']) . '</span>', $contactItems));
    $contactHtml = $contactItems ? ($template['header'] === 'bar' ? '<p class="contact contact-bar">' . $bits . '</p>' : '<p class="contact">' . $bits . '</p>') : '';
    return '<header class="header header-' . e($template['header']) . '">' . $name . $contactHtml . '</header>' . $summary;
};
?><!DOCTYPE html>
<html lang="<?= e(substr($settings['spelling'], 0, 2)) ?>">
<head>
<meta charset="UTF-8">
<title><?= e($contact['name'] ?: 'Resume') ?></title>
<style><?= $css ?></style>
</head>
<body class="tpl-<?= e($template['slug']) ?> mode-<?= e($mode) ?>">
<div class="page">
<?php if ($template['layout'] === 'sidebar'): ?>
    <div class="side-bg"></div>
    <aside class="side">
        <h1 class="name"><?= e($contact['name']) ?></h1>
        <?php if ($contact['headline']): ?><p class="headline"><?= e($contact['headline']) ?></p><?php endif ?>
        <?php if ($contactItems): ?>
        <div class="side-contact">
            <?php if ($template['icons']): ?><h2 class="section-title">Contact</h2><?php endif ?>
            <?php foreach ($contactItems as $c): ?><p><?= $template['icons'] ? $ico($c['icon'], $sideDark) . ' ' : '' ?><?= e($c['text']) ?></p><?php endforeach ?>
        </div>
        <?php endif ?>
        <?php foreach ($sideSections as $s) { echo $renderSection($s, true); } ?>
    </aside>
    <main class="main">
        <?php foreach ($mainSections as $s) { echo $renderSection($s); } ?>
    </main>
<?php elseif ($template['layout'] === 'sidebar-right'): ?>
    <?= $renderHeader() ?>
    <div class="cols">
        <?php if ($sideSections): /* Dompdf positions the panel correctly only when it comes first. */ ?>
        <aside class="side side-right">
            <?php foreach ($sideSections as $s) { echo $renderSection($s, true); } ?>
        </aside>
        <?php endif ?>
        <main class="main">
            <?php foreach ($mainSections as $s) { echo $renderSection($s); } ?>
        </main>
    </div>
<?php else: ?>
    <?= $renderHeader() ?>
    <?php foreach ($mainSections as $s) { echo $renderSection($s); } ?>
<?php endif ?>
</div>
</body>
</html>
