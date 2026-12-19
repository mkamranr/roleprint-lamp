<?php

declare(strict_types=1);

namespace App\Services\Docx;

/**
 * Assembles a .docx file: document, styles, bullet numbering, settings, embedded fonts,
 * images, and optional page headers that paint backgrounds on every page.
 */
final class Package
{
    /** Embedded font families: name => [regular file, bold file, panose, family]. */
    public const FONTS = [
        'Inter' => ['Inter-400.ttf', 'Inter-700.ttf', '02000503000000020004', 'swiss'],
        'Source Serif 4' => ['SourceSerif4-400.ttf', 'SourceSerif4-700.ttf', '02040603050405020204', 'roman'],
    ];

    /** @var array<string, array{0:string,1:string}> rId => [path in zip, bytes] */
    private array $media = [];
    private array $mediaByHash = [];
    private int $drawingId = 1;
    /** @var array{first?: string, default?: string} header body XML */
    private array $headers = [];

    public function __construct(
        private float $pageW,          // pt
        private float $pageH,          // pt
        private array $margins,        // [top, right, bottom, left] pt
        private string $font,          // default font family
        private float $size,           // default size, pt
        private string $color,         // default text colour
        private float $line,           // default exact line height, pt
        private array $fonts,          // families to embed
    ) {
    }

    public function nextId(): int
    {
        return $this->drawingId++;
    }

    /** Registers a PNG and returns its relationship id (identical images are stored once). */
    public function image(string $png): string
    {
        $hash = md5($png);
        if (!isset($this->mediaByHash[$hash])) {
            $n = count($this->media) + 1;
            $rId = 'rIdImg' . $n;
            $this->media[$rId] = ['media/image' . $n . '.png', $png];
            $this->mediaByHash[$hash] = $rId;
        }
        return $this->mediaByHash[$hash];
    }

    /** Header content for the first page and/or the following pages. */
    public function setHeader(string $which, string $xml): void
    {
        $this->headers[$which] = $xml;
    }

    public function build(string $body, string $title, string $creator, array $numbering): string
    {
        $tmp = tempnam(storage_path('cache'), 'dx');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::OVERWRITE);

