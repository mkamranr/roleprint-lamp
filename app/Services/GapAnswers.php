<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * "Do you have this experience?" — yes/no questions about the job's requirements that the profile does not
 * show yet. A "yes" becomes real profile evidence (a skill, the role or project where it was used, and
 * optionally an achievement in the user's own words), so tailoring and AI suggestions can then use it.
 * Nothing is ever added without the user's answer.
 */
final class GapAnswers
{
    public const MAX_QUESTIONS = 15;
    public const MAX_DETAIL = 300;

    /**
     * @param array<string, string> $previous earlier answers: requirement => 'yes' | 'no'
     * @return list<array{key:string, requirement:string, status:string, importance:string, question:string, hint:string, context:string, previous:?string}>
     */
    public static function questions(array $match, array $previous = []): array
    {
        $out = [];
        foreach ($match['items'] as $it) {
            // Gaps and partial matches, plus skills that are only in the Skills list (optional: "make it stronger").
            $listed = !empty($it['listed']);
            if ($it['type'] !== 'skill' || !($listed || in_array($it['status'], ['gap', 'partial'], true))) {
                continue;
            }
            $name = (string) $it['requirement'];
            $kind = self::kind($name);
            $question = match (true) {
                $kind === 'language' => "Do you speak $name at a working level?",
                $listed => "$name is in your Skills list. Did you use it in one of your roles or projects?",
                $kind === 'soft' => "Can you point to a role or project where you showed $name?",
                default => "Have you worked with $name?",
            };
            $out[] = [
                'key' => substr(md5(mb_strtolower($name)), 0, 10),
                'requirement' => $name,
                'kind' => $kind,
                'strengthen' => $listed,
                'status' => $it['status'],
                'importance' => (string) $it['importance'],
                'question' => $question,
                'hint' => $listed ? '' : (string) $it['explanation'],
                'context' => (string) ($it['context'] ?? ''),
                'previous' => $previous[mb_strtolower($name)] ?? null,
            ];
        }
        // Required first, then mentioned, then nice-to-have; within each, gaps before partial matches.
        $rank = ['required' => 0, 'mentioned' => 1, 'preferred' => 2];
        usort($out, fn ($a, $b) => [$rank[$a['importance']] ?? 1, $a['status'] !== 'gap'] <=> [$rank[$b['importance']] ?? 1, $b['status'] !== 'gap']);
        $gaps = array_values(array_filter($out, fn ($q) => !$q['strengthen']));
        $listed = array_values(array_filter($out, fn ($q) => $q['strengthen']));
        return array_merge(array_slice($gaps, 0, self::MAX_QUESTIONS), array_slice($listed, 0, self::MAX_QUESTIONS));
    }

    /**
     * A skill or tool the user typed themselves ("Add something else"), as a question answered yes, or null.
     * @return array{0: array, 1: array}|null [question, answer]
     */
    public static function custom(array $input): ?array
    {
        $name = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F<>]/u', ' ', (string) ($input['skill'] ?? '')) ?? '') ?? '');
        $name = mb_substr($name, 0, 80);
        if ($name === '') {
            return null;
        }
        $known = array_key_first(JobMatcher::findSkills($name));
        if ($known !== null && mb_strtolower($known) === mb_strtolower($name)) {
            $name = $known; // use the dictionary's spelling, e.g. "fastapi" -> "FastAPI"
        }
        return [['key' => 'custom', 'requirement' => $name, 'kind' => self::kind($name)], ['answer' => 'yes', 'where' => (string) ($input['where'] ?? 'skills'), 'detail' => (string) ($input['detail'] ?? '')]];
    }

    /** 'language' (spoken languages), 'soft' (leadership, communication…) or 'skill'. */
    public static function kind(string $name): string
    {
        $family = (string) (JobMatcher::findSkills($name)[$name]['family'] ?? '');
        return match ($family) {
            'languages-human' => 'language',
            'leadership', 'communication', 'core-competencies' => 'soft',
            default => 'skill',
        };
    }

    /** Roles and projects the user can say they used a skill in. @return array<string, string> */
    public static function places(array $dna): array
    {
        $out = [];
        foreach ($dna['experience'] as $e) {
            $out['exp:' . $e['id']] = $e['job_title'] . ' — ' . $e['employer'];
        }
        foreach ($dna['projects'] as $p) {
            $out['proj:' . $p['id']] = 'Project: ' . $p['name'];
        }
        $out['skills'] = 'Add to my skills list only';
        return $out;
    }

    /**
     * Applies the user's answers to their master profile.
     * @param array<string, array{answer?:string, where?:string, detail?:string}> $answers keyed by question key
     * @param list<array> $questions the questions shown (answers for anything else are ignored)
     * @return array{yes:list<string>, no:list<string>, skills:int, bullets:int, tools:int}
     */
    public static function apply(int $uid, array $answers, array $questions): array
    {
        $dna = ProfileRepository::load($uid);
        $profileId = (int) $dna['profile']['id'];
        $places = self::places($dna);
        $result = ['yes' => [], 'no' => [], 'skills' => 0, 'bullets' => 0, 'tools' => 0, 'lines' => []];
        $byKey = array_column($questions, null, 'key');

        Database::transaction(function () use ($uid, $answers, $byKey, $dna, $profileId, $places, &$result) {
            $skills = array_map(fn ($s) => mb_strtolower($s['name']), $dna['skills']);
            $exp = array_column($dna['experience'], null, 'id');
            $proj = array_column($dna['projects'], null, 'id');
            foreach ($answers as $key => $a) {
                $q = $byKey[$key] ?? null;
                $answer = (string) ($a['answer'] ?? '');
                if (!$q || !in_array($answer, ['yes', 'no'], true)) {
                    continue;
                }
                $name = $q['requirement'];
                if ($answer === 'no') {
                    $result['no'][] = $name;
                    continue;
                }
                $result['yes'][] = $name;
                if (($q['kind'] ?? self::kind($name)) === 'language') {
                    // A spoken language belongs in Languages, with the level in the user's words if they gave one.
                    $level = mb_substr(trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]/u', ' ', (string) ($a['detail'] ?? '')) ?? '') ?? ''), 0, 40);
                    if (!in_array(mb_strtolower($name), array_map(fn ($l) => mb_strtolower($l['name']), $dna['languages']), true)) {
                        Database::insert('languages', ['user_id' => $uid, 'profile_id' => $profileId, 'name' => mb_substr($name, 0, 60), 'level' => $level !== '' ? $level : null,
                            'sort_order' => ProfileRepository::nextSort('languages', $uid, $profileId), 'created_at' => now(), 'updated_at' => now()]);
                        $dna['languages'][] = ['name' => $name];
                        $result['skills']++;
                    }
                    continue;
                }
                if (!in_array(mb_strtolower($name), $skills, true)) {
                    $family = JobMatcher::findSkills($name)[$name]['family'] ?? null;
                    Database::insert('skills', ['user_id' => $uid, 'profile_id' => $profileId, 'name' => mb_substr($name, 0, 80), 'category' => $family ? ucfirst((string) $family) : null,
                        'sort_order' => ProfileRepository::nextSort('skills', $uid, $profileId), 'created_at' => now(), 'updated_at' => now()]);
                    $skills[] = mb_strtolower($name);
                    $result['skills']++;
                }
                $where = (string) ($a['where'] ?? 'skills');
                $where = isset($places[$where]) ? $where : 'skills';
                $detail = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]/u', ' ', (string) ($a['detail'] ?? '')) ?? '') ?? '');
                $detail = mb_substr($detail, 0, self::MAX_DETAIL);
                if (str_starts_with($where, 'exp:')) {
                    $id = (int) substr($where, 4);
                    $tech = $exp[$id]['technologies'];
                    if (!in_array(mb_strtolower($name), array_map('mb_strtolower', $tech), true)) {
                        $exp[$id]['technologies'][] = $name;
                        Database::update('experiences', ['technologies_json' => json_encode(array_values($exp[$id]['technologies']), JSON_UNESCAPED_UNICODE), 'updated_at' => now()], ['id' => $id, 'user_id' => $uid]);
                        $result['tools']++;
                    }
                    if ($detail !== '') {
                        $next = (int) Database::value('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM experience_bullets WHERE user_id = ? AND experience_id = ?', [$uid, $id]);
                        $line = self::styled($detail, self::bulletTexts($exp[$id]['bullets'] ?? []));
                        Database::insert('experience_bullets', ['user_id' => $uid, 'experience_id' => $id, 'bullet_text' => $line, 'evidence_note' => 'Added from a job-match answer',
                            'sort_order' => $next, 'created_at' => now(), 'updated_at' => now()]);
                        $exp[$id]['bullets'][] = ['bullet_text' => $line];
                        $result['bullets']++;
                        $result['lines'][] = $line;
                    }
                } elseif (str_starts_with($where, 'proj:')) {
                    $id = (int) substr($where, 5);
                    $row = ['updated_at' => now()];
                    if (!in_array(mb_strtolower($name), array_map('mb_strtolower', $proj[$id]['technologies']), true)) {
                        $proj[$id]['technologies'][] = $name;
                        $row['technologies_json'] = json_encode(array_values($proj[$id]['technologies']), JSON_UNESCAPED_UNICODE);
                        $result['tools']++;
                    }
                    if ($detail !== '') {
                        $line = self::styled($detail, TextUtil::lines((string) $proj[$id]['description']));
                        $proj[$id]['description'] = trim((string) $proj[$id]['description'] . "\n" . $line);
                        $row['description'] = $proj[$id]['description'];
                        $result['bullets']++;
                        $result['lines'][] = $line;
                    }
                    Database::update('projects', $row, ['id' => $id, 'user_id' => $uid]);
                }
            }
        });
        ProfileRepository::rebuildSkillEvidence($uid);
        return $result;
    }

    /**
     * Answers meant for one tailored resume only: nothing is written to the profile.
     * @return array{yes: array<string, array{requirement:string, kind:string, where:string, detail:string}>, no: list<string>}
     */
    public static function collect(array $answers, array $questions, array $places): array
    {
        $byKey = array_column($questions, null, 'key');
        $out = ['yes' => [], 'no' => []];
        foreach ($answers as $key => $a) {
            $q = $byKey[$key] ?? null;
            $answer = (string) ($a['answer'] ?? '');
            if (!$q || !in_array($answer, ['yes', 'no'], true)) {
                continue;
            }
            if ($answer === 'no') {
                $out['no'][] = $q['requirement'];
                continue;
            }
            $kind = $q['kind'] ?? self::kind($q['requirement']);
            $where = (string) ($a['where'] ?? 'skills');
            $out['yes'][mb_strtolower($q['requirement'])] = [
                'requirement' => $q['requirement'],
                'kind' => $kind,
                'where' => $kind === 'language' ? 'languages' : (isset($places[$where]) ? $where : 'skills'),
                'detail' => mb_substr(self::clean((string) ($a['detail'] ?? '')), 0, $kind === 'language' ? 40 : self::MAX_DETAIL),
            ];
        }
        return $out;
    }

    /**
     * The profile as one tailored resume should see it: the profile plus the resume-only answers
     * (skill, tool on the chosen role or project, the user's line as an achievement). In memory only.
     */
    public static function overlay(array $dna, array $resumeAnswers): array
    {
        $n = 0;
        foreach ($resumeAnswers as $a) {
            $name = (string) ($a['requirement'] ?? '');
            if ($name === '') {
                continue;
            }
            $n++;
            $detail = (string) ($a['detail'] ?? '');
            if (($a['kind'] ?? '') === 'language') {
                if (!in_array(mb_strtolower($name), array_map(fn ($l) => mb_strtolower($l['name']), $dna['languages']), true)) {
                    $dna['languages'][] = ['id' => "answer$n", 'name' => $name, 'level' => $detail !== '' ? $detail : null, 'visibility' => 'default'];
                }
                continue;
            }
            if (!in_array(mb_strtolower($name), array_map(fn ($sk) => mb_strtolower($sk['name']), $dna['skills']), true)) {
                $dna['skills'][] = ['id' => "answer$n", 'name' => $name, 'category' => '', 'visibility' => 'default', 'evidence' => []];
            }
            $where = (string) ($a['where'] ?? '');
            foreach (['exp:' => 'experience', 'proj:' => 'projects'] as $prefix => $section) {
                if (!str_starts_with($where, $prefix)) {
                    continue;
                }
                foreach ($dna[$section] as &$row) {
                    if ((string) $row['id'] !== substr($where, strlen($prefix))) {
                        continue;
                    }
                    if (!in_array(mb_strtolower($name), array_map('mb_strtolower', $row['technologies']), true)) {
                        $row['technologies'][] = $name;
                    }
                    if ($detail !== '') {
                        if ($section === 'experience') {
                            $row['bullets'][] = ['id' => "answer$n", 'bullet_text' => self::styled($detail, self::bulletTexts($row['bullets'] ?? []))];
                        } else {
                            $row['description'] = trim((string) $row['description'] . "\n" . self::styled($detail, TextUtil::lines((string) $row['description'])));
                        }
                    }
                }
                unset($row);
            }
        }
        return $dna;
    }

    /** Cleans a stored list of resume-only answers (kept in a resume's meta so a refresh can re-apply them). */
    public static function sanitizeList(mixed $list): array
    {
        $out = [];
        foreach (array_slice(is_array($list) ? array_values($list) : [], 0, 60) as $a) {
            if (!is_array($a)) {
                continue;
            }
            $name = mb_substr(self::clean(str_replace(['<', '>'], ' ', (string) ($a['requirement'] ?? ''))), 0, 80);
            $kind = in_array($a['kind'] ?? '', ['skill', 'soft', 'language'], true) ? $a['kind'] : 'skill';
            $where = (string) ($a['where'] ?? 'skills');
            if ($name === '') {
                continue;
            }
            $out[] = [
                'requirement' => $name,
                'kind' => $kind,
                'where' => preg_match('/^(exp|proj):\d+$|^(skills|languages)$/', $where) ? $where : 'skills',
                'detail' => mb_substr(self::clean((string) ($a['detail'] ?? '')), 0, self::MAX_DETAIL),
            ];
        }
        return $out;
    }

    private static function clean(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]/u', ' ', $s) ?? '') ?? '');
    }

    /**
     * The user's (or the AI's, once accepted) words as a resume line in the style of the lines already there:
     * capital first letter, and a full stop only if most existing lines end with one (always, when there are none).
     * @param list<string> $siblings the other bullets of the same role or project
     */
    public static function styled(string $s, array $siblings = []): string
    {
        $s = rtrim($s);
        $s = mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
        $siblings = array_values(array_filter(array_map(fn ($b) => rtrim((string) $b), $siblings), fn ($b) => $b !== ''));
        $stops = count(array_filter($siblings, fn ($b) => (bool) preg_match('/[.!?]$/u', $b)));
        if ($siblings && $stops * 2 < count($siblings)) {
            return rtrim($s, '.'); // the role's bullets do not end with a full stop
        }
        return preg_match('/[.!?]$/u', $s) ? $s : $s . '.';
    }

    /** @param list<array{bullet_text:string}> $bullets */
    private static function bulletTexts(array $bullets): array
    {
        return array_map(fn ($b) => (string) ($b['bullet_text'] ?? ''), $bullets);
    }
}
