<?php

declare(strict_types=1);

namespace App\Services;

use Smalot\PdfParser\Parser;

/**
 * Re-reads an exported file and checks that text is extractable, contact details survive,
 * and section headings appear in the intended order (spec §6.2, QA-09).
 */
final class ExportValidator
{
    public static function validate(array $content, string $bytes, string $format): array
    {
        $text = match ($format) {
            'pdf' => self::pdfText($bytes),
            'docx' => DocumentText::fromDocxBytes($bytes),
            default => $bytes,
        };
        $norm = TextUtil::normalize($text);
        $checks = [];
        if ($format === 'docx') {
            $bad = self::docxProblems($bytes);
            $checks[] = self::check('Word can open the file (all parts are valid XML)', !$bad, implode('; ', $bad));
        }
        $checks[] = self::check('Text can be extracted from the file', mb_strlen(trim($text)) > 50);
        $c = $content['contact'];
        if ($c['name']) {
            $checks[] = self::check('Name is present in extracted text', str_contains($norm, TextUtil::normalize($c['name'])));
        }
        if ($c['email']) {
            $checks[] = self::check('Email address is present in extracted text', str_contains(str_replace(' ', '', $norm), mb_strtolower($c['email'])));
        }
        $positions = [];
        $lines = array_map(fn ($l) => trim(TextUtil::normalize($l)), preg_split('/\R/u', $text) ?: []);
        $summaryInHeader = (Templates::find((string) ($content['settings']['template'] ?? ''))['summary_in_header'] ?? false) && $format === 'pdf';
        foreach ($content['sections'] as $s) {
            if ($summaryInHeader && $s['type'] === 'summary') {
                continue; // shown without a heading, under the name
            }
            $has = $s['type'] === 'summary' ? trim($s['text'] ?? '') !== '' : count(array_filter($s['items'] ?? [], fn ($i) => $i['visible'])) > 0;
            if ($s['visible'] && $has) {
                $positions[$s['label']] = self::headingLine($lines, $s['label']);
            }
        }
        $missing = array_keys(array_filter($positions, fn ($p) => $p === false));
        $checks[] = self::check('All section headings are readable', !$missing, $missing ? 'Not found: ' . implode(', ', $missing) : '');
        $found = array_filter($positions, fn ($p) => $p !== false);
        $sorted = $found;
        asort($sorted);
        $checks[] = self::check('Sections are read in the intended order', array_keys($found) === array_keys($sorted));
        return [
            'passed' => !in_array(false, array_column($checks, 'ok'), true),
            'checks' => $checks,
            'text' => $text,
        ];
    }

    /** Index of the first line that is exactly the heading (headings stand on their own line). */
    private static function headingLine(array $lines, string $label): int|false
    {
        $target = TextUtil::normalize($label);
        foreach ($lines as $i => $line) {
            if ($line === $target || rtrim($line, ': ') === $target) {
                return $i;
            }
        }
        return false;
    }

    /** Parts of a DOCX that Word would reject: XML that does not parse, or list items with no numbering reference. */
    public static function docxProblems(string $bytes): array
    {
        $tmp = tempnam(storage_path('cache'), 'dv');
        file_put_contents($tmp, $bytes);
        $problems = [];
        try {
            $zip = new \ZipArchive();
            if ($zip->open($tmp, \ZipArchive::RDONLY) !== true) {
                return ['not a readable ZIP package'];
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (!preg_match('/\.(xml|rels)$/', $name)) {
                    continue;
                }
                $xml = (string) $zip->getFromIndex($i);
                $dom = new \DOMDocument();
                $prev = libxml_use_internal_errors(true);
                $ok = $dom->loadXML($xml, LIBXML_NONET);
                libxml_clear_errors();
                libxml_use_internal_errors($prev);
                if (!$ok) {
                    $problems[] = "$name is not valid XML";
                } elseif ($name === 'word/document.xml' && preg_match('/<w:numId w:val=""/', $xml)) {
                    $problems[] = 'a list item has no numbering reference';
                }
            }
            $zip->close();
        } finally {
            @unlink($tmp);
        }
        return $problems;
    }

    public static function pdfText(string $bytes): string
    {
        try {
            return (new Parser())->parseContent($bytes)->getText();
        } catch (\Throwable) {
            return '';
        }
    }

    private static function check(string $label, bool $ok, string $detail = ''): array
    {
        return ['label' => $label, 'ok' => $ok, 'detail' => $detail];
    }
}