        $docRels = ['rIdStyles' => ['styles', 'styles.xml'], 'rIdNumbering' => ['numbering', 'numbering.xml'],
            'rIdSettings' => ['settings', 'settings.xml'], 'rIdFonts' => ['fontTable', 'fontTable.xml']];
        $headerRefs = '';
        $hdrNo = 0;
        foreach (['first', 'default'] as $which) {
            if (isset($this->headers[$which])) {
                $hdrNo++;
                $docRels['rIdHdr' . $hdrNo] = ['header', 'header' . $hdrNo . '.xml'];
                $headerRefs .= '<w:headerReference w:type="' . $which . '" r:id="rIdHdr' . $hdrNo . '"/>';
                $zip->addFromString('word/header' . $hdrNo . '.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                    . '<w:hdr ' . self::NS . '>' . $this->headers[$which] . '</w:hdr>');
                $zip->addFromString('word/_rels/header' . $hdrNo . '.xml.rels', $this->mediaRels());
            }
        }
        // Headers sit at the very top; the body still starts at the top margin.
        $sect = '<w:sectPr>' . $headerRefs . '<w:pgSz w:w="' . Wml::tw($this->pageW) . '" w:h="' . Wml::tw($this->pageH) . '"/>'
            . '<w:pgMar w:top="' . Wml::tw($this->margins[0]) . '" w:right="' . Wml::tw($this->margins[1]) . '" w:bottom="' . Wml::tw($this->margins[2])
            . '" w:left="' . Wml::tw($this->margins[3]) . '" w:header="0" w:footer="0" w:gutter="0"/>'
            . (isset($this->headers['first']) ? '<w:titlePg/>' : '') . '</w:sectPr>';

        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document ' . self::NS . '><w:body>' . $body . $sect . '</w:body></w:document>');
        $zip->addFromString('word/_rels/document.xml.rels', $this->rels($docRels, true));
        $zip->addFromString('word/styles.xml', $this->styles());
        $zip->addFromString('word/numbering.xml', $this->numbering($numbering));
        $zip->addFromString('word/settings.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:settings xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . ($this->fonts ? '<w:embedTrueTypeFonts/>' : '') . '<w:defaultTabStop w:val="720"/><w:characterSpacingControl w:val="doNotCompress"/>'
            . '<w:compat><w:compatSetting w:name="compatibilityMode" w:uri="http://schemas.microsoft.com/office/word" w:val="15"/></w:compat></w:settings>');

        [$fontTable, $fontRels, $fontFiles] = $this->fontTable();
        $zip->addFromString('word/fontTable.xml', $fontTable);
        if ($fontFiles) {
            $zip->addFromString('word/_rels/fontTable.xml.rels', $fontRels);
            foreach ($fontFiles as $path => $bytes) {
                $zip->addFromString('word/' . $path, $bytes);
            }
        }
        foreach ($this->media as [$path, $bytes]) {
            $zip->addFromString('word/' . $path, $bytes);
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Default Extension="png" ContentType="image/png"/>'
            . '<Default Extension="odttf" ContentType="application/vnd.openxmlformats-officedocument.obfuscatedFont"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '<Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/>'
            . '<Override PartName="/word/settings.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.settings+xml"/>'
            . '<Override PartName="/word/fontTable.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.fontTable+xml"/>'
            . implode('', array_map(fn ($n) => '<Override PartName="/word/header' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>', $hdrNo ? range(1, $hdrNo) : []))
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>');
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . Wml::esc($title) . '</dc:title><dc:creator>' . Wml::esc($creator) . '</dc:creator>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified></cp:coreProperties>');
        $zip->addFromString('docProps/app.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>' . Wml::esc($creator) . '</Application></Properties>');
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $bytes;
    }

    private const NS = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
        . 'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" '
        . 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
        . 'xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';

    private function rels(array $rels, bool $withMedia): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($rels as $id => [$type, $target]) {
            $x .= '<Relationship Id="' . $id . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/' . $type . '" Target="' . $target . '"/>';
        }
        if ($withMedia) {
            foreach ($this->media as $id => [$path]) {
                $x .= '<Relationship Id="' . $id . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="' . $path . '"/>';
            }
        }
        return $x . '</Relationships>';
    }

    private function mediaRels(): string
    {
        return $this->rels([], true);
    }

    private function styles(): string
    {
        $f = Wml::esc($this->font);
        $hp = (int) round($this->size * 2);
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="' . $f . '" w:hAnsi="' . $f . '" w:cs="' . $f . '" w:eastAsia="' . $f . '"/>'
            . '<w:color w:val="' . strtoupper($this->color) . '"/><w:sz w:val="' . $hp . '"/><w:szCs w:val="' . $hp . '"/><w:lang w:val="en-GB"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:before="0" w:after="0" w:line="' . Wml::tw($this->line) . '" w:lineRule="exact"/></w:pPr></w:pPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            . '<w:style w:type="table" w:default="1" w:styleId="TableNormal"><w:name w:val="Normal Table"/><w:uiPriority w:val="99"/><w:semiHidden/>'
            . '<w:tblPr><w:tblInd w:w="0" w:type="dxa"/><w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="0" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
            . '</w:styles>';
    }

    /** @param array<int, array{indent: float, hanging: float, char: string, color: ?string}> $lists numId => bullet style */
    private function numbering(array $lists): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">';
        foreach ($lists as $id => $l) {
            $x .= '<w:abstractNum w:abstractNumId="' . $id . '"><w:multiLevelType w:val="singleLevel"/><w:lvl w:ilvl="0"><w:start w:val="1"/>'
                . '<w:numFmt w:val="bullet"/><w:lvlText w:val="' . Wml::esc($l['char']) . '"/><w:lvlJc w:val="left"/>'
                . '<w:pPr><w:tabs><w:tab w:val="num" w:pos="' . Wml::tw($l['indent']) . '"/></w:tabs><w:ind w:left="' . Wml::tw($l['indent']) . '" w:hanging="' . Wml::tw($l['hanging']) . '"/></w:pPr>'
                . Wml::rPr(['color' => $l['color'] ?? null]) . '</w:lvl></w:abstractNum>';
        }
        foreach ($lists as $id => $l) {
            $x .= '<w:num w:numId="' . $id . '"><w:abstractNumId w:val="' . $id . '"/></w:num>';
        }
        return $x . '</w:numbering>';
    }

    /** fontTable.xml, its relationships and the obfuscated font files (ECMA-376 Part 1, §17.8.1). */
    private function fontTable(): array
    {
        $table = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:fonts xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $files = [];
        $n = 0;
        foreach (array_unique($this->fonts) as $family) {
            if (!isset(self::FONTS[$family])) {
                continue;
            }
            [$regular, $bold, $panose, $kind] = self::FONTS[$family];
            $table .= '<w:font w:name="' . Wml::esc($family) . '"><w:panose1 w:val="' . $panose . '"/><w:charset w:val="00"/><w:family w:val="' . $kind . '"/><w:pitch w:val="variable"/>';
            foreach (['embedRegular' => $regular, 'embedBold' => $bold] as $el => $file) {
                $path = base_path('resources/docx/fonts/' . $file);
                if (!is_readable($path)) {
                    continue;
                }
                $n++;
                $key = self::guid();
                $files['fonts/font' . $n . '.odttf'] = self::obfuscate((string) file_get_contents($path), $key);
                $rels .= '<Relationship Id="rIdFont' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/font" Target="fonts/font' . $n . '.odttf"/>';
                $table .= '<w:' . $el . ' r:id="rIdFont' . $n . '" w:fontKey="' . $key . '"/>';
            }
            $table .= '</w:font>';
        }
        return [$table . '</w:fonts>', $rels . '</Relationships>', $files];
    }

    private static function guid(): string
    {
        $h = strtoupper(bin2hex(random_bytes(16)));
        return '{' . substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20, 12) . '}';
    }

    /** XORs the first 32 bytes with the key: the GUID's hex digits read as bytes from the end. */
    public static function obfuscate(string $font, string $guid): string
    {
        $hex = str_replace(['{', '}', '-'], '', $guid);
        $key = [];
        for ($i = 0; $i < 16; $i++) {
            $key[$i] = hexdec(substr($hex, 30 - 2 * $i, 2));
        }
        for ($i = 0; $i < 32; $i++) {
            $font[$i] = chr(ord($font[$i]) ^ $key[$i % 16]);
        }
        return $font;
    }
}
