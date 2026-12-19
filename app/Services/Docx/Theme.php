<?php

declare(strict_types=1);

namespace App\Services\Docx;

use App\Services\ResumeRenderer;

/**
 * Word styling for each template, transcribed from resources/templates/css (base.css plus the
 * template's own file). Keep the two in step: a change to a template's CSS needs the same change here.
 * Sizes are points; colours are hex or the tokens accent, accentSoft, accentMid, accent2.
 */
final class Theme
{
    private const BASE = [
        'size' => 9.6, 'color' => '1c2434', 'lineHeight' => 1.42,
        'margins' => [15, 16, 15, 16], // mm: top, right, bottom, left
        'header' => ['align' => 'left', 'after' => 10, 'border' => null, 'borderSide' => 'bottom', 'pad' => 0],
        'name' => ['size' => 22, 'color' => '0b1a3d', 'bold' => true, 'caps' => false, 'spacing' => 0, 'heading' => true, 'italic' => false],
        'headline' => ['size' => 11.5, 'color' => 'accent', 'bold' => true, 'caps' => false, 'spacing' => 0, 'italic' => false, 'heading' => false, 'before' => 2],
        'contact' => ['size' => 8.8, 'color' => '475569', 'bold' => false, 'before' => 5, 'sep' => '  |  ', 'sepColor' => '94a3b8', 'iconColor' => '475569'],
        'section' => ['before' => 11, 'rule' => null],
        'heading' => ['size' => 10.5, 'color' => '0b1a3d', 'bold' => true, 'caps' => true, 'spacing' => .06, 'align' => 'left', 'after' => 6,
            'border' => [0.75, 'accentMid', 3, 'single'], 'shading' => null, 'heading' => true],
        'summary' => ['color' => '26324a', 'size' => null],
        'entryGap' => 7,
        'title' => ['size' => 10, 'color' => '0b1a3d', 'bold' => true, 'heading' => false],
        'sub' => ['color' => '475569'],
        'org' => ['size' => 9.2, 'color' => '334155', 'bold' => false, 'italic' => false],
        'orgInline' => ['color' => '334155', 'bold' => false],
        'date' => ['size' => 8.8, 'color' => '475569', 'italic' => false, 'bold' => false],
        'meta' => ['size' => 8.8, 'color' => '475569'],
        'desc' => ['color' => '334155'],
        'bullets' => ['indent' => 13, 'hanging' => 9, 'after' => 1.5, 'color' => null],
        'tags' => ['size' => 8.6, 'color' => '475569', 'labelColor' => '475569'],
        'skill' => ['catColor' => '0b1a3d', 'size' => null, 'color' => null, 'after' => 2],
        'grid' => ['title' => ['size' => 9.8, 'color' => '0b1a3d', 'bold' => true], 'meta' => ['size' => 8.8, 'color' => '475569']],
        'lang' => ['name' => ['size' => null, 'color' => '0b1a3d', 'bold' => true], 'level' => ['size' => 8.8, 'color' => '475569']],
        'timeline' => ['line' => 'b8bec8', 'dot' => '111827'],
        'cardRule' => 'c3c8d1',
        'side' => null,
        'paint' => null,
    ];

