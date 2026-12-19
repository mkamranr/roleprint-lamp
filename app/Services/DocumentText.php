<?php

declare(strict_types=1);

namespace App\Services;

use Smalot\PdfParser\Parser;

/** Safe text extraction for imported resumes and exported-file validation. */
final class DocumentText
{
    public const ERR_ENCRYPTED = 'This file is password-protected or encrypted. Please upload an unprotected copy.';
    public const ERR_SCANNED = 'This PDF appears to be scanned (image-only), so no text could be read. OCR is not supported yet — please upload a DOCX/text-based PDF, or enter your details manually.';

    /** @return array{text: string, pages: int|null} */
    public static function extract(string $path, string $kind): array
    {
        return match ($kind) {
            'docx' => ['text' => self::fromDocxBytes((string) file_get_contents($path), true), 'pages' => null],
            'pdf' => self::fromPdf($path),
            'txt' => ['text' => self::fromTxt((string) file_get_contents($path)), 'pages' => null],
            default => throw new \RuntimeException('Unsupported file type.'),
        };
    }

    public static function fromTxt(string $bytes): string
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        } elseif (str_starts_with($bytes, "\xFF\xFE") || str_starts_with($bytes, "\xFE\xFF")) {
            $bytes = (string) mb_convert_encoding($bytes, 'UTF-8', 'UTF-16');
        }
        if (!mb_check_encoding($bytes, 'UTF-8')) {
            $bytes = (string) mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }
        return str_replace("\r\n", "\n", $bytes);
    }

    /** Reads word/document.xml only; never touches macros or embedded objects. */
    public static function fromDocxBytes(string $bytes, bool $strict = false): string
    {
        $tmp = tempnam(storage_path('cache'), 'dx');
        file_put_contents($tmp, $bytes);
        try {
            $zip = new \ZipArchive();
            if ($zip->open($tmp, \ZipArchive::RDONLY) !== true) {
                throw new \RuntimeException('This DOCX file could not be opened. It may be damaged.');
            }
            if ($strict) {
                $limit = (int) config('uploads.docx_max_entries', 500);
                $maxSize = (int) config('uploads.docx_max_uncompressed', 30 * 1024 * 1024);
                if ($zip->numFiles > $limit) {
                    throw new \RuntimeException('This DOCX contains too many internal files and was rejected for safety.');
                }
                $total = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    $total += (int) $stat['size'];
                    if (str_contains($stat['name'], '..') || str_starts_with($stat['name'], '/')) {
                        throw new \RuntimeException('This DOCX contains suspicious paths and was rejected.');
                    }
                    if ($stat['comp_size'] > 0 && $stat['size'] / max(1, $stat['comp_size']) > 200) {
                        throw new \RuntimeException('This DOCX has an unusual compression ratio and was rejected for safety.');
                    }
                }
                if ($total > $maxSize) {
                    throw new \RuntimeException('This DOCX expands to an unexpectedly large size and was rejected.');
                }
                if ($zip->locateName('EncryptedPackage') !== false) {
                    throw new \RuntimeException(self::ERR_ENCRYPTED);
                }
            }
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
        } finally {
            @unlink($tmp);
        }
        if ($xml === false) {
            throw new \RuntimeException('This file is not a valid Word document.');
        }
        // Paragraph and break boundaries become new lines; tabs become spaces.
        $xml = preg_replace(['#</w:p>#', '#<w:br[^>]*/>#', '#<w:tab[^>]*/>#'], ["\n", "\n", ' '], $xml) ?? '';
        $dom = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_use_internal_errors($prev);
        $text = $ok ? $dom->textContent : strip_tags($xml);
        return trim(html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }

    /** @return array{text: string, pages: int} */
    public static function fromPdf(string $path): array
    {
        $head = (string) file_get_contents($path, false, null, 0, 1024 * 1024);
        // The /Encrypt entry lives in the trailer, which is at the end of the file.
        $size = (int) filesize($path);
        $tail = $size > 1024 * 1024 ? (string) file_get_contents($path, false, null, max(0, $size - 65536)) : '';
        if (preg_match('#/Encrypt[\s/<\d]#', $head . $tail)) {
            throw new \RuntimeException(self::ERR_ENCRYPTED);
        }
        try {
            $pdf = (new Parser())->parseFile($path);
        } catch (\Throwable $e) {
            throw new \RuntimeException(str_contains(strtolower($e->getMessage()), 'secured') ? self::ERR_ENCRYPTED : 'This PDF could not be read. It may be damaged.');
        }
        $pages = $pdf->getPages();
        $max = (int) config('uploads.max_pdf_pages', 10);
        if (count($pages) > $max) {
            throw new \RuntimeException("This PDF has " . count($pages) . " pages. Please upload a resume of $max pages or fewer.");
        }
        $text = '';
        foreach ($pages as $page) {
            $text .= $page->getText() . "\n";
        }
        $text = trim($text);
        if (mb_strlen(preg_replace('/\s+/u', '', $text) ?? '') < 40 * max(1, count($pages)) / 2) {
            throw new \RuntimeException(self::ERR_SCANNED);
        }
        return ['text' => $text, 'pages' => count($pages)];
    }
}
