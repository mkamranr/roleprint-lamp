<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Template catalogue (spec §5.5). Metadata describes ATS risk and intended use (TMP-07).
 * `version` is stored with every snapshot so old resumes stay reproducible (TMP-08).
 */
final class Templates
{
    public static function all(): array
    {
        return [
            'meridian' => [
                'name' => 'Meridian', 'version' => 1, 'style' => 'Minimal single-column', 'use' => 'General professional',
                'ats_level' => 'strong', 'categories' => ['ats-safe', 'modern'], 'layout' => 'single',
                'default_accent' => '#1f5eff', 'default_font' => 'sans',
                'description' => 'Clean hierarchy with a thin accent rule. Our default for most applications.',
            ],
            'executive' => [
                'name' => 'Executive', 'version' => 1, 'style' => 'Formal, high-density', 'use' => 'Senior leadership',
                'ats_level' => 'strong', 'categories' => ['ats-safe', 'executive'], 'layout' => 'single',
                'default_accent' => '#0b1a3d', 'default_font' => 'serif',
                'description' => 'Centred name, serif typography and compact spacing for long careers.',
            ],
            'modern-classic' => [
                'name' => 'Modern Classic', 'version' => 1, 'style' => 'Contemporary typography, single-column', 'use' => 'General roles',
                'ats_level' => 'strong', 'categories' => ['ats-safe', 'modern'], 'layout' => 'single',
                'default_accent' => '#0f766e', 'default_font' => 'sans',
                'description' => 'Bold name, tinted section headings and generous whitespace.',
            ],
            'technical' => [
                'name' => 'Technical', 'version' => 1, 'style' => 'Skills and projects emphasised', 'use' => 'Engineering / IT',
                'ats_level' => 'strong', 'categories' => ['ats-safe', 'technical'], 'layout' => 'single',
                'default_accent' => '#2563eb', 'default_font' => 'sans',
                'description' => 'Skills grouped by category up front; tools listed under each role.',
            ],
            'graduate' => [
                'name' => 'Graduate', 'version' => 1, 'style' => 'Education and projects emphasised', 'use' => 'Students / new graduates',
                'ats_level' => 'strong', 'categories' => ['ats-safe', 'graduate'], 'layout' => 'single',
                'default_accent' => '#7c3aed', 'default_font' => 'sans',
                'description' => 'Puts education and projects first when work history is short.',
            ],
            'compact' => [
                'name' => 'Compact', 'version' => 1, 'style' => 'Space-efficient single-column', 'use' => 'Experienced candidates',
                'ats_level' => 'strong', 'categories' => ['ats-safe', 'executive'], 'layout' => 'single',
                'default_accent' => '#334155', 'default_font' => 'sans',
                'description' => 'Tighter spacing and inline metadata to keep long histories to two pages.',
            ],
            'editorial' => [
                'name' => 'Editorial', 'version' => 1, 'style' => 'Distinctive typography, subtle accent', 'use' => 'Direct sharing / portfolio',
                'ats_level' => 'moderate', 'categories' => ['modern', 'creative'], 'layout' => 'single',
                'default_accent' => '#b45309', 'default_font' => 'serif',
                'description' => 'Large serif name and small-caps headings. Best when a person reads it first.',
            ],
            'banner' => [
                'name' => 'Banner', 'version' => 1, 'style' => 'Coloured header band, single column', 'use' => 'Senior and technical roles',
                'ats_level' => 'strong', 'categories' => ['ats-safe', 'modern', 'executive'], 'layout' => 'single',
                'default_accent' => '#0b4a87', 'default_font' => 'sans',
                'header' => 'band', 'icons' => true, 'skills' => 'grid2', 'entry' => 'stacked',
                'description' => 'Name and contact details on a solid colour band, then one clear column. The band is real text, so it still parses.',
            ],
            'prime' => [
                'name' => 'Prime', 'version' => 1, 'style' => 'Centred classic, single column', 'use' => 'Finance, law, consulting',
                'ats_level' => 'strong', 'categories' => ['ats-safe', 'executive'], 'layout' => 'single',
                'default_accent' => '#111827', 'default_font' => 'sans',
                'header' => 'centered', 'icons' => true, 'skills' => 'comma', 'entry' => 'org-line',
                'description' => 'Centred name over a strong rule, bold uppercase headings and dates aligned right. Very safe for online forms.',
            ],
            'horizon' => [
                'name' => 'Horizon', 'version' => 1, 'style' => 'Airy, letter-spaced, single column', 'use' => 'General professional',
                'ats_level' => 'strong', 'categories' => ['ats-safe', 'modern'], 'layout' => 'single',
                'default_accent' => '#3f3f46', 'default_font' => 'sans',
                'header' => 'bar', 'skills' => 'grid4', 'entry' => 'pipe',
                'description' => 'Light, spaced-out name, a tinted contact bar and skills in a neat grid.',
            ],
            'summit' => [
                'name' => 'Summit', 'version' => 1, 'style' => 'Bold headings, icon details, single column', 'use' => 'Technology and engineering',
                'ats_level' => 'strong', 'categories' => ['ats-safe', 'modern', 'technical'], 'layout' => 'single',
                'default_accent' => '#3b63e0', 'default_font' => 'sans',
                'header' => 'stack', 'icons' => true, 'icon_color' => 'accent', 'skills' => 'comma', 'entry' => 'card',
                'grid_sections' => ['certifications', 'awards'], 'languages' => 'dots',
                'description' => 'Large name, heavy uppercase headings over a strong rule, the company in colour and dates and places with small icons. Courses and languages sit in three neat columns.',
            ],
            'atlas' => [
                'name' => 'Atlas', 'version' => 1, 'style' => 'Dates in a left column with a timeline', 'use' => 'Experienced professionals',
                'ats_level' => 'strong', 'categories' => ['ats-safe', 'modern', 'executive'], 'layout' => 'single',
                'default_accent' => '#14337a', 'accent2' => '#e8702a', 'default_font' => 'sans',
                'header' => 'stack', 'icons' => true, 'icon_color' => 'accent2', 'skills' => 'comma', 'entry' => 'dated',
                'grid_sections' => ['certifications', 'awards'], 'languages' => 'level',
                'description' => 'Uppercase name in navy with an orange title line. Dates and places run down the left beside a slim timeline, so the career story is easy to follow.',
            ],
            'aurora' => [
                'name' => 'Aurora', 'version' => 1, 'style' => 'Soft colour wash, main column with right panel', 'use' => 'Marketing, creative and people roles',
                'ats_level' => 'moderate', 'categories' => ['modern', 'creative'], 'layout' => 'sidebar-right', 'ats_alternative' => 'horizon',
                'default_accent' => '#5b57d1', 'default_font' => 'sans', 'heading_font' => 'serif',
                'header' => 'split', 'icons' => true, 'skills' => 'bullets', 'entry' => 'comma', 'summary_in_header' => true,
                'side' => ['types' => ['skills', 'languages', 'certifications', 'education', 'awards'], 'chars' => 32, 'lines' => 48],
                'paint' => ['gradient' => ['#f3effd', '#fcf7f4']],
                'description' => 'Gentle colour wash, large serif name and a right-hand panel for skills, education and languages.',
            ],
            'ledger' => [
                'name' => 'Ledger', 'version' => 1, 'style' => 'Bold, compact two-column', 'use' => 'Product, operations, management',
                'ats_level' => 'moderate', 'categories' => ['modern'], 'layout' => 'sidebar-right', 'ats_alternative' => 'prime',
                'default_accent' => '#111827', 'default_font' => 'sans',
                'header' => 'stack', 'icons' => true, 'skills' => 'bullets',
                'side' => ['types' => ['skills', 'education', 'certifications', 'awards', 'languages'], 'chars' => 36, 'lines' => 60],
                'description' => 'Strong uppercase name, thin rules and a narrow right column. Fits a lot on one page.',
            ],
            'contrast' => [
                'name' => 'Contrast', 'version' => 1, 'style' => 'Dark sidebar with timeline', 'use' => 'Direct sharing / portfolio',
                'ats_level' => 'lower', 'categories' => ['creative'], 'layout' => 'sidebar', 'ats_alternative' => 'prime',
                'default_accent' => '#33373c', 'default_font' => 'sans',
                'icons' => true, 'skills' => 'bullets', 'entry' => 'timeline',
                'side' => ['types' => ['skills', 'languages', 'education', 'certifications', 'awards'], 'chars' => 26, 'lines' => 46],
                'paint' => ['strip' => ['w' => 64, 'color' => 'accent']],
                'description' => 'Dark sidebar for contact, education and skills, with experience on a timeline. Use the ATS alternative for online forms.',
            ],
            'creative' => [
                'name' => 'Creative', 'version' => 1, 'style' => 'Visual two-column layout', 'use' => 'Creative roles / direct sharing',
                'ats_level' => 'lower', 'categories' => ['creative'], 'layout' => 'sidebar', 'ats_alternative' => 'meridian',
                'default_accent' => '#1f5eff', 'default_font' => 'sans',
                'side' => ['types' => ['skills', 'languages', 'certifications', 'awards'], 'chars' => 30, 'lines' => 54],
                'paint' => ['strip' => ['w' => 64, 'color' => 'soft']],
                'description' => 'Tinted sidebar for contact, skills and languages. Use the ATS alternative for online applications.',
            ],
        ];
    }

