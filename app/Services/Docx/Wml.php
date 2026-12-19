<?php

declare(strict_types=1);

namespace App\Services\Docx;

/**
 * WordprocessingML snippets. Sizes are in points unless named otherwise; Word's own units are
 * twips (1/20 pt) for lengths, half-points for font sizes and eighths of a point for borders.
 * All text passes through esc(), so user content can never break the XML.
 */
final class Wml
{
    public static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    public static function tw(float $pt): int
    {
        return (int) round($pt * 20);
    }

    public static function mm(float $mm): float
    {
        return $mm * 72 / 25.4;
    }

    /**
     * Run properties. Keys: font, size, bold, italic, color, caps, spacing (pt between letters),
     * position (pt up or down), underline.
     */
    public static function rPr(array $f): string
    {
        $x = '';
        if (!empty($f['font'])) {
            $n = self::esc($f['font']);
            $x .= '<w:rFonts w:ascii="' . $n . '" w:hAnsi="' . $n . '" w:cs="' . $n . '" w:eastAsia="' . $n . '"/>';
        }
        if (array_key_exists('bold', $f)) {
            $x .= $f['bold'] ? '<w:b/><w:bCs/>' : '<w:b w:val="0"/><w:bCs w:val="0"/>';
        }
        if (!empty($f['italic'])) {
            $x .= '<w:i/><w:iCs/>';
        }
        if (!empty($f['caps'])) {
            $x .= '<w:caps/>';
        }
        if (!empty($f['color'])) {
            $x .= '<w:color w:val="' . strtoupper(ltrim($f['color'], '#')) . '"/>';
        }
        if (!empty($f['spacing'])) {
            $x .= '<w:spacing w:val="' . self::tw((float) $f['spacing']) . '"/>';
        }
        if (!empty($f['position'])) {
            $x .= '<w:position w:val="' . (int) round($f['position'] * 2) . '"/>';
        }
        if (!empty($f['size'])) {
            $hp = (int) round($f['size'] * 2);
            $x .= '<w:sz w:val="' . $hp . '"/><w:szCs w:val="' . $hp . '"/>';
        }
        return $x === '' ? '' : '<w:rPr>' . $x . '</w:rPr>';
    }

    /** A text run; tabs and line breaks in the text become Word tabs and breaks. */
    public static function run(string $text, array $f = []): string
    {
        if ($text === '') {
            return '';
        }
        $out = '';
        foreach (preg_split('/(\t|\n)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $out .= match ($part) {
                "\t" => '<w:tab/>',
                "\n" => '<w:br/>',
                default => '<w:t xml:space="preserve">' . self::esc($part) . '</w:t>',
            };
        }
        return '<w:r>' . self::rPr($f) . $out . '</w:r>';
    }