    /** Per-template differences from BASE (from each template's CSS file). */
    private static function overrides(): array
    {
        return [
            'meridian' => [
                'header' => ['border' => [1.9, 'accent', 8]],
                'heading' => ['border' => null, 'color' => 'accent', 'size' => 10, 'after' => 4],
            ],
            'executive' => [
                'size' => 9.2, 'entryGap' => 5,
                'header' => ['align' => 'center', 'border' => [0.75, '0b1a3d', 6]],
                'name' => ['size' => 21, 'caps' => true, 'spacing' => .04],
                'headline' => ['color' => '334155', 'bold' => false],
                'section' => ['before' => 9],
                'heading' => ['align' => 'center', 'border' => null, 'spacing' => .14, 'size' => 9.8, 'color' => 'accent'],
            ],
            'modern-classic' => [
                'name' => ['size' => 25, 'spacing' => -.01],
                'headline' => ['color' => '334155'],
                'heading' => ['shading' => 'accentSoft', 'color' => 'accent', 'border' => null, 'caps' => false, 'spacing' => 0, 'size' => 11, 'pad' => 6],
                'title' => ['color' => 'accent'],
            ],
            'technical' => [
                'header' => ['border' => [3, 'accent', 10], 'borderSide' => 'left'],
                'heading' => ['border' => [0.75, 'accentMid', 3, 'dashed'], 'color' => 'accent', 'caps' => false, 'spacing' => 0, 'size' => 11],
                'tags' => ['color' => 'accent', 'labelColor' => 'accent'],
                'skill' => ['catColor' => 'accent'],
            ],
            'graduate' => [
                'header' => ['align' => 'center'],
                'name' => ['color' => 'accent'],
                'headline' => ['color' => '334155'],
                'heading' => ['color' => 'accent', 'border' => [1.5, 'accentSoft', 3]],
            ],
            'compact' => [
                'size' => 8.9, 'lineHeight' => 1.32, 'entryGap' => 4,
                'name' => ['size' => 18], 'headline' => ['size' => 10],
                'section' => ['before' => 7],
                'heading' => ['size' => 9.4, 'after' => 4, 'border' => [0.75, 'cbd5e1', 3]],
                'bullets' => ['after' => 0],
            ],
            'editorial' => [
                'name' => ['size' => 30, 'color' => '1c1917'],
                'headline' => ['heading' => true, 'italic' => true, 'bold' => false, 'color' => 'accent', 'size' => 12.5],
                'header' => ['border' => [0.75, 'd6d3d1', 8]],
                'heading' => ['border' => null, 'color' => 'accent', 'spacing' => .16, 'size' => 9.2, 'heading' => false],
                'title' => ['heading' => true, 'size' => 11],
            ],
            'banner' => [
                'header' => ['band' => true, 'after' => 4],
                'name' => ['color' => 'ffffff', 'size' => 26, 'bold' => false],
                'headline' => ['color' => 'dbe7f6', 'size' => 12.5, 'bold' => false, 'before' => 4],
                'contact' => ['color' => 'ffffff', 'size' => 9.4, 'before' => 10, 'sep' => '      ', 'iconColor' => 'ffffff'],
                'heading' => ['color' => 'accent', 'size' => 13, 'border' => null, 'spacing' => .02, 'after' => 5],
                'title' => ['color' => '111827'],
                'summary' => ['color' => '1f2937'],
            ],
            'prime' => [
                'header' => ['align' => 'center', 'border' => [1.5, 'accent', 7], 'after' => 4],
                'name' => ['size' => 25, 'bold' => false, 'caps' => true, 'spacing' => .03, 'color' => '111111'],
                'headline' => ['color' => '1f2937', 'size' => 12, 'bold' => false, 'before' => 3],
                'contact' => ['color' => '1f2937', 'size' => 9.4, 'sep' => '  •  ', 'sepColor' => '111111'],
                'heading' => ['color' => '111111', 'size' => 12.5, 'border' => null, 'spacing' => .01, 'after' => 5],
                'title' => ['color' => '111111'],
                'date' => ['color' => '1f2937', 'size' => 9],
                'org' => ['color' => '1f2937'],
            ],
            'horizon' => [
                'name' => ['size' => 23, 'bold' => false, 'caps' => true, 'spacing' => .14, 'color' => '3f3f46'],
                'headline' => ['size' => 9, 'bold' => false, 'caps' => true, 'spacing' => .22, 'color' => '52525b', 'before' => 5],
                'contact' => ['bar' => 'ececec', 'size' => 8.4, 'color' => '3f3f46', 'before' => 9, 'sepColor' => 'a1a1aa'],
                'section' => ['before' => 10, 'rule' => [0.75, 'd4d4d8', 9]],
                'heading' => ['size' => 9.6, 'spacing' => .16, 'color' => '3f3f46', 'border' => null, 'after' => 6],
                'title' => ['size' => 9.4, 'color' => '27272a'],
                'skill' => ['size' => 9, 'color' => '3f3f46'],
                'summary' => ['color' => '3f3f46'],
            ],
            'summit' => [
                'name' => ['size' => 28, 'color' => '1e2536', 'spacing' => -.01],
                'headline' => ['size' => 13, 'before' => 3],
                'contact' => ['color' => '1e2536', 'bold' => true, 'size' => 9.2, 'before' => 8, 'sep' => '    ', 'iconColor' => 'accent'],
                'section' => ['before' => 12],
                'heading' => ['size' => 13.5, 'color' => '1e2536', 'spacing' => .01, 'border' => [2.4, '1e2536', 2], 'after' => 7],
                'entryGap' => 6,
                'title' => ['size' => 11, 'color' => '1e2536'],
                'org' => ['size' => 10.2, 'bold' => true, 'color' => 'accent'],
                'meta' => ['color' => '374151', 'size' => 9],
                'bullets' => ['indent' => 12],
                'grid' => ['title' => ['size' => 10, 'color' => '1e2536']],
                'lang' => ['name' => ['size' => 10, 'color' => '1e2536'], 'level' => ['size' => 9, 'color' => '374151']],
            ],
            'atlas' => [
                'name' => ['size' => 27, 'caps' => true, 'color' => 'accent'],
                'headline' => ['size' => 12.5, 'color' => 'accent2'],
                'contact' => ['color' => '1f2937', 'bold' => true, 'size' => 9, 'before' => 7, 'sep' => '    ', 'iconColor' => 'accent2'],
                'heading' => ['size' => 13, 'color' => 'accent', 'border' => null, 'spacing' => .01, 'after' => 7],
                'summary' => ['color' => '374151'],
                'title' => ['size' => 11, 'bold' => false, 'color' => 'accent'],
                'sub' => ['color' => '374151'],
                'org' => ['size' => 10, 'bold' => true, 'color' => 'accent2'],
                'date' => ['size' => 9.6, 'bold' => true, 'color' => 'accent'],
                'meta' => ['size' => 8.8, 'color' => '374151'],
                'bullets' => ['indent' => 11, 'color' => '374151'],
                'desc' => ['color' => '374151'],
                'skill' => ['color' => '374151'],
                'grid' => ['title' => ['size' => 10, 'color' => 'accent']],
                'lang' => ['name' => ['size' => 10, 'bold' => false, 'color' => 'accent'], 'level' => ['color' => '374151']],
            ],
            'aurora' => [
                'header' => ['split' => true],
                'name' => ['size' => 32, 'color' => '111111'],
                'headline' => ['heading' => true, 'size' => 13.5, 'bold' => false, 'color' => '111111', 'before' => 4],
                'contact' => ['bold' => true, 'color' => '111111', 'size' => 9.2],
                'section' => ['before' => 13],
                'heading' => ['bold' => false, 'color' => 'accent', 'size' => 13, 'border' => null, 'spacing' => .01, 'after' => 7],
                'entryGap' => 9,
                'title' => ['size' => 11, 'color' => '111111'],
                'orgInline' => ['color' => '111111'],
                'meta' => ['size' => 9.2],
                'side' => ['width' => 64, 'gap' => 9, 'skillSize' => 9.4, 'titleSize' => 10],
                'paint' => ['gradient' => ['f3effd', 'fcf7f4']],
            ],
            'ledger' => [
                'size' => 8.9,
                'header' => ['border' => [0.75, '111827', 6], 'after' => 2],
                'name' => ['size' => 20, 'caps' => true, 'spacing' => .02, 'color' => '111827'],
                'headline' => ['size' => 10, 'color' => '374151'],
                'contact' => ['size' => 8.4, 'color' => '374151', 'sepColor' => '9ca3af'],
                'heading' => ['size' => 10, 'color' => '111827', 'border' => [0.9, 'accent', 2], 'after' => 5, 'spacing' => .04],
                'title' => ['size' => 9.4],
                'side' => ['width' => 62, 'gap' => 7],
            ],
            'contrast' => [
                'margins' => [15, 16, 15, 0],
                'heading' => ['color' => '33373c', 'bold' => false, 'size' => 11, 'caps' => false, 'spacing' => .02, 'border' => [0.75, '4b5563', 3]],
                'date' => ['italic' => true],
                'org' => ['italic' => true],
                'side' => ['width' => 64, 'padL' => 9, 'padR' => 9, 'gap' => 10, 'dark' => true,
                    'name' => ['size' => 18, 'color' => 'ffffff', 'caps' => true, 'spacing' => .02, 'align' => 'center'],
                    'headline' => ['color' => 'e5e7eb', 'size' => 10, 'bold' => false, 'align' => 'center', 'after' => 12],
                    'contactColor' => 'ffffff', 'contactSize' => 8.4, 'text' => 'ffffff', 'sectionBefore' => 13,
                    'heading' => ['color' => 'ffffff', 'border' => [0.75, 'ffffff', 3], 'size' => 10, 'spacing' => .06, 'caps' => true, 'bold' => true],
                    'plainSkills' => true],
                'paint' => ['strip' => [64, 'accent']],
            ],
            'creative' => [
                'margins' => [15, 16, 15, 0],
                'heading' => ['color' => 'accent'],
                'side' => ['width' => 64, 'padL' => 11, 'padR' => 9, 'gap' => 7,
                    'name' => ['size' => 19, 'color' => 'accent'],
                    'headline' => ['color' => '0b1a3d', 'size' => 10.5, 'after' => 8],
                    'contactColor' => '334155', 'contactSize' => 8.4, 'skillSize' => 8.8,
                    'heading' => ['border' => [0.75, 'accent', 3], 'size' => 9.4]],
                'paint' => ['strip' => [64, 'accentSoft']],
            ],
        ];
    }

