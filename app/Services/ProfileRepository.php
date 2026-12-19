<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;

/** Career DNA data access. Every query is scoped by user_id. */
final class ProfileRepository
{
    public static function profile(int $userId): array
    {
        $profile = Database::first('SELECT * FROM career_profiles WHERE user_id = ? ORDER BY id LIMIT 1', [$userId]);
        if ($profile) {
            return $profile;
        }
        $user = Database::first('SELECT name, email FROM users WHERE id = ?', [$userId]);
        $id = Database::insert('career_profiles', [
            'user_id' => $userId,
            'profile_name' => 'Master profile',
            'full_name' => $user['name'] ?? null,
            'email' => $user['email'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return Database::first('SELECT * FROM career_profiles WHERE id = ?', [$id]);
    }

    /** Full Career DNA: profile row + every section (experience items include bullets). */
    public static function load(int $userId): array
    {
        $profile = self::profile($userId);
        $data = ['profile' => $profile];
        foreach (ProfileSections::all() as $type => $def) {
            $data[$type] = Database::select(
                "SELECT * FROM {$def['table']} WHERE user_id = ? AND profile_id = ? ORDER BY sort_order, id",
                [$userId, $profile['id']]
            );
        }
        $bullets = Database::select('SELECT * FROM experience_bullets WHERE user_id = ? ORDER BY sort_order, id', [$userId]);
        $byExp = [];
        foreach ($bullets as $b) {
            $byExp[$b['experience_id']][] = $b;
        }
        foreach ($data['experience'] as &$exp) {
            $exp['bullets'] = $byExp[$exp['id']] ?? [];
            $exp['technologies'] = json_decode((string) ($exp['technologies_json'] ?? '[]'), true) ?: [];
        }
        unset($exp);
        foreach ($data['projects'] as &$p) {
            $p['technologies'] = json_decode((string) ($p['technologies_json'] ?? '[]'), true) ?: [];
        }
        unset($p);
        $evidence = Database::select('SELECT skill_id, source_type, source_id FROM skill_evidence WHERE user_id = ?', [$userId]);
        $bySkill = [];
        foreach ($evidence as $ev) {
            $bySkill[$ev['skill_id']][] = $ev;
        }
        foreach ($data['skills'] as &$s) {
            $s['evidence'] = $bySkill[$s['id']] ?? [];
        }
        unset($s);
        return $data;
    }

    public static function item(int $userId, string $type, int $id): array
    {
        $table = ProfileSections::get($type)['table'];
        $row = Database::first("SELECT * FROM $table WHERE id = ? AND user_id = ?", [$id, $userId]);
        if (!$row) {
            throw new HttpException(404);
        }
        return $row;
    }

    public static function nextSort(string $table, int $userId, int $profileId): int
    {
        return (int) Database::value("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM $table WHERE user_id = ? AND profile_id = ?", [$userId, $profileId]);
    }

    /** Swap an item with its neighbour (keyboard/mobile friendly reordering — no drag-and-drop required). */
    public static function move(int $userId, string $type, int $id, string $direction): void
    {
        $table = ProfileSections::get($type)['table'];
        $item = self::item($userId, $type, $id);
        $rows = Database::select("SELECT id FROM $table WHERE user_id = ? AND profile_id = ? ORDER BY sort_order, id", [$userId, $item['profile_id']]);
        $ids = array_map('intval', array_column($rows, 'id'));
        $pos = array_search($id, $ids, true);
        $swap = $direction === 'up' ? $pos - 1 : $pos + 1;
        if ($pos === false || !isset($ids[$swap])) {
            return;
        }
        [$ids[$pos], $ids[$swap]] = [$ids[$swap], $ids[$pos]];
        Database::transaction(function () use ($ids, $table, $userId) {
            foreach ($ids as $i => $rowId) {
                Database::execute("UPDATE $table SET sort_order = ? WHERE id = ? AND user_id = ?", [$i + 1, $rowId, $userId]);
            }
        });
    }

    /** Replace an experience's bullets from one-per-line text, keeping evidence notes for unchanged lines. */
    public static function syncBullets(int $userId, int $experienceId, array $lines): void
    {
        $existing = Database::select('SELECT * FROM experience_bullets WHERE user_id = ? AND experience_id = ?', [$userId, $experienceId]);
        $byText = [];
        foreach ($existing as $b) {
            $byText[$b['bullet_text']] = $b;
        }
        Database::transaction(function () use ($userId, $experienceId, $lines, $byText) {
            Database::execute('DELETE FROM experience_bullets WHERE user_id = ? AND experience_id = ?', [$userId, $experienceId]);
            foreach (array_values($lines) as $i => $text) {
                Database::insert('experience_bullets', [
                    'user_id' => $userId,
                    'experience_id' => $experienceId,
                    'bullet_text' => $text,
                    'evidence_note' => $byText[$text]['evidence_note'] ?? null,
                    'metric_value' => $byText[$text]['metric_value'] ?? null,
                    'sort_order' => $i + 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    /** Transparent completeness indicator; each component is shown to the user. */
    public static function completeness(array $dna): array
    {
        $p = $dna['profile'];
        $bulletCount = array_sum(array_map(fn ($e) => count($e['bullets']), $dna['experience']));
        $checks = [
            ['label' => 'Name and contact email', 'weight' => 10, 'done' => !empty($p['full_name']) && !empty($p['email'])],
            ['label' => 'Phone or location', 'weight' => 5, 'done' => !empty($p['phone']) || !empty($p['location'])],
            ['label' => 'Professional headline', 'weight' => 10, 'done' => !empty($p['headline'])],
            ['label' => 'Professional summary', 'weight' => 15, 'done' => mb_strlen((string) $p['summary']) >= 80],
            ['label' => 'At least one role or project', 'weight' => 15, 'done' => count($dna['experience']) + count($dna['projects']) > 0],
            ['label' => 'Three or more achievement bullets', 'weight' => 15, 'done' => $bulletCount >= 3],
            ['label' => 'Education', 'weight' => 10, 'done' => count($dna['education']) > 0],
            ['label' => 'Five or more skills', 'weight' => 10, 'done' => count($dna['skills']) >= 5],
            ['label' => 'Professional link (LinkedIn, GitHub or website)', 'weight' => 5, 'done' => !empty($p['linkedin_url']) || !empty($p['github_url']) || !empty($p['website'])],
            ['label' => 'Certifications, languages or awards', 'weight' => 5, 'done' => count($dna['certifications']) + count($dna['languages']) + count($dna['awards']) > 0],
        ];
        $score = array_sum(array_map(fn ($c) => $c['done'] ? $c['weight'] : 0, $checks));
        $next = array_values(array_filter($checks, fn ($c) => !$c['done']))[0]['label'] ?? null;
        return ['score' => $score, 'checks' => $checks, 'next' => $next];
    }

    /** Keep skill_evidence in sync: a skill is evidenced when it appears in a role's tools or bullets, or a project's technologies/description. */
    public static function rebuildSkillEvidence(int $userId): void
    {
        $dna = self::load($userId);
        $sources = [];
        foreach ($dna['experience'] as $e) {
            $text = implode(' ', array_merge($e['technologies'], array_column($e['bullets'], 'bullet_text'), [(string) $e['description'], (string) $e['job_title']]));
            $sources[] = ['experience', (int) $e['id'], $text];
        }
        foreach ($dna['projects'] as $p) {
            $sources[] = ['project', (int) $p['id'], implode(' ', array_merge($p['technologies'], [(string) $p['description'], (string) $p['name']]))];
        }
        foreach ($dna['certifications'] as $c) {
            $sources[] = ['certification', (int) $c['id'], (string) $c['name']];
        }
        Database::transaction(function () use ($userId, $dna, $sources) {
            Database::execute('DELETE FROM skill_evidence WHERE user_id = ?', [$userId]);
            foreach ($dna['skills'] as $skill) {
                foreach ($sources as [$type, $id, $text]) {
                    if (TextUtil::containsTerm($text, $skill['name'])) {
                        Database::insert('skill_evidence', ['user_id' => $userId, 'skill_id' => $skill['id'], 'source_type' => $type, 'source_id' => $id]);
                    }
                }
            }
        });
    }
}