    /**
     * Paragraph. Keys: align (left|center|right|both), before, after (pt), line (multiple of single),
     * left, right, hanging, firstLine (pt), keepNext, keepLines, tabs [[pos pt, 'right'|'left']],
     * border ['bottom'|'top'|'left'|'right' => [width pt, color, space pt, style]], shading (hex),
     * num [numId, level], rPr (paragraph mark run properties).
     */
    public static function p(string|array $runs, array $o = []): string
    {
        $runs = is_array($runs) ? implode('', $runs) : $runs;
        $pr = '';
        if (!empty($o['keepNext'])) {
            $pr .= '<w:keepNext/>';
        }
        if (!empty($o['keepLines'])) {
            $pr .= '<w:keepLines/>';
        }
        if (!empty($o['num'])) {
            $pr .= '<w:numPr><w:ilvl w:val="' . (int) $o['num'][1] . '"/><w:numId w:val="' . (int) $o['num'][0] . '"/></w:numPr>';
        }
        if (!empty($o['border'])) {
            $pr .= '<w:pBdr>';
            foreach (['top', 'left', 'bottom', 'right'] as $side) {
                if (!empty($o['border'][$side])) {
                    $pr .= self::borderEl($side, $o['border'][$side]);
                }
            }
            $pr .= '</w:pBdr>';
        }
        if (!empty($o['shading'])) {
            $pr .= '<w:shd w:val="clear" w:color="auto" w:fill="' . strtoupper(ltrim($o['shading'], '#')) . '"/>';
        }
        if (!empty($o['tabs'])) {
            $pr .= '<w:tabs>';
            foreach ($o['tabs'] as [$pos, $align]) {
                $pr .= '<w:tab w:val="' . $align . '" w:pos="' . self::tw($pos) . '"/>';
            }
            $pr .= '</w:tabs>';
        }
        $sp = '';
        if (isset($o['before'])) {
            $sp .= ' w:before="' . self::tw((float) $o['before']) . '"';
        }
        if (isset($o['after'])) {
            $sp .= ' w:after="' . self::tw((float) $o['after']) . '"';
        }
        if (isset($o['line'])) {
            $sp .= ' w:line="' . (int) round($o['line'] * 240) . '" w:lineRule="auto"';
        }
        if (isset($o['exact'])) {
            $sp .= ' w:line="' . self::tw((float) $o['exact']) . '" w:lineRule="exact"';
        }
        if ($sp !== '') {
            $pr .= '<w:spacing' . $sp . '/>';
        }
        $ind = '';
        foreach (['left' => 'w:left', 'right' => 'w:right', 'hanging' => 'w:hanging', 'firstLine' => 'w:firstLine'] as $k => $attr) {
            if (isset($o[$k]) && $o[$k] != 0) {
                $ind .= ' ' . $attr . '="' . self::tw((float) $o[$k]) . '"';
            }
        }
        if ($ind !== '') {
            $pr .= '<w:ind' . $ind . '/>';
        }
        if (!empty($o['align'])) {
            $pr .= '<w:jc w:val="' . ($o['align'] === 'justify' ? 'both' : $o['align']) . '"/>';
        }
        if (!empty($o['rPr'])) {
            $pr .= self::rPr($o['rPr']);
        }
        return '<w:p>' . ($pr !== '' ? '<w:pPr>' . $pr . '</w:pPr>' : '') . $runs . '</w:p>';
    }

    /** [width pt, color, space pt, style] → a border element. */
    public static function borderEl(string $side, array $b): string
    {
        [$width, $color] = $b;
        $space = $b[2] ?? 0;
        $style = $b[3] ?? 'single';
        return '<w:' . $side . ' w:val="' . $style . '" w:sz="' . max(2, (int) round($width * 8)) . '" w:space="' . (int) round($space)
            . '" w:color="' . strtoupper(ltrim($color, '#')) . '"/>';
    }

    /**
     * A borderless table with fixed column widths (pt). Each cell: ['xml' => content,
     * 'fill' => hex, 'pad' => [top, right, bottom, left] pt, 'border' => [side => border], 'valign' => top|center|bottom].
     * Options: indent (pt), cantSplit (rows stay on one page).
     * @param list<list<array>> $rows
     * @param list<float> $widths
     */
    public static function table(array $rows, array $widths, array $o = []): string
    {
        $total = array_sum($widths);
        $x = '<w:tbl><w:tblPr><w:tblW w:w="' . self::tw($total) . '" w:type="dxa"/>';
        if (!empty($o['indent'])) {
            $x .= '<w:tblInd w:w="' . self::tw((float) $o['indent']) . '" w:type="dxa"/>';
        }
        $x .= '<w:tblBorders><w:top w:val="nil"/><w:left w:val="nil"/><w:bottom w:val="nil"/><w:right w:val="nil"/><w:insideH w:val="nil"/><w:insideV w:val="nil"/></w:tblBorders>'
            . '<w:tblLayout w:type="fixed"/><w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="0" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar>'
            . '<w:tblLook w:val="0000" w:firstRow="0" w:lastRow="0" w:firstColumn="0" w:lastColumn="0" w:noHBand="1" w:noVBand="1"/></w:tblPr><w:tblGrid>';
        foreach ($widths as $w) {
            $x .= '<w:gridCol w:w="' . self::tw($w) . '"/>';
        }
        $x .= '</w:tblGrid>';
        foreach ($rows as $row) {
            $x .= '<w:tr>' . (!empty($o['cantSplit']) ? '<w:trPr><w:cantSplit/></w:trPr>' : '');
            foreach ($row as $i => $cell) {
                $cell = is_array($cell) ? $cell : ['xml' => (string) $cell];
                $x .= '<w:tc><w:tcPr><w:tcW w:w="' . self::tw($widths[$i] ?? 0) . '" w:type="dxa"/>';
                if (!empty($cell['border'])) {
                    $x .= '<w:tcBorders>';
                    foreach (['top', 'left', 'bottom', 'right'] as $side) {
                        if (!empty($cell['border'][$side])) {
                            $x .= self::borderEl($side, $cell['border'][$side]);
                        }
                    }
                    $x .= '</w:tcBorders>';
                }
                if (!empty($cell['fill'])) {
                    $x .= '<w:shd w:val="clear" w:color="auto" w:fill="' . strtoupper(ltrim($cell['fill'], '#')) . '"/>';
                }
                if (!empty($cell['pad'])) {
                    [$t, $r, $b, $l] = $cell['pad'];
                    $x .= '<w:tcMar><w:top w:w="' . self::tw($t) . '" w:type="dxa"/><w:left w:w="' . self::tw($l) . '" w:type="dxa"/><w:bottom w:w="' . self::tw($b) . '" w:type="dxa"/><w:right w:w="' . self::tw($r) . '" w:type="dxa"/></w:tcMar>';
                }
                $x .= '<w:vAlign w:val="' . ($cell['valign'] ?? 'top') . '"/></w:tcPr>';
                // Every cell must end with a paragraph.
                $content = $cell['xml'] ?? '';
                $x .= ($content === '' ? '<w:p/>' : $content) . (str_ends_with($content, '</w:tbl>') ? '<w:p/>' : '') . '</w:tc>';
            }
            $x .= '</w:tr>';
        }
        return $x . '</w:tbl>';
    }

