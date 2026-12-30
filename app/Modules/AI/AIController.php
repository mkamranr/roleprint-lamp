<?php

declare(strict_types=1);

namespace App\Modules\AI;

use App\Core\Audit;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Modules\Controller;
use App\Services\AI\AIException;
use App\Services\AI\AIService;
use App\Services\GapAnswers;
use App\Services\ProfileRepository;
use App\Services\ResumeRepository;

/**
 * Two-step flow (spec §7.3): preview shows exactly what would be sent and to whom;
 * run sends that same stored request only after consent. Results are suggestions only.
 */
final class AIController extends Controller
{
    private const PROVIDER_LABELS = ['anthropic' => 'Anthropic (Claude)', 'openai-compatible' => 'OpenAI-compatible API'];

    public function status(Request $request): Response
    {
        $uid = $this->uid();
        $s = AIService::status($uid);
        return Response::json(['available' => $s['available'], 'reason' => $s['reason']]);
    }

    public function preview(Request $request): Response
    {
        $uid = $this->uid();
        $in = $request->json();
        $action = (string) ($in['action'] ?? '');
        $status = AIService::status($uid);
        if (!$status['available']) {
            return Response::json(['message' => $status['reason'], 'settings_url' => url('settings') . '#ai'], 409);
        }
        $input = is_array($in['input'] ?? null) ? $in['input'] : [];
        if (!empty($in['resume_id'])) {
            $resume = ResumeRepository::find($uid, (int) $in['resume_id']); // ownership
            $input['spelling'] = $resume['content']['settings']['spelling'] ?? 'en-US';
        }
        if (in_array($action, ['cover_letter', 'interview'], true)) {
            $app = Database::first('SELECT * FROM applications WHERE id = ? AND user_id = ?', [(int) ($in['application_id'] ?? 0), $uid]) ?? throw new HttpException(404);
            $jd = $app['job_description_id'] ? Database::first('SELECT description_text FROM job_descriptions WHERE id = ? AND user_id = ?', [$app['job_description_id'], $uid]) : null;
            $input = ['job_description' => $jd['description_text'] ?? (string) ($in['input']['job_description'] ?? ''), 'job_title' => $app['job_title'], 'company' => $app['company'], 'spelling' => in_array($app['country_code'], ['US', 'CA'], true) || !$app['country_code'] ? 'en-US' : 'en-GB'];
        }
        if ($action === 'job_match') {
            $report = Database::first('SELECT * FROM job_match_reports WHERE id = ? AND user_id = ?', [(int) ($in['report_id'] ?? 0), $uid]) ?? throw new HttpException(404);
            $jd = Database::first('SELECT * FROM job_descriptions WHERE id = ? AND user_id = ?', [$report['job_description_id'], $uid]) ?? throw new HttpException(404);
            $stored = json_decode((string) $report['analysis_json'], true);
            $items = $stored['match']['items'] ?? [];
            $by = fn ($status) => array_values(array_map(fn ($i) => (string) $i['requirement'], array_filter($items, fn ($i) => ($i['status'] ?? '') === $status)));
            $declined = array_values(array_map(fn ($i) => (string) $i['requirement'], array_filter($items, fn ($i) => ($stored['answers'][mb_strtolower((string) $i['requirement'])] ?? '') === 'no')));
            $input = ['job_description' => $jd['description_text'], 'job_title' => $jd['job_title'], 'company' => (string) $jd['company'], 'gaps' => $by('gap'), 'partial' => $by('partial'), 'declined' => $declined, 'resume_answers' => array_values($stored['resume_answers'] ?? []), 'found' => array_values(array_map(fn ($i) => (string) $i['requirement'], array_filter($items, fn ($i) => ($i['type'] ?? '') === 'skill'))),
                'spelling' => (\App\Services\CountryPacks::find($jd['country_code'])['spelling'] ?? 'en-US')];
        }
        if ($action === 'gap_bullet') {
            // "What did you do?" drafted by the AI. The requirement and the advert's words come from the stored
            // report (by question key), never from the client; the place must be one of the user's roles or projects.
            $report = Database::first('SELECT * FROM job_match_reports WHERE id = ? AND user_id = ?', [(int) ($in['report_id'] ?? 0), $uid]) ?? throw new HttpException(404);
            $jd = Database::first('SELECT * FROM job_descriptions WHERE id = ? AND user_id = ?', [$report['job_description_id'], $uid]) ?? throw new HttpException(404);
            $stored = json_decode((string) $report['analysis_json'], true);
            $byKey = array_column(GapAnswers::questions($stored['match'] ?? ['items' => []], $stored['answers'] ?? []), null, 'key');
            $q = $byKey[(string) ($in['key'] ?? '')] ?? null;
            if (!$q || ($q['kind'] ?? '') === 'language') {
                return Response::json(['message' => 'This question can no longer be answered here. Reload the page and try again.'], 422);
            }
            $where = (string) ($in['where'] ?? '');
            if ($where === 'skills' || !isset(GapAnswers::places(ProfileRepository::load($uid))[$where])) {
                return Response::json(['message' => 'Choose a role or project first, so the AI knows where to add the bullet.'], 422);
            }
            $input = ['requirement' => $q['requirement'], 'context' => $q['context'], 'where' => $where, 'job_title' => $jd['job_title'],
                'draft' => mb_substr(trim((string) ($in['draft'] ?? '')), 0, GapAnswers::MAX_DETAIL),
                'resume_answers' => array_values($stored['resume_answers'] ?? []),
                'spelling' => (\App\Services\CountryPacks::find($jd['country_code'])['spelling'] ?? 'en-US')];
        }
        if ($action === 'country') {
            $pack = \App\Services\CountryPacks::find((string) ($in['country'] ?? '')) ?? throw new HttpException(422, 'Choose a country.');
            $resume = ResumeRepository::find($uid, (int) ($in['resume_id'] ?? 0));
            $input = ['content' => $resume['content'], 'pack' => $pack, 'spelling' => $pack['spelling']];
        }
        try {
            $built = AIService::build($uid, $action, $input, !empty($in['redact_orgs']));
        } catch (AIException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        }
        $id = bin2hex(random_bytes(8));
        $pending = Session::get('_ai_pending', []);
        $pending = array_slice($pending, -4, null, true); // keep a few, newest last
        $pending[$id] = ['built' => $built, 'consent_key' => self::consentKey($status['row']), 'resume_id' => (int) ($in['resume_id'] ?? 0)];
        Session::put('_ai_pending', $pending);

        $row = $status['row'];
        $limit = AIService::dailyLimit($status['scope']);
        return Response::json([
            'preview_id' => $id,
            'action' => AIService::ACTIONS[$action],
            'provider' => self::PROVIDER_LABELS[$row['provider']] ?? $row['provider'],
            'model' => $row['model'],
            'scope' => $status['scope'] === 'user' ? 'your own API key' : app_name() . "'s AI provider",
            'sends' => $built['user'],
            'excluded' => array_values(array_filter([
                'Your name, email, phone, address and links are never sent' . ($built['meta']['redacted_orgs'] ? '; employer names are replaced with placeholders' : '') . '.',
                'Nothing is changed until you choose a suggestion.',
            ])),
            'needs_consent' => !self::hasConsent($uid, $pending[$id]['consent_key']),
            'remaining_today' => max(0, $limit - AIService::usedToday($uid)),
        ]);
    }

