<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;

/**
 * Resumes = working draft (resumes.content_json, optimistic lock on `revision`)
 * + immutable snapshots (resume_versions). Reverting creates a new snapshot.
 */
final class ResumeRepository
{
    public const SOURCE_LABELS = [
        'profile' => 'Created from master profile',
        'import' => 'Imported from an uploaded resume',
        'tailored' => 'Tailored to a job description',
        'country' => 'Adapted for a country/market',
        'manual' => 'Manually edited',
        'duplicate' => 'Duplicated from another version',
        'revert' => 'Restored from an earlier version',
        'ai' => 'Accepted an AI-assisted suggestion',
    ];

    public static function find(int $userId, int $id): array
    {
        $row = Database::first('SELECT * FROM resumes WHERE id = ? AND user_id = ?', [$id, $userId]);
        if (!$row) {
            throw new HttpException(404);
        }
        $row['content'] = json_decode($row['content_json'], true) ?: [];
        return $row;
    }

    public static function list(int $userId, string $status = 'active'): array
    {
        return Database::select('SELECT id, title, target_role, target_country_code, template_slug, source_type, status, revision, updated_at, created_at FROM resumes WHERE user_id = ? AND status = ? ORDER BY updated_at DESC', [$userId, $status]);
    }

    public static function create(int $userId, string $title, array $content, string $sourceType, ?int $sourceId = null, string $summary = ''): int
    {
        $content = ResumeBuilder::sanitize($content);
        $profile = ProfileRepository::profile($userId);
        return Database::transaction(function () use ($userId, $title, $content, $sourceType, $sourceId, $summary, $profile) {
            $id = Database::insert('resumes', [
                'user_id' => $userId,
                'profile_id' => $profile['id'],
                'title' => mb_substr($title, 0, 160),
                'target_role' => $content['meta']['target_role'],
                'target_country_code' => $content['meta']['country'],
                'template_slug' => $content['settings']['template'],
                'status' => 'active',
                'content_json' => json_encode($content, JSON_UNESCAPED_UNICODE),
                'revision' => 1,
                'source_type' => $sourceType,
                'job_description_id' => $content['meta']['job_description_id'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            self::snapshot($userId, $id, $sourceType, $sourceId, $summary ?: self::SOURCE_LABELS[$sourceType] ?? 'Created');
            return $id;
        });
    }

    /**
     * Autosave with conflict detection: succeeds only if $baseRevision is current.
     * @return int|null new revision, or null on conflict
     */
    public static function saveDraft(int $userId, int $id, array $content, int $baseRevision): ?int
    {
        $content = ResumeBuilder::sanitize($content);
        $updated = Database::execute(
            'UPDATE resumes SET content_json = ?, template_slug = ?, target_role = ?, target_country_code = ?, revision = revision + 1, updated_at = ? WHERE id = ? AND user_id = ? AND revision = ?',
            [json_encode($content, JSON_UNESCAPED_UNICODE), $content['settings']['template'], $content['meta']['target_role'], $content['meta']['country'], now(), $id, $userId, $baseRevision]
        );
        return $updated === 1 ? $baseRevision + 1 : null;
    }

    /** Replace draft unconditionally (server-side operations like country apply / revert). */
    public static function replaceDraft(int $userId, int $id, array $content): void
    {
        $content = ResumeBuilder::sanitize($content);
        Database::execute(
            'UPDATE resumes SET content_json = ?, template_slug = ?, target_country_code = ?, revision = revision + 1, updated_at = ? WHERE id = ? AND user_id = ?',
            [json_encode($content, JSON_UNESCAPED_UNICODE), $content['settings']['template'], $content['meta']['country'], now(), $id, $userId]
        );
    }

    public static function snapshot(int $userId, int $resumeId, string $sourceType, ?int $sourceId, string $summary): int
    {
        $resume = self::find($userId, $resumeId);
        $next = (int) Database::value('SELECT COALESCE(MAX(version_number), 0) + 1 FROM resume_versions WHERE resume_id = ? AND user_id = ?', [$resumeId, $userId]);
        $tpl = Templates::find($resume['template_slug']);
        return Database::insert('resume_versions', [
            'user_id' => $userId,
            'resume_id' => $resumeId,
            'version_number' => $next,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'content_json' => $resume['content_json'],
            'template_slug' => $resume['template_slug'],
            'template_version' => $tpl['version'] ?? 1,
            'change_summary' => mb_substr($summary, 0, 255),
            'created_at' => now(),
        ]);
    }

    public static function versions(int $userId, int $resumeId): array
    {
        return Database::select('SELECT id, version_number, source_type, change_summary, template_slug, created_at FROM resume_versions WHERE user_id = ? AND resume_id = ? ORDER BY version_number DESC', [$userId, $resumeId]);
    }

    public static function version(int $userId, int $versionId): array
    {
        $row = Database::first('SELECT * FROM resume_versions WHERE id = ? AND user_id = ?', [$versionId, $userId]);
        if (!$row) {
            throw new HttpException(404);
        }
        $row['content'] = json_decode($row['content_json'], true) ?: [];
        return $row;
    }

    /** Side-by-side diff summary between two contents (sections, entries, bullets). */
    public static function compare(array $a, array $b): array
    {
        $a = ResumeBuilder::sanitize($a);
        $b = ResumeBuilder::sanitize($b);
        $changes = [];
        $orderA = array_column($a['sections'], 'type');
        $orderB = array_column($b['sections'], 'type');
        if (array_values(array_intersect($orderA, $orderB)) !== array_values(array_intersect($orderB, $orderA))) {
            $changes[] = ['kind' => 'reordered', 'text' => 'Section order changed'];
        }
        foreach (['name', 'headline', 'email', 'phone', 'location'] as $f) {
            if ($a['contact'][$f] !== $b['contact'][$f]) {
                $changes[] = ['kind' => 'changed', 'text' => ucfirst($f) . ': “' . $a['contact'][$f] . '” → “' . $b['contact'][$f] . '”'];
            }
        }
        if ($a['settings']['template'] !== $b['settings']['template']) {
            $changes[] = ['kind' => 'changed', 'text' => 'Template: ' . $a['settings']['template'] . ' → ' . $b['settings']['template']];
        }
        $byTypeA = array_column($a['sections'], null, 'id');
        $byTypeB = array_column($b['sections'], null, 'id');
        foreach ($byTypeB as $id => $sb) {
            $sa = $byTypeA[$id] ?? null;
            if (!$sa) {
                $changes[] = ['kind' => 'added', 'text' => "Section added: {$sb['label']}"];
                continue;
            }
            if ($sa['visible'] !== $sb['visible']) {
                $changes[] = ['kind' => $sb['visible'] ? 'added' : 'removed', 'text' => "Section {$sb['label']} " . ($sb['visible'] ? 'shown' : 'hidden')];
            }
            if ($sa['label'] !== $sb['label']) {
                $changes[] = ['kind' => 'changed', 'text' => "Heading “{$sa['label']}” → “{$sb['label']}”"];
            }
            if (isset($sb['text']) && ($sa['text'] ?? '') !== $sb['text']) {
                $changes[] = ['kind' => 'rewritten', 'text' => "{$sb['label']} rewritten", 'before' => $sa['text'] ?? '', 'after' => $sb['text']];
            }
            $itemsA = array_column($sa['items'] ?? [], null, 'k');
            foreach ($sb['items'] ?? [] as $ib) {
                $ia = $itemsA[$ib['k']] ?? null;
                if (!$ia) {
                    $changes[] = ['kind' => 'added', 'text' => "{$sb['label']}: added “{$ib['title']}”"];
                    continue;
                }
                if ($ia['visible'] !== $ib['visible']) {
                    $changes[] = ['kind' => $ib['visible'] ? 'added' : 'removed', 'text' => "{$sb['label']}: “{$ib['title']}” " . ($ib['visible'] ? 'shown' : 'hidden')];
                }
                $removed = array_diff($ia['bullets'], $ib['bullets']);
                $added = array_diff($ib['bullets'], $ia['bullets']);
                foreach ($removed as $r) {
                    $changes[] = ['kind' => 'removed', 'text' => "“{$ib['title']}”: " . str_limit($r, 140)];
                }
                foreach ($added as $r) {
                    $changes[] = ['kind' => 'added', 'text' => "“{$ib['title']}”: " . str_limit($r, 140)];
                }
                if (!$removed && !$added && $ia['bullets'] !== $ib['bullets']) {
                    $changes[] = ['kind' => 'reordered', 'text' => "“{$ib['title']}”: bullets reordered"];
                }
                foreach (['title', 'org', 'start', 'end'] as $f) {
                    if ($ia[$f] !== $ib[$f]) {
                        $changes[] = ['kind' => 'changed', 'text' => "{$sb['label']}: $f “{$ia[$f]}” → “{$ib[$f]}”"];
                    }
                }
            }
            $keysB = array_column($sb['items'] ?? [], 'k');
            foreach ($sa['items'] ?? [] as $ia) {
                if (!in_array($ia['k'], $keysB, true)) {
                    $changes[] = ['kind' => 'removed', 'text' => "{$sb['label']}: removed “{$ia['title']}”"];
                }
            }
        }
        foreach ($byTypeA as $id => $sa) {
            if (!isset($byTypeB[$id])) {
                $changes[] = ['kind' => 'removed', 'text' => "Section removed: {$sa['label']}"];
            }
        }
        return $changes;
    }
}
