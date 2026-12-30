<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Rule-based Job Match engine (spec §2.3, JOB-02..05).
 *
 * analyze(): extracts requirements from a job description (dictionary skills with importance,
 *            years of experience, degree, seniority, responsibilities).
 * match():   compares them to Career DNA. Every "supported" item cites the profile entry that
 *            evidences it; nothing is ever inferred from the job description alone.
 */
final class JobMatcher
{
    private static ?array $dictionary = null;

    private const REQUIRED_HEADINGS = '/^(requirements?|qualifications?|minimum qualifications|basic qualifications|what you(\'| wi)ll need|what we(\'re| are) looking for|you have|must[- ]haves?|essential( criteria| skills)?|key requirements|skills( and| &) experience|about you|who you are)\b/i';
    private const PREFERRED_HEADINGS = '/^(preferred( qualifications)?|nice[- ]to[- ]haves?|bonus( points)?|desirable( criteria| skills)?|good to have|it would be great if|pluses|additional qualifications)\b/i';
    private const RESP_HEADINGS = '/^(responsibilities|key responsibilities|what you(\'| wi)ll do|the role|your role|duties|day[- ]to[- ]day|role overview|in this role)\b/i';

    public static function dictionary(): array
    {
        if (self::$dictionary === null) {
            $raw = json_decode((string) file_get_contents(base_path('resources/data/skills.json')), true) ?: [];
            self::$dictionary = array_map(fn ($s) => [
                'name' => $s['name'],
                'family' => $s['family'] ?? 'general',
                'terms' => array_values(array_unique(array_merge([$s['name']], $s['aliases'] ?? []))),
            ], $raw);
        }
        return self::$dictionary;
    }