    /** An inline picture inside a run. */
    public static function image(string $rId, int $id, float $wPt, float $hPt, float $position = 0): string
    {
        $cx = (int) round($wPt * 12700);
        $cy = (int) round($hPt * 12700);
        return '<w:r>' . self::rPr(['position' => $position]) . '<w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="' . $cx . '" cy="' . $cy . '"/>'
            . '<wp:docPr id="' . $id . '" name="Picture ' . $id . '"/><wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            . self::graphic($rId, $id, $cx, $cy) . '</wp:inline></w:drawing></w:r>';
    }

    /** A picture fixed to the page, behind the text (used in headers for backgrounds that repeat on every page). */
    public static function backgroundImage(string $rId, int $id, float $xPt, float $yPt, float $wPt, float $hPt): string
    {
        return self::anchored($rId, $id, $xPt, $yPt, $wPt, $hPt, 'page', 'page', true);
    }

    /** A picture placed relative to the text column and its paragraph, in front of the text (e.g. timeline markers). */
    public static function floatingImage(string $rId, int $id, float $xPt, float $yPt, float $wPt, float $hPt): string
    {
        return self::anchored($rId, $id, $xPt, $yPt, $wPt, $hPt, 'column', 'paragraph', false);
    }

    private static function anchored(string $rId, int $id, float $xPt, float $yPt, float $wPt, float $hPt, string $relH, string $relV, bool $behind): string
    {
        $cx = (int) round($wPt * 12700);
        $cy = (int) round($hPt * 12700);
        return '<w:r><w:drawing><wp:anchor distT="0" distB="0" distL="0" distR="0" simplePos="0" relativeHeight="' . ($behind ? 1 : 3) . '" behindDoc="' . ($behind ? 1 : 0) . '" locked="1" layoutInCell="1" allowOverlap="1">'
            . '<wp:simplePos x="0" y="0"/><wp:positionH relativeFrom="' . $relH . '"><wp:posOffset>' . (int) round($xPt * 12700) . '</wp:posOffset></wp:positionH>'
            . '<wp:positionV relativeFrom="' . $relV . '"><wp:posOffset>' . (int) round($yPt * 12700) . '</wp:posOffset></wp:positionV>'
            . '<wp:extent cx="' . $cx . '" cy="' . $cy . '"/><wp:effectExtent l="0" t="0" r="0" b="0"/><wp:wrapNone/>'
            . '<wp:docPr id="' . $id . '" name="Picture ' . $id . '"/><wp:cNvGraphicFramePr/>'
            . self::graphic($rId, $id, $cx, $cy) . '</wp:anchor></w:drawing></w:r>';
    }

    private static function graphic(string $rId, int $id, int $cx, int $cy): string
    {
        return '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic>'
            . '<pic:nvPicPr><pic:cNvPr id="' . $id . '" name="image' . $id . '.png"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="' . $rId . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            . '</pic:pic></a:graphicData></a:graphic>';
    }
}