    public static function for(array $template, array $settings): array
    {
        $t = array_replace_recursive(self::BASE, self::overrides()[$template['slug']] ?? []);
        $accent = ltrim($settings['accent'], '#');
        $tokens = [
            'accent' => $accent,
            'accentSoft' => ltrim(ResumeRenderer::mix('#' . $accent, 0.9), '#'),
            'accentMid' => ltrim(ResumeRenderer::mix('#' . $accent, 0.75), '#'),
            'accent2' => ltrim($template['accent2'] ?? $accent, '#'),
        ];
        array_walk_recursive($t, function (&$v) use ($tokens) {
            if (is_string($v) && isset($tokens[$v])) {
                $v = $tokens[$v];
            }
        });

        $serif = $settings['font'] === 'serif';
        $t['font'] = $serif ? 'Source Serif 4' : 'Inter';
        $t['headingFont'] = (in_array($template['slug'], ['editorial', 'executive'], true) || $template['heading_font'] === 'serif' || $serif) ? 'Source Serif 4' : 'Inter';
        $t['scale'] = ['compact' => 0.92, 'normal' => 1.0, 'relaxed' => 1.08][$settings['density']] ?? 1.0;
        $t['size'] *= $t['scale'];
        $t['section']['before'] *= $t['scale'];
        $t['entryGap'] *= $t['scale'];
        return $t;
    }
}
