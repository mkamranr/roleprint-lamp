<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Pre-export review (spec §2.6, QA-01..08). Each check has a category, a level
 * (pass | info | warning | error) and plain-language guidance. No ATS guarantees.
 */
final class QualityChecker
{
    public static function run(array $content, ?array $matchReport = null): array
    {
        $content = ResumeBuilder::sanitize($content);
        $writing = json_decode((string) file_get_contents(base_path('resources/data/writing.json')), true) ?: [];
        $c = $content['contact'];
        $tpl = Templates::find($content['settings']['template']);
        $checks = [];
        $add = function (string $category, string $level, string $title, string $detail = '') use (&$checks) {
            $checks[] = compact('category', 'level', 'title', 'detail');
        };

        // Contact visibility
        $add('Contact information', $c['name'] ? 'pass' : 'error', $c['name'] ? 'Name is present' : 'Add your name');
        $add('Contact information', $c['email'] ? 'pass' : 'error', $c['email'] ? 'Email address is in the document body' : 'Add an email address so employers can reach you');
        $add('Contact information', $c['phone'] ? 'pass' : 'warning', $c['phone'] ? 'Phone number is present' : 'Consider adding a phone number');
        if ($c['email'] && !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) {
            $add('Contact information', 'error', 'Email address looks invalid', $c['email']);
        }

        // Sections & completeness
        $visible = array_filter($content['sections'], fn ($s) => $s['visible']);
        $byType = [];
        foreach ($visible as $s) {
            $byType[$s['type']] = $s;
        }
        $hasItems = fn ($t) => isset($byType[$t]) && count(array_filter($byType[$t]['items'] ?? [], fn ($i) => $i['visible'])) > 0;
        if (!$hasItems('experience') && !$hasItems('projects')) {
            $add('Content completeness', 'error', 'No experience or projects are visible', 'Add at least one role or project.');
        }
        $add('Content completeness', $hasItems('education') ? 'pass' : 'info', $hasItems('education') ? 'Education section included' : 'No education section', $hasItems('education') ? '' : 'Fine for some senior roles, but most employers expect it.');
        $add('Content completeness', $hasItems('skills') ? 'pass' : 'warning', $hasItems('skills') ? 'Skills section included' : 'Add a skills section — it helps both readers and parsers');
        $summary = $byType['summary']['text'] ?? '';
        if ($summary === '') {
            $add('Content completeness', 'info', 'No professional summary', 'A 2–4 sentence summary helps a reader understand your focus quickly.');
        } elseif (TextUtil::words($summary) > 110) {
            $add('Readability', 'warning', 'Summary is long (' . TextUtil::words($summary) . ' words)', 'Aim for roughly 40–90 words.');
        }
        foreach ($visible as $s) {
            if (isset($s['items']) && !array_filter($s['items'], fn ($i) => $i['visible'])) {
                $add('Section recognition', 'info', "“{$s['label']}” is visible but empty", 'It will be skipped in exports.');
            }
        }

        // Headings recognisable
        $standard = ['summary' => ['summary', 'profile', 'about', 'objective', 'statement'], 'experience' => ['experience', 'employment', 'work', 'career'], 'education' => ['education', 'academic', 'qualification'], 'skills' => ['skill', 'competenc', 'expertise', 'technolog'], 'projects' => ['project', 'portfolio'], 'certifications' => ['certif', 'licen', 'training', 'course'], 'languages' => ['language'], 'awards' => ['award', 'honour', 'honor', 'achievement'], 'volunteering' => ['volunt', 'community'], 'publications' => ['publication', 'research', 'paper']];
        foreach ($visible as $s) {
            $label = mb_strtolower($s['label']);
            $ok = false;
            foreach ($standard[$s['type']] ?? [] as $needle) {
                $ok = $ok || str_contains($label, $needle);
            }
            if (!$ok && isset($standard[$s['type']])) {
                $add('Heading clarity', 'warning', "Heading “{$s['label']}” may not be recognised", 'Automated systems look for conventional headings such as “' . ResumeBuilder::DEFAULT_LABELS[$s['type']] . '”.');
            }
        }
        $order = array_values(array_map(fn ($s) => $s['type'], array_filter($visible, fn ($s) => in_array($s['type'], ['experience', 'education'], true))));
        if ($order === ['education', 'experience'] && $hasItems('experience') && count($byType['experience']['items']) >= 3) {
            $add('Section recognition', 'info', 'Education appears before a substantial experience section', 'Experienced candidates usually lead with experience.');
        }

        // Dates
        $now = date('Y-m');
        $dateIssues = 0;
        $formats = [];
        foreach ($visible as $s) {
            foreach (array_filter($s['items'] ?? [], fn ($i) => $i['visible']) as $it) {
                if (in_array($s['type'], ['experience', 'education', 'volunteering'], true)) {
                    if (!$it['start'] && !$it['end'] && !$it['current']) {
                        $add('Date consistency', 'warning', "Missing dates: {$it['title']}", 'Readers and parsers expect a date range for each role.');
                        $dateIssues++;
                    }
                    if ($it['start'] && $it['end'] && $it['end'] < $it['start']) {
                        $add('Date consistency', 'error', "End date is before start date: {$it['title']}");
                        $dateIssues++;
                    }
                    if ($it['start'] > $now) {
                        $add('Date consistency', 'warning', "Start date is in the future: {$it['title']}");
                        $dateIssues++;
                    }
                    if ($s['type'] === 'experience' && $it['start'] && !$it['end'] && !$it['current']) {
                        $add('Date consistency', 'warning', "No end date and not marked current: {$it['title']}");
                        $dateIssues++;
                    }
                }
            }
        }
        if (isset($byType['experience'])) {
            $exps = array_values(array_filter($byType['experience']['items'], fn ($i) => $i['visible'] && $i['start']));
            usort($exps, fn ($a, $b) => strcmp($a['start'], $b['start']));
            for ($i = 1; $i < count($exps); $i++) {
                $prevEnd = $exps[$i - 1]['current'] ? $now : $exps[$i - 1]['end'];
                if ($prevEnd && self::monthsBetween($prevEnd, $exps[$i]['start']) > 6) {
                    $add('Date consistency', 'info', 'Gap of ' . self::monthsBetween($prevEnd, $exps[$i]['start']) . ' months before ' . $exps[$i]['title'], 'Gaps are normal. If relevant, you can briefly explain them (study, caregiving, travel, freelance work).');
                }
            }
            $sorted = array_map(fn ($i) => $i['start'], array_filter($byType['experience']['items'], fn ($i) => $i['visible'] && $i['start']));
            $desc = $sorted;
            rsort($desc);
            if (array_values($sorted) !== $desc && count($sorted) > 1) {
                $add('Date consistency', 'info', 'Roles are not in reverse-chronological order', 'Most readers expect the most recent role first.');
            }
        }
        if ($dateIssues === 0) {
            $add('Date consistency', 'pass', 'Dates are consistent and use one format (' . date($content['settings']['date_format'], mktime(0, 0, 0, 3, 1, 2024)) . ')');
        }

        // Writing quality: weak phrases, risky claims, duplicates, long bullets
        $allBullets = [];
        foreach ($visible as $s) {
            foreach (array_filter($s['items'] ?? [], fn ($i) => $i['visible']) as $it) {
                foreach ($it['bullets'] as $b) {
                    $allBullets[] = [$b, $it['title']];
                }
            }
        }
        $weakHits = [];
        foreach ($allBullets as [$b, $where]) {
            foreach ($writing['weak_phrases'] ?? [] as $w) {
                if (TextUtil::containsTerm($b, $w['phrase'])) {
                    $weakHits[$w['phrase']] = $w['hint'];
                }
            }
            if (TextUtil::words($b) > 40) {
                $add('Readability', 'info', 'Long bullet (' . TextUtil::words($b) . ' words) in ' . $where, str_limit($b, 120));
            }
        }
        foreach ($weakHits as $phrase => $hint) {
            $add('Readability', 'info', "Weak phrase: “{$phrase}”", $hint);
        }
        $fullText = Exporter::text($content);
        foreach ($writing['risky_claims'] ?? [] as $r) {
            if (TextUtil::containsTerm($fullText, $r['phrase'])) {
                $add('Unsupported claims', 'warning', "Broad claim: “{$r['phrase']}”", $r['hint']);
            }
        }
        $seen = [];
        foreach ($allBullets as [$b]) {
            $key = preg_replace('/[^a-z0-9]/', '', mb_strtolower($b));
            if (isset($seen[$key])) {
                $add('Readability', 'warning', 'Duplicate bullet', str_limit($b, 120));
            }
            $seen[$key] = true;
        }
        $starts = [];
        foreach ($allBullets as [$b]) {
            $first = mb_strtolower(strtok($b, ' ') ?: '');
            $starts[$first] = ($starts[$first] ?? 0) + 1;
        }
        foreach ($starts as $verb => $n) {
            if ($n >= 4 && mb_strlen($verb) > 2) {
                $add('Readability', 'info', "“" . ucfirst($verb) . "” starts $n bullets", 'Vary your action verbs.');
            }
        }
        $noMetric = count(array_filter($allBullets, fn ($x) => !preg_match('/\d/', $x[0])));
        if ($allBullets && $noMetric / count($allBullets) > 0.8) {
            $add('Readability', 'info', 'Few bullets show scale or results', 'Where you know them, add real numbers (volume, time saved, team size). Never estimate figures you cannot explain.');
        }

        // Layout risks
        $ats = $tpl['ats_level'];
        $add('Layout risks', $ats === 'strong' ? 'pass' : ($ats === 'moderate' ? 'info' : 'warning'), Templates::atsLabel($ats) . ' — ' . $tpl['name'],
            $ats === 'strong' ? 'Single column, standard headings, real text, contact details in the body.' : (Templates::isTwoColumn($tpl) ? 'Two-column layouts can be read out of order by some parsers. Use “' . Templates::find($tpl['ats_alternative'] ?? 'meridian')['name'] . '” for online application forms.' : 'Decorative typography may reduce parsing accuracy in some systems.'));

        // Length
        $words = TextUtil::words($fullText);
        $pages = max(1, (int) ceil($words / ($content['settings']['density'] === 'compact' ? 560 : 480)));
        $add('Page count', $pages <= 2 ? 'pass' : 'info', "Estimated length: about $pages page" . ($pages > 1 ? 's' : '') . " ($words words)", 'Exact page count is confirmed when you export to PDF.');

        // Keyword coverage
        if ($matchReport) {
            $cov = (int) $matchReport['coverage'];
            $add('Keyword coverage', $cov >= 70 ? 'pass' : ($cov >= 45 ? 'info' : 'warning'), "Job description coverage: $cov% of identified requirements are supported by your profile", $matchReport['coverage_method'] ?? '');
            $resumeText = TextUtil::normalize($fullText);
            foreach ($matchReport['items'] as $it) {
                if ($it['type'] === 'skill' && $it['status'] === 'supported' && $it['importance'] === 'required' && !TextUtil::containsTerm($resumeText, $it['requirement'])) {
                    $add('Keyword coverage', 'info', "“{$it['requirement']}” is evidenced in your profile but not visible in this version");
                }
                if ($it['type'] === 'skill' && $it['status'] === 'gap' && TextUtil::containsTerm($resumeText, $it['requirement'])) {
                    $add('Unsupported claims', 'warning', "“{$it['requirement']}” appears in this resume but has no supporting evidence in your profile");
                }
            }
        }

        $order = ['error' => 0, 'warning' => 1, 'info' => 2, 'pass' => 3];
        $counts = array_count_values(array_column($checks, 'level')) + ['error' => 0, 'warning' => 0, 'info' => 0, 'pass' => 0];
        $grouped = [];
        foreach ($checks as $ch) {
            $grouped[$ch['category']][] = $ch;
        }
        foreach ($grouped as &$list) {
            usort($list, fn ($a, $b) => $order[$a['level']] <=> $order[$b['level']]);
        }
        unset($list);
        return ['checks' => $checks, 'grouped' => $grouped, 'counts' => $counts, 'text' => $fullText, 'pages_estimate' => $pages];
    }

    private static function monthsBetween(string $a, string $b): int
    {
        [$ay, $am] = array_map('intval', explode('-', $a));
        [$by, $bm] = array_map('intval', explode('-', $b));
        return ($by - $ay) * 12 + ($bm - $am) - 1;
    }
}