    /** Layout options every template has, so views and renderers never need isset() checks. */
    private const DEFAULTS = [
        'header' => 'stack', 'icons' => false, 'skills' => 'line', 'entry' => 'table', 'heading_font' => null,
        'summary_in_header' => false, 'side' => null, 'paint' => [],
        'icon_color' => null, 'accent2' => null, 'grid_sections' => [], 'languages' => null,
    ];

    public static function find(string $slug): ?array
    {
        $t = self::all()[$slug] ?? null;
        return $t ? ['slug' => $slug] + $t + self::DEFAULTS : null;
    }

    public static function isTwoColumn(?array $t): bool
    {
        return in_array($t['layout'] ?? '', ['sidebar', 'sidebar-right'], true);
    }

    public static function atsLabel(string $level): string
    {
        return match ($level) {
            'strong' => 'ATS-oriented layout',
            'moderate' => 'Moderate parsing risk',
            default => 'Higher parsing risk — use ATS alternative for online forms',
        };
    }

    /** Sections that the graduate template promotes to the top when present. */
    public static function preferredOrder(string $slug): ?array
    {
        return match ($slug) {
            'graduate' => ['summary', 'education', 'projects', 'experience', 'skills'],
            'technical' => ['summary', 'skills', 'experience', 'projects', 'education'],
            default => null,
        };
    }
}