    public function run(Request $request): Response
    {
        $uid = $this->uid();
        $in = $request->json();
        $pending = Session::get('_ai_pending', []);
        $item = $pending[(string) ($in['preview_id'] ?? '')] ?? null;
        if (!$item) {
            return Response::json(['message' => 'This preview has expired. Please try again.'], 410);
        }
        if (!self::hasConsent($uid, $item['consent_key'])) {
            if (empty($in['consent'])) {
                return Response::json(['message' => 'Please confirm that you agree to send this text to the AI provider.', 'needs_consent' => true], 428);
            }
            self::recordConsent($uid, $item['consent_key']);
        }
        unset($pending[$in['preview_id']]);
        Session::put('_ai_pending', $pending);
        try {
            $result = AIService::run($uid, $item['built']);
        } catch (AIException $e) {
            $code = match ($e->reason) { 'quota', 'rate' => 429, 'unavailable' => 409, 'no_suggestions', 'schema' => 422, default => 502 };
            return Response::json(['message' => $e->getMessage()], $code);
        }
        return Response::json($result);
    }

    /** Called after the user applied a suggestion in the editor: records a version and an audit event. */
    public function accepted(Request $request): Response
    {
        $uid = $this->uid();
        $in = $request->json();
        $action = (string) ($in['action'] ?? '');
        if (!isset(AIService::ACTIONS[$action])) {
            throw new HttpException(422);
        }
        $resume = ResumeRepository::find($uid, (int) ($in['resume_id'] ?? 0));
        $vid = ResumeRepository::snapshot($uid, (int) $resume['id'], 'ai', null, 'Accepted AI suggestion: ' . mb_strtolower(AIService::ACTIONS[$action]));
        Audit::log('ai.accepted', 'resume', (int) $resume['id'], ['action' => $action]);
        return Response::json(['version_id' => $vid]);
    }

    private static function consentKey(array $row): string
    {
        return $row['scope'] . ':' . $row['provider'] . ':' . $row['model'];
    }

    private static function prefs(int $uid): array
    {
        return json_decode((string) Database::value('SELECT privacy_preferences_json FROM user_settings WHERE user_id = ?', [$uid]), true) ?: [];
    }

    private static function hasConsent(int $uid, string $key): bool
    {
        return isset(self::prefs($uid)['ai_consent'][$key]);
    }

    private static function recordConsent(int $uid, string $key): void
    {
        $prefs = self::prefs($uid);
        $prefs['ai_consent'][$key] = now();
        Database::update('user_settings', ['privacy_preferences_json' => json_encode($prefs), 'updated_at' => now()], ['user_id' => $uid]);
        Audit::log('ai.consent', 'user', $uid, ['provider' => $key]);
    }
}