    /**
     * The user's own vocabulary: their skills (with "also known as" names) and the tools on their roles and
     * projects. Merged into the dictionary so a job ad's mention of something the user has is never missed.
     * @return list<array{name:string, family:string, terms:list<string>}>
     */
    public static function personalTerms(array $dna): array
    {
        $byName = [];
        foreach (self::dictionary() as $d) {
            foreach ($d['terms'] as $t) {
                $byName[mb_strtolower($t)] = $d;
            }
        }
        $out = [];
        $add = function (string $name, array $aliases) use (&$out, $byName): void {
            $name = trim($name);
            if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
                return;
            }
            $known = $byName[mb_strtolower($name)] ?? null;
            $key = mb_strtolower($known['name'] ?? $name);
            $entry = $out[$key] ?? ($known ?? ['name' => $name, 'family' => 'custom', 'terms' => [$name]]);
            foreach ($aliases as $a) {
                $a = trim($a);
                if (mb_strlen($a) >= 2 && mb_strlen($a) <= 60 && !in_array(mb_strtolower($a), array_map('mb_strtolower', $entry['terms']), true)) {
                    $entry['terms'][] = $a;
                }
            }
            $out[$key] = $entry;
        };
        foreach ($dna['skills'] ?? [] as $sk) {
            $add((string) $sk['name'], array_filter(array_map('trim', explode(',', (string) ($sk['aliases'] ?? '')))));
        }
        foreach (array_merge($dna['experience'] ?? [], $dna['projects'] ?? []) as $row) {
            foreach ($row['technologies'] ?? [] as $t) {
                $add((string) $t, []);
            }
        }
        return array_values($out);
    }

    /** The dictionary with extra entries merged in (same name, ignoring case: the extra entry wins). */
    private static function merged(array $extra): array
    {
        if (!$extra) {
            return self::dictionary();
        }
        static $cache = [];
        $key = md5(serialize($extra));
        if (!isset($cache[$key])) {
            $all = [];
            foreach (self::dictionary() as $d) {
                $all[mb_strtolower($d['name'])] = $d;
            }
            foreach ($extra as $e) {
                $all[mb_strtolower($e['name'])] = $e;
            }
            $cache = [$key => array_values($all)]; // keep one entry: a request handles one user
        }
        return $cache[$key];
    }

    /** Find dictionary skills in free text. Short names (≤2 chars like "C", "R", "Go") need exact-case matches. */
    public static function findSkills(string $text, array $extra = []): array
    {
        $found = [];
        foreach (self::merged($extra) as $skill) {
            foreach ($skill['terms'] as $term) {
                if (mb_strlen($term) <= 2 || in_array($term, ['Go', 'Swift', 'Lean', 'Rust', 'Dart', 'Chef', 'Puppet', 'Make'], true)) {
                    $hit = (bool) preg_match('/(?<![\p{L}\p{N}+#.])' . preg_quote($term, '/') . '(?![\p{L}\p{N}+#])/u', $text);
                } else {
                    $hit = TextUtil::containsTerm($text, $term);
                }
                if ($hit) {
                    $found[$skill['name']] = $skill;
                    break;
                }
            }
        }
        return $found;
    }

    public static function analyze(string $description, string $title = '', array $extra = []): array
    {
        $lines = preg_split('/\R/u', $description) ?: [];
        $mode = 'general';
        $tagged = [];
        $responsibilities = [];
        foreach ($lines as $line) {
            $t = trim(preg_replace('/^\s*([•▪◦●\-\*–·]|\d+[.)])\s*/u', '', $line) ?? '');
            if ($t === '') {
                continue;
            }
            $heading = rtrim($t, ':');
            // "Nice to have: Purview, Fabric" is a heading with its content on the same line: the content counts,
            // with that heading's importance for this line only.
            if (preg_match('/^([^:]{2,60}):\s*(\S.*)$/u', $t, $inline)) {
                $mode0 = match (true) {
                    (bool) preg_match(self::REQUIRED_HEADINGS, $inline[1]) => 'required',
                    (bool) preg_match(self::PREFERRED_HEADINGS, $inline[1]) => 'preferred',
                    (bool) preg_match('/^(benefits|what we offer|perks|about us|about the company|why join|compensation|how to apply)\b/i', $inline[1]) => 'other',
                    default => null,
                };
                if ($mode0 !== null) {
                    $tagged[] = [$inline[2], $mode0];
                    continue;
                }
            }
            if (mb_strlen($heading) < 60) {
                if (preg_match(self::REQUIRED_HEADINGS, $heading)) { $mode = 'required'; continue; }
                if (preg_match(self::PREFERRED_HEADINGS, $heading)) { $mode = 'preferred'; continue; }
                if (preg_match(self::RESP_HEADINGS, $heading)) { $mode = 'responsibilities'; continue; }
                if (preg_match('/^(benefits|what we offer|perks|about us|about the company|why join|compensation|how to apply)\b/i', $heading)) { $mode = 'other'; continue; }
            }
            $lineMode = $mode;
            if (preg_match('/\b(nice to have|preferred|is a plus|a plus|bonus|desirable|advantageous|ideally)\b/i', $t)) {
                $lineMode = 'preferred';
            } elseif (preg_match('/\b(must|required|essential|mandatory|minimum|at least)\b/i', $t)) {
                $lineMode = 'required';
            }
            if ($mode === 'responsibilities' && count($responsibilities) < 10 && TextUtil::words($t) >= 4) {
                $responsibilities[] = $t;
            }
            $tagged[] = [$t, $lineMode];
        }

        $skills = [];
        foreach ($tagged as [$text, $lineMode]) {
            if ($lineMode === 'other') {
                continue;
            }
            foreach (self::findSkills($text, $extra) as $name => $skill) {
                $importance = match ($lineMode) {
                    'required' => 'required',
                    'preferred' => 'preferred',
                    default => 'mentioned',
                };
                $rank = ['required' => 3, 'mentioned' => 2, 'preferred' => 1];
                if (!isset($skills[$name]) || $rank[$importance] > $rank[$skills[$name]['importance']]) {
                    $skills[$name] = ['name' => $name, 'family' => $skill['family'], 'terms' => $skill['terms'], 'importance' => $importance, 'context' => str_limit($text, 140)];
                }
            }
        }

        $full = $title . "\n" . $description;
        $years = null;
        if (preg_match_all('/(\d{1,2})\s*\+?\s*(?:-\s*\d{1,2}\s*)?(?:years?|yrs?)(?:\s+of)?(?:\s+[\w-]+){0,4}?\s+experience/i', $full, $m)) {
            $years = max(array_map('intval', $m[1]));
        }
        $degree = null;
        if (preg_match('/\b(ph\.?d|doctorate)\b/i', $full)) {
            $degree = 'doctorate';
        } elseif (preg_match('/\b(master\'?s?|msc|m\.sc|mba|ma)\b(?=[^.\n]{0,60}\b(degree|in|or)\b)|\bmaster\'?s degree\b/i', $full)) {
            $degree = 'master';
        } elseif (preg_match('/\b(bachelor\'?s?|bsc|b\.sc|ba|beng|b\.e\.?|degree)\b/i', $full)) {
            $degree = 'bachelor';
        }
        $seniority = match (true) {
            (bool) preg_match('/\b(chief|vp|vice president|director|head of)\b/i', $title ?: $full) => 'executive',
            (bool) preg_match('/\b(principal|staff|lead)\b/i', $title ?: $full) => 'lead',
            (bool) preg_match('/\bsenior|sr\.?\b/i', $title ?: $full) => 'senior',
            (bool) preg_match('/\b(junior|jr\.?|graduate|entry[- ]level|intern(ship)?|trainee)\b/i', $title ?: $full) => 'entry',
            default => 'mid',
        };

        return [
            'title' => $title,
            'skills' => array_values($skills),
            'years_required' => $years,
            'degree' => $degree,
            'seniority' => $seniority,
            'responsibilities' => $responsibilities,
            'word_count' => TextUtil::words($description),
        ];
    }

    /**
     * Adds requirements found outside the dictionary (picked by the user from AI suggestions) to an analysis.
     * @param list<array{name:string, importance:string, context:string, terms?:list<string>}> $extra
     */
    public static function withExtraRequirements(array $analysis, array $extra): array
    {
        $have = [];
        foreach ($analysis['skills'] as $s) {
            foreach ($s['terms'] as $t) {
                $have[mb_strtolower($t)] = true;
            }
        }
        foreach ($extra as $r) {
            $terms = array_values(array_unique(array_merge([$r['name']], $r['terms'] ?? [])));
            if (array_filter($terms, fn ($t) => isset($have[mb_strtolower($t)]))) {
                continue; // already found by the automatic check
            }
            $analysis['skills'][] = ['name' => $r['name'], 'family' => 'custom', 'terms' => $terms, 'importance' => in_array($r['importance'], ['required', 'preferred', 'mentioned'], true) ? $r['importance'] : 'mentioned', 'context' => (string) $r['context'], 'source' => 'ai'];
            foreach ($terms as $t) {
                $have[mb_strtolower($t)] = true;
            }
        }
        return $analysis;
    }

    /** True when $quote (at least 6 characters) appears in $text, ignoring case, spacing and quote/dash styles. */
    public static function quoteInText(string $quote, string $text): bool
    {
        $norm = fn (string $s) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', strtr($s, ['’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '•' => ' '])) ?? ''));
        $q = rtrim($norm($quote), ' .,;:');
        return mb_strlen($q) >= 6 && str_contains($norm($text), $q);
    }

    /** Evidence sources from Career DNA, each with a human-readable reference. */
    public static function evidenceSources(array $dna): array
    {
        $sources = [];
        foreach ($dna['experience'] as $e) {
            $ref = $e['job_title'] . ' — ' . $e['employer'];
            $sources[] = ['kind' => 'experience', 'id' => (int) $e['id'], 'ref' => $ref, 'strength' => 'strong', 'text' => $e['job_title'] . "\n" . $e['description'] . "\n" . implode(', ', $e['technologies'])];
            foreach ($e['bullets'] as $b) {
                $sources[] = ['kind' => 'bullet', 'id' => (int) $b['id'], 'parent' => (int) $e['id'], 'ref' => $ref, 'strength' => 'strong', 'text' => $b['bullet_text']];
            }
        }
        foreach ($dna['projects'] as $p) {
            $sources[] = ['kind' => 'project', 'id' => (int) $p['id'], 'ref' => 'Project: ' . $p['name'], 'strength' => 'strong', 'text' => $p['name'] . "\n" . $p['description'] . "\n" . implode(', ', $p['technologies'])];
        }
        foreach ($dna['certifications'] as $c) {
            $sources[] = ['kind' => 'certification', 'id' => (int) $c['id'], 'ref' => 'Certification: ' . $c['name'], 'strength' => 'strong', 'text' => $c['name'] . ' ' . $c['issuer']];
        }
        foreach ($dna['education'] as $ed) {
            $sources[] = ['kind' => 'education', 'id' => (int) $ed['id'], 'ref' => 'Education: ' . trim($ed['qualification'] . ' ' . $ed['field_of_study']), 'strength' => 'strong', 'text' => $ed['qualification'] . ' ' . $ed['field_of_study'] . "\n" . $ed['details']];
        }
        foreach ($dna['volunteering'] as $v) {
            $sources[] = ['kind' => 'volunteering', 'id' => (int) $v['id'], 'ref' => 'Volunteering: ' . $v['role'], 'strength' => 'strong', 'text' => $v['role'] . "\n" . $v['description']];
        }
        foreach ($dna['languages'] as $l) {
            $sources[] = ['kind' => 'language', 'id' => (int) $l['id'], 'ref' => 'Languages: ' . $l['name'] . ($l['level'] ? ' (' . $l['level'] . ')' : ''), 'strength' => 'strong', 'text' => $l['name']];
        }
        foreach ($dna['skills'] as $s) {
            $sources[] = ['kind' => 'skill', 'id' => (int) $s['id'], 'ref' => 'Listed skill: ' . $s['name'], 'strength' => 'listed', 'text' => $s['name']];
        }
        $p = $dna['profile'];
        $sources[] = ['kind' => 'summary', 'id' => (int) $p['id'], 'ref' => 'Summary / headline', 'strength' => 'mentioned', 'text' => $p['headline'] . "\n" . $p['summary']];
        return $sources;
    }

    public static function match(array $analysis, array $dna): array
    {
        $sources = self::evidenceSources($dna);
        $personal = self::personalTerms($dna);
        $profileFamilies = [];
        foreach ($sources as $src) {
            if ($src['strength'] === 'strong') {
                foreach (self::findSkills($src['text'], $personal) as $name => $sk) {
                    $profileFamilies[$sk['family']][$name] = true;
                }
            }
        }

        $items = [];
        foreach ($analysis['skills'] as $req) {
            $evidence = [];
            $listed = [];
            $mentioned = [];
            foreach ($sources as $src) {
                foreach ($req['terms'] as $term) {
                    $hit = mb_strlen($term) <= 2 ? (bool) preg_match('/(?<![\p{L}\p{N}+#.])' . preg_quote($term, '/') . '(?![\p{L}\p{N}+#])/u', $src['text']) : TextUtil::containsTerm($src['text'], $term);
                    if ($hit) {
                        $entry = ['ref' => $src['ref'], 'kind' => $src['kind'], 'id' => $src['id'], 'excerpt' => str_limit(trim($src['text']), 140)];
                        match ($src['strength']) {
                            'strong' => $evidence[$src['ref'] . '|' . $src['kind']] = $entry,
                            'listed' => $listed[$src['ref']] = ['excerpt' => ''] + $entry,
                            default => $mentioned[] = $src['ref'],
                        };
                        break;
                    }
                }
            }
            $isListed = false;
            if ($evidence) {
                $status = 'supported';
                $explanation = 'Evidenced in ' . count($evidence) . ' profile ' . (count($evidence) === 1 ? 'entry' : 'entries') . ($listed ? ' and in your Skills list.' : '.');
            } elseif ($listed) {
                // A skill in the Skills section is a real match (ATS systems read that section too).
                $status = 'supported';
                $isListed = true;
                $evidence = array_values($listed);
                $explanation = 'In your Skills list. To make it stronger, show it in a role or project where you used it.';
            } elseif ($mentioned) {
                $status = 'partial';
                $explanation = 'Mentioned in your summary or headline, but not in your Skills list or any role, project or certification. Add it where you used it, if you have.';
            } else {
                // "custom" (the user's own tools, or requirements outside the dictionary) is not a real family.
                $related = $req['family'] === 'custom' ? [] : array_keys(array_diff_key($profileFamilies[$req['family']] ?? [], [$req['name'] => true]));
                if ($related) {
                    $status = 'partial';
                    $explanation = 'Not found directly. Related experience: ' . implode(', ', array_slice($related, 0, 4)) . '. Only mention it if you genuinely have it.';
                } else {
                    $status = 'gap';
                    $explanation = 'Not found in your profile. Do not add it unless you have real experience with it.';
                }
            }
            $items[] = [
                'requirement' => $req['name'],
                'type' => 'skill',
                'importance' => $req['importance'],
                'status' => $status,
                'listed' => $isListed,
                'source' => $req['source'] ?? 'check',
                'explanation' => $explanation,
                'evidence' => array_values($evidence),
                'context' => $req['context'],
            ];
        }

        // Years of experience — computed from dated roles with overlaps merged.
        if ($analysis['years_required']) {
            $have = self::yearsOfExperience($dna['experience']);
            $need = (int) $analysis['years_required'];
            $items[] = [
                'requirement' => "$need+ years of experience",
                'type' => 'experience',
                'importance' => 'required',
                'status' => $have >= $need ? 'supported' : ($have >= $need * 0.7 ? 'partial' : 'gap'),
                'explanation' => sprintf('Your dated roles add up to about %s years (overlaps counted once).', rtrim(rtrim(number_format($have, 1), '0'), '.')),
                'evidence' => [],
                'context' => '',
            ];
        }
        if ($analysis['degree']) {
            $levels = ['bachelor' => 1, 'master' => 2, 'doctorate' => 3];
            $best = 0;
            $bestRef = null;
            foreach ($dna['education'] as $ed) {
                $q = mb_strtolower($ed['qualification'] . ' ' . $ed['field_of_study']);
                $lvl = match (true) {
                    (bool) preg_match('/ph\.?d|doctor/', $q) => 3,
                    (bool) preg_match('/master|msc|m\.sc|mba|\bma\b|meng|mphil/', $q) => 2,
                    (bool) preg_match('/bachelor|bsc|b\.sc|\bba\b|beng|b\.e|b\.tech|btech|degree|honours/', $q) => 1,
                    default => 0,
                };
                if ($lvl > $best) {
                    $best = $lvl;
                    $bestRef = 'Education: ' . trim($ed['qualification'] . ' ' . $ed['field_of_study']);
                }
            }
            $need = $levels[$analysis['degree']];
            $items[] = [
                'requirement' => ucfirst($analysis['degree']) . ($analysis['degree'] === 'doctorate' ? '' : "'s degree") . ' (or as stated)',
                'type' => 'education',
                'importance' => 'required',
                'status' => $best >= $need ? 'supported' : ($best > 0 ? 'partial' : 'gap'),
                'explanation' => $bestRef ? "Highest recognised qualification: $bestRef." : 'No degree-level qualification recognised in your education entries.',
                'evidence' => $bestRef ? [['ref' => $bestRef, 'kind' => 'education', 'id' => 0, 'excerpt' => '']] : [],
                'context' => '',
            ];
        }

        // Transparent coverage indicator: weights and statuses are shown to the user.
        $weights = ['required' => 1.0, 'mentioned' => 0.75, 'preferred' => 0.5];
        $credit = ['supported' => 1.0, 'partial' => 0.5, 'gap' => 0.0];
        $total = $earned = 0.0;
        foreach ($items as $it) {
            $total += $weights[$it['importance']];
            $earned += $weights[$it['importance']] * $credit[$it['status']];
        }
        $score = $total > 0 ? (int) round($earned / $total * 100) : 0;

        $counts = ['supported' => 0, 'partial' => 0, 'gap' => 0];
        foreach ($items as $it) {
            $counts[$it['status']]++;
        }

        return [
            'items' => $items,
            'counts' => $counts,
            'coverage' => $score,
            'coverage_method' => 'Each identified requirement is weighted (required ×1, mentioned ×0.75, preferred ×0.5) and credited 100% if it is in your Skills list or shown in a role, project, certification or education entry, 50% if only mentioned in your summary or related experience was found, 0% if not found. It measures content coverage — it does not predict hiring outcomes.',
            'achievements' => self::recommendAchievements($analysis, $dna),
            'suggestions' => self::suggestions($items, $analysis, $dna),
        ];
    }

    /**
     * How well one resume version (its visible sections and entries only) covers a job's requirements.
     * The resume is read as a profile and scored by match(), so the number means the same as the profile's.
     */
    public static function matchContent(array $analysis, array $content): array
    {
        $dna = ['profile' => ['id' => 0, 'headline' => (string) ($content['contact']['headline'] ?? ''), 'summary' => ''],
            'experience' => [], 'projects' => [], 'certifications' => [], 'education' => [], 'volunteering' => [], 'languages' => [], 'skills' => []];
        $n = 0;
        foreach ((array) ($content['sections'] ?? []) as $s) {
            if (empty($s['visible'])) {
                continue;
            }
            $type = (string) ($s['type'] ?? '');
            if ($type === 'summary') {
                $dna['profile']['summary'] = (string) ($s['text'] ?? '');
                continue;
            }
            foreach ((array) ($s['items'] ?? []) as $it) {
                if (array_key_exists('visible', $it) && !$it['visible']) {
                    continue;
                }
                $id = ++$n;
                $title = (string) ($it['title'] ?? '');
                $bullets = array_values(array_filter(array_map('strval', (array) ($it['bullets'] ?? []))));
                $tags = array_values(array_map('strval', (array) ($it['tags'] ?? [])));
                $desc = (string) ($it['description'] ?? '');
                switch ($type) {
                    case 'experience':
                        $dna['experience'][] = ['id' => $id, 'job_title' => $title, 'employer' => (string) ($it['org'] ?? ''), 'description' => $desc, 'technologies' => $tags,
                            'bullets' => array_map(fn ($b, $i) => ['id' => $id * 100 + $i, 'bullet_text' => $b], $bullets, array_keys($bullets)),
                            'start_date' => (string) ($it['start'] ?? ''), 'end_date' => (string) ($it['end'] ?? ''), 'is_current' => !empty($it['current'])];
                        break;
                    case 'projects':
                        $dna['projects'][] = ['id' => $id, 'name' => $title, 'description' => trim(($it['subtitle'] ?? '') . "\n" . $desc . "\n" . implode("\n", $bullets)), 'technologies' => $tags];
                        break;
                    case 'skills':
                        $dna['skills'][] = ['id' => $id, 'name' => $title];
                        break;
                    case 'education':
                        $dna['education'][] = ['id' => $id, 'qualification' => $title, 'field_of_study' => '', 'details' => trim($desc . "\n" . implode("\n", $bullets))];
                        break;
                    case 'certifications':
                        $dna['certifications'][] = ['id' => $id, 'name' => $title, 'issuer' => (string) ($it['org'] ?? '')];
                        break;
                    case 'languages':
                        $dna['languages'][] = ['id' => $id, 'name' => $title, 'level' => (string) ($it['subtitle'] ?? '')];
                        break;
                    default: // volunteering, awards, publications and custom sections: evidence written in the resume
                        $dna['volunteering'][] = ['id' => $id, 'role' => $title, 'description' => trim(($it['org'] ?? '') . "\n" . $desc . "\n" . implode("\n", $bullets) . "\n" . implode(', ', $tags))];
                }
            }
        }
        return self::match($analysis, $dna);
    }

    /** Rank existing bullets by how many requirement terms they evidence. */
    public static function recommendAchievements(array $analysis, array $dna): array
    {
        $scored = [];
        foreach ($dna['experience'] as $e) {
            foreach ($e['bullets'] as $b) {
                $score = self::relevance($b['bullet_text'], $analysis);
                if ($score['score'] > 0) {
                    $scored[] = ['text' => $b['bullet_text'], 'ref' => $e['job_title'] . ' — ' . $e['employer'], 'terms' => $score['terms'], 'score' => $score['score']];
                }
            }
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($scored, 0, 6);
    }

    /** @return array{score: float, terms: string[]} */
    public static function relevance(string $text, array $analysis): array
    {
        $w = ['required' => 1.0, 'mentioned' => 0.75, 'preferred' => 0.5];
        $score = 0.0;
        $terms = [];
        foreach ($analysis['skills'] as $req) {
            foreach ($req['terms'] as $term) {
                $hit = mb_strlen($term) <= 2 ? (bool) preg_match('/(?<![\p{L}\p{N}+#.])' . preg_quote($term, '/') . '(?![\p{L}\p{N}+#])/u', $text) : TextUtil::containsTerm($text, $term);
                if ($hit) {
                    $score += $w[$req['importance']];
                    $terms[] = $req['name'];
                    break;
                }
            }
        }
        return ['score' => $score, 'terms' => $terms];
    }

    /** Suggested changes, each with an explanation. Nothing here adds unsupported claims. */
    private static function suggestions(array $items, array $analysis, array $dna): array
    {
        $listedSkills = array_map(fn ($s) => mb_strtolower($s['name']), $dna['skills']);
        $out = [];
        $addSkills = [];
        foreach ($items as $it) {
            if ($it['type'] === 'skill' && $it['status'] === 'supported' && !in_array(mb_strtolower($it['requirement']), $listedSkills, true)) {
                $addSkills[] = $it['requirement'];
            }
        }
        if ($addSkills) {
            $out[] = [
                'key' => 'add_skills',
                'title' => 'Add evidenced skills to this version',
                'detail' => implode(', ', $addSkills),
                'value' => $addSkills,
                'why' => 'The job asks for these and your roles or projects already show them, but they are not in your skills list.',
                'default' => true,
            ];
        }
        $out[] = [
            'key' => 'reorder',
            'title' => 'Put the most relevant skills, projects and bullets first',
            'detail' => 'Chronological order of roles is kept; only ordering within sections changes.',
            'value' => true,
            'why' => 'Recruiters scan the top of each section first. Reordering uses only your existing content.',
            'default' => true,
        ];
        if ($analysis['title'] !== '') {
            $out[] = [
                'key' => 'headline',
                'title' => 'Use the target job title as your headline',
                'detail' => $analysis['title'],
                'value' => $analysis['title'],
                'why' => 'A headline that mirrors the role helps a reader connect your profile to the job. Only accept if it honestly describes you.',
                'default' => false,
            ];
        }
        // Missing or partial requirements are handled by the "Do you have this experience?" questions.
        return $out;
    }

    /** Total years across dated roles, merging overlaps. */
    public static function yearsOfExperience(array $experiences): float
    {
        $ranges = [];
        foreach ($experiences as $e) {
            if (!$e['start_date']) {
                continue;
            }
            $start = strtotime(substr($e['start_date'], 0, 7) . '-01');
            $end = $e['is_current'] || !$e['end_date'] ? time() : strtotime(substr($e['end_date'], 0, 7) . '-28');
            if ($start && $end && $end > $start) {
                $ranges[] = [$start, $end];
            }
        }
        usort($ranges, fn ($a, $b) => $a[0] <=> $b[0]);
        $total = 0;
        $cur = null;
        foreach ($ranges as $r) {
            if ($cur && $r[0] <= $cur[1]) {
                $cur[1] = max($cur[1], $r[1]);
            } else {
                if ($cur) {
                    $total += $cur[1] - $cur[0];
                }
                $cur = $r;
            }
        }
        if ($cur) {
            $total += $cur[1] - $cur[0];
        }
        return round($total / (365.25 * 86400), 1);
    }
}
