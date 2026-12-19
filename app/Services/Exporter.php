<?php

declare(strict_types=1);

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Tab;

/**
 * DOCX, PDF and plain-text exporters over the same content model (spec §11.4).
 * PDFs are real text generated from HTML — never a screenshot.
 */
final class Exporter
{
    public static function pdf(array $content): string
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot([base_path('public/assets/fonts'), base_path('resources')]);
        $options->setFontCache(storage_path('cache'));
        $options->setTempDir(storage_path('cache'));
        $options->setDefaultFont('DejaVu Sans');
        $options->setDpi(96);

        $dompdf = new Dompdf($options);
        $content = ResumeBuilder::sanitize($content);
        if ($painter = self::pagePainter(Templates::find($content['settings']['template']) ?? [], $content['settings']['accent'])) {
            $dompdf->setCallbacks([['event' => 'begin_page_render', 'f' => $painter]]);
        }
        $dompdf->loadHtml(ResumeRenderer::html($content, 'pdf'), 'UTF-8');
        $dompdf->setPaper($content['settings']['page_size'] === 'Letter' ? 'letter' : 'A4');
        $dompdf->addInfo('Title', ($content['contact']['name'] ?? 'Resume') . ' — Resume');
        $dompdf->addInfo('Creator', app_name());
        $dompdf->render();
        return (string) $dompdf->output();
    }

    /**
     * Backgrounds that must repeat on every PDF page (a CSS position:fixed box only reliably appears on page 1
     * in Dompdf). Painted at the start of each page, beneath the content.
     */
    private static function pagePainter(array $template, string $accent): ?\Closure
    {
        $paint = $template['paint'] ?? [];
        $rgb = fn (string $hex) => array_map(fn ($c) => $c / 255, sscanf(ltrim($hex, '#'), '%02x%02x%02x'));
        $ops = [];
        if (!empty($paint['gradient'])) {
            [$top, $bottom] = array_map($rgb, $paint['gradient']);
            $ops[] = function ($canvas) use ($top, $bottom) {
                $h = $canvas->get_height();
                $bands = 48;
                for ($i = 0; $i < $bands; $i++) {
                    $t = $i / ($bands - 1);
                    $color = array_map(fn ($a, $b) => $a + ($b - $a) * $t, $top, $bottom);
                    $canvas->filled_rectangle(0, $h * $i / $bands, $canvas->get_width(), $h / $bands + 1, $color);
                }
            };
        }
        if (!empty($paint['strip'])) {
            $hex = match ($paint['strip']['color']) { 'accent' => $accent, 'soft' => ResumeRenderer::mix($accent, 0.9), default => $paint['strip']['color'] };
            $color = $rgb($hex);
            $width = $paint['strip']['w'] / 25.4 * 72; // mm to points, matching the template's side column
            $ops[] = fn ($canvas) => $canvas->filled_rectangle(0, 0, $width, $canvas->get_height(), $color);
        }
        if (!$ops) {
            return null;
        }
        return function ($frame, $canvas) use ($ops) {
            foreach ($ops as $op) {
                $op($canvas);
            }
        };
    }

    public static function docx(array $content): string
    {
        $content = self::xmlSafe(ResumeBuilder::sanitize($content));
        $s = $content['settings'];
        $c = $content['contact'];
        $accent = ltrim($s['accent'], '#');
        $font = $s['font'] === 'serif' ? 'Georgia' : 'Calibri';
        $scale = ['compact' => 0.93, 'normal' => 1.0, 'relaxed' => 1.06][$s['density']];
        $pt = fn (float $size) => round($size * $scale * 2) / 2;

        // Text is user content: PHPWord writes it raw unless escaping is on ("oil & gas" would corrupt the file).
        \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(true);
        $word = new PhpWord();
        // Must exist before any list item is added, or the items get an empty numbering reference.
        $word->addNumberingStyle('rpBullets', ['type' => 'singleLevel', 'levels' => [['format' => 'bullet', 'text' => '•', 'left' => 360, 'hanging' => 240, 'tabPos' => 360]]]);
        $word->setDefaultFontName($font);
        $word->setDefaultFontSize($pt(10.5));
        $word->getDocInfo()->setTitle(($c['name'] ?: 'Resume') . ' — Resume')->setCreator(app_name());

        $isLetter = $s['page_size'] === 'Letter';
        $section = $word->addSection([
            'pageSizeW' => $isLetter ? 12240 : 11906, 'pageSizeH' => $isLetter ? 15840 : 16838,
            'marginTop' => 850, 'marginBottom' => 850, 'marginLeft' => 900, 'marginRight' => 900,
        ]);
        $contentWidth = ($isLetter ? 12240 : 11906) - 1800;
        $tight = ['spaceAfter' => 0, 'spaceBefore' => 0];

        // Contact details live in the document body, not a header/footer (ATS guidance).
        $section->addText($c['name'], ['bold' => true, 'size' => $pt(22), 'color' => '0B1A3D'], $tight);
        if ($c['headline']) {
            $section->addText($c['headline'], ['bold' => true, 'size' => $pt(12), 'color' => $accent], $tight);
        }
        $bits = array_filter([$c['email'], $c['phone'], $c['location'], $c['linkedin'], $c['github'], $c['website'], $c['work_authorization']]);
        if ($bits) {
            $section->addText(implode('  |  ', array_map([ResumeRenderer::class, 'displayUrl'], $bits)), ['size' => $pt(9.5), 'color' => '475569'], ['spaceAfter' => 120]);
        }

        $headingPara = ['spaceBefore' => 200, 'spaceAfter' => 80, 'keepNext' => true, 'borderBottomSize' => 6, 'borderBottomColor' => $accent];
        $headingFont = ['bold' => true, 'size' => $pt(11), 'color' => '0B1A3D', 'allCaps' => true];
        $rowPara = ['spaceAfter' => 0, 'keepNext' => true, 'tabs' => [new Tab('right', $contentWidth)]];

        foreach ($content['sections'] as $sec) {
            if (!$sec['visible']) {
                continue;
            }
            $items = array_values(array_filter($sec['items'] ?? [], fn ($i) => $i['visible']));
            if ($sec['type'] === 'summary' ? trim($sec['text']) === '' : !$items) {
                continue;
            }
            $section->addText($sec['label'], $headingFont, $headingPara);

            if ($sec['type'] === 'summary') {
                $section->addText($sec['text'], [], ['spaceAfter' => 60]);
                continue;
            }
            if ($sec['type'] === 'skills') {
                $groups = [];
                foreach ($items as $it) {
                    $groups[$it['subtitle']][] = $it['title'];
                }
                foreach ($groups as $cat => $names) {
                    $run = $section->addTextRun(['spaceAfter' => 40]);
                    if ($cat !== '') {
                        $run->addText($cat . ': ', ['bold' => true]);
                    }
                    $run->addText(implode(', ', $names));
                }
                continue;
            }
            if ($sec['type'] === 'languages') {
                $section->addText(implode('  ·  ', array_map(fn ($i) => $i['title'] . ($i['subtitle'] ? ' (' . $i['subtitle'] . ')' : ''), $items)));
                continue;
            }
            foreach ($items as $it) {
                $date = ($it['start'] || $it['end'] || $it['current'])
                    ? fmt_date_range($it['start'], $it['end'], $it['current'], $s['date_format'])
                    : fmt_month($it['date'], $s['date_format']);
                $run = $section->addTextRun($rowPara + ['spaceBefore' => 100]);
                $run->addText($it['title'], ['bold' => true, 'size' => $pt(11), 'color' => '0B1A3D']);
                if ($it['subtitle']) {
                    $run->addText(' · ' . $it['subtitle'], ['color' => '475569']);
                }
                if ($date) {
                    $run->addText("\t" . $date, ['size' => $pt(9.5), 'color' => '475569']);
                }
                $org = implode(', ', array_filter([$it['org'], $it['location']]));
                if ($org) {
                    $section->addText($org, ['color' => '334155'], ['spaceAfter' => 20, 'keepNext' => (bool) $it['bullets']]);
                }
                if ($it['description']) {
                    $section->addText($it['description'], ['color' => '334155'], ['spaceAfter' => 20]);
                }
                foreach ($it['bullets'] as $b) {
                    $section->addListItem($b, 0, [], 'rpBullets', ['spaceAfter' => 20]);
                }
                if ($it['tags']) {
                    $tr = $section->addTextRun(['spaceAfter' => 20]);
                    $tr->addText('Tools: ', ['bold' => true, 'size' => $pt(9.5), 'color' => '475569']);
                    $tr->addText(implode(', ', $it['tags']), ['size' => $pt(9.5), 'color' => '475569']);
                }
                if ($it['url']) {
                    $section->addText(ResumeRenderer::displayUrl($it['url']), ['size' => $pt(9.5), 'color' => '475569']);
                }
            }
        }

        $tmp = tempnam(storage_path('cache'), 'docx');
        IOFactory::createWriter($word, 'Word2007')->save($tmp);
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $bytes;
    }

    /** Drops characters XML cannot hold (stray control codes from pasted text), which would make Word refuse the file. */
    private static function xmlSafe(array $data): array
    {
        array_walk_recursive($data, function (&$v) {
            if (is_string($v)) {
                $v = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $v) ?? '';
            }
        });
        return $data;
    }

    /** Plain-text rendering in reading order — also the Quality Lab extraction preview. */
    public static function text(array $content): string
    {
        $content = ResumeBuilder::sanitize($content);
        $s = $content['settings'];
        $c = $content['contact'];
        $out = [mb_strtoupper($c['name'])];
        if ($c['headline']) {
            $out[] = $c['headline'];
        }
        $bits = array_filter([$c['email'], $c['phone'], $c['location'], $c['linkedin'], $c['github'], $c['website'], $c['work_authorization']]);
        if ($bits) {
            $out[] = implode(' | ', $bits);
        }
        foreach ($content['sections'] as $sec) {
            $items = array_values(array_filter($sec['items'] ?? [], fn ($i) => $i['visible']));
            if (!$sec['visible'] || ($sec['type'] === 'summary' ? trim($sec['text']) === '' : !$items)) {
                continue;
            }
            $out[] = '';
            $out[] = mb_strtoupper($sec['label']);
            if ($sec['type'] === 'summary') {
                $out[] = $sec['text'];
                continue;
            }
            if (in_array($sec['type'], ['skills', 'languages'], true)) {
                $out[] = implode(', ', array_map(fn ($i) => $i['title'] . ($sec['type'] === 'languages' && $i['subtitle'] ? ' (' . $i['subtitle'] . ')' : ''), $items));
                continue;
            }
            foreach ($items as $it) {
                $date = ($it['start'] || $it['end'] || $it['current'])
                    ? fmt_date_range($it['start'], $it['end'], $it['current'], $s['date_format'])
                    : fmt_month($it['date'], $s['date_format']);
                $out[] = trim($it['title'] . ($it['subtitle'] ? ' · ' . $it['subtitle'] : '') . ($date ? ' — ' . $date : ''));
                $org = implode(', ', array_filter([$it['org'], $it['location']]));
                if ($org) {
                    $out[] = $org;
                }
                if ($it['description']) {
                    $out[] = $it['description'];
                }
                foreach ($it['bullets'] as $b) {
                    $out[] = '• ' . $b;
                }
                if ($it['tags']) {
                    $out[] = 'Tools: ' . implode(', ', $it['tags']);
                }
                if ($it['url']) {
                    $out[] = $it['url'];
                }
                $out[] = '';
            }
        }
        return rtrim(implode("\n", $out)) . "\n";
    }

    public static function filename(array $content, string $ext): string
    {
        $name = preg_replace('/[^A-Za-z0-9]+/', '_', $content['contact']['name'] ?: 'Resume');
        $role = preg_replace('/[^A-Za-z0-9]+/', '_', (string) ($content['meta']['target_role'] ?? ''));
        return trim($name . ($role ? '_' . $role : '') . '_Resume', '_') . '.' . $ext;
    }
}
