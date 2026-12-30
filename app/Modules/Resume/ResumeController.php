<?php

declare(strict_types=1);

namespace App\Modules\Resume;

use App\Core\Audit;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Modules\Controller;
use App\Services\CountryPacks;
use App\Services\Exporter;
use App\Services\ExportValidator;
use App\Services\JobMatcher;
use App\Services\ProfileRepository;
use App\Services\QualityChecker;
use App\Services\ResumeBuilder;
use App\Services\ResumeRenderer;
use App\Services\ResumeRepository;
use App\Services\Templates;

final class ResumeController extends Controller
{
    public function index(Request $request): Response
    {
        $uid = $this->uid();
        $status = $request->query('status') === 'archived' ? 'archived' : 'active';
        $settings = Database::first('SELECT * FROM user_settings WHERE user_id = ?', [$uid]) ?? [];
        return $this->view('resumes/index', [
            'title' => 'My Resumes',
            'nav' => 'resumes',
            'resumes' => ResumeRepository::list($uid, $status),
            'status' => $status,
            'templates' => Templates::all(),
            'countries' => CountryPacks::options(),
            'defaultCountry' => $settings['default_country_code'] ?? null,
            'preselectTemplate' => $request->query('template'),
            'profileEmpty' => ProfileRepository::completeness(ProfileRepository::load($uid))['score'] < 25,
        ]);
    }

    public function store(Request $request): Response
    {
        $uid = $this->uid();
        $data = Validator::validate($request->all(), [
            'title' => 'required|max:160',
            'target_role' => 'max:160',
            'template' => 'in:' . implode(',', array_keys(Templates::all())),
            'country' => 'in:' . implode(',', array_keys(CountryPacks::all())),
        ]);
        $content = ResumeBuilder::fromProfile(ProfileRepository::load($uid), [
            'template' => $data['template'] ?? 'meridian',
            'country' => $data['country'],
            'target_role' => $data['target_role'],
        ]);
        if ($order = Templates::preferredOrder($content['settings']['template'])) {
            $content['sections'] = self::applyOrder($content['sections'], $order);
        }
        $id = ResumeRepository::create($uid, $data['title'], $content, 'profile');
        Audit::log('resume.created', 'resume', $id, ['source' => 'profile']);
        return $this->redirect("/resumes/$id/edit")->with('success', 'Resume created from your Career Profile. Edits here only affect this version.');
    }

    public function edit(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        $writing = json_decode((string) file_get_contents(base_path('resources/data/writing.json')), true) ?: [];
        return $this->view('resumes/editor', [
            'title' => $resume['title'] . ' — Editor',
            'nav' => 'resumes',
            'resume' => $resume,
            'content' => ResumeBuilder::sanitize($resume['content']),
            'templates' => Templates::all(),
            'country' => CountryPacks::find($resume['target_country_code']),
            'countries' => CountryPacks::options(),
            'writing' => ['weak' => $writing['weak_phrases'] ?? [], 'risky' => $writing['risky_claims'] ?? [], 'verbs' => $writing['action_verbs'] ?? []],
            'versionCount' => count(ResumeRepository::versions($uid, (int) $id)),
            'bodyClass' => 'is-editor',
            'jobMatch' => ($job = self::jobReport($uid, $resume)) ? ['coverage' => (int) JobMatcher::matchContent($job['analysis'], $resume['content'])['coverage'], 'report_id' => $job['id']] : null,
        ]);
    }

    /**
     * The latest job match report for a tailored resume's job description, or null.
     * @return array{id:int, analysis:array, match:array}|null
     */
    private static function jobReport(int $uid, array $resume): ?array
    {
        if (empty($resume['job_description_id'])) {
            return null;
        }
        $row = Database::first('SELECT id, analysis_json FROM job_match_reports WHERE user_id = ? AND job_description_id = ? ORDER BY id DESC LIMIT 1', [$uid, $resume['job_description_id']]);
        $data = $row ? json_decode((string) $row['analysis_json'], true) : null;
        if (!is_array($data) || !isset($data['analysis']['skills'])) {
            return null;
        }
        return ['id' => (int) $row['id'], 'analysis' => $data['analysis'], 'match' => $data['match'] ?? []];
    }

    public function state(Request $request, string $id): Response
    {
        $resume = ResumeRepository::find($this->uid(), (int) $id);
        return Response::json(['content' => ResumeBuilder::sanitize($resume['content']), 'revision' => (int) $resume['revision']]);
    }

    /** RES-05: autosave with conflict detection (optimistic lock on revision). */
    public function autosave(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        $content = $request->json()['content'] ?? null;
        $base = (int) ($request->json()['revision'] ?? 0);
        if (!is_array($content)) {
            return Response::json(['message' => 'Invalid content.'], 422);
        }
        $raw = json_encode($content);
        if (strlen((string) $raw) > 400_000) {
            return Response::json(['message' => 'This resume is too large to save.'], 413);
        }
        $revision = ResumeRepository::saveDraft($uid, (int) $resume['id'], $content, $base);
        if ($revision === null) {
            $fresh = ResumeRepository::find($uid, (int) $id);
            return Response::json(['message' => 'This resume was changed in another tab or device.', 'revision' => (int) $fresh['revision'], 'content' => ResumeBuilder::sanitize($fresh['content'])], 409);
        }
        $out = ['revision' => $revision, 'saved_at' => now()];
        if ($job = self::jobReport($uid, $resume)) {
            $out['coverage'] = (int) JobMatcher::matchContent($job['analysis'], ResumeBuilder::sanitize($content))['coverage'];
        }
        return Response::json($out);
    }

    /** Live preview of unsaved content (same renderer as the PDF). */
    public function render(Request $request, string $id): Response
    {
        ResumeRepository::find($this->uid(), (int) $id);
        $content = $request->json()['content'] ?? [];
        return Response::html(ResumeRenderer::html(is_array($content) ? $content : [], 'preview'));
    }

    public function preview(Request $request, string $id): Response
    {
        $resume = ResumeRepository::find($this->uid(), (int) $id);
        return Response::html(ResumeRenderer::html($resume['content'], 'preview'));
    }

    public function snapshot(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        $summary = mb_substr($request->str('summary') ?: 'Manual save', 0, 200);
        $vid = ResumeRepository::snapshot($uid, (int) $resume['id'], 'manual', null, $summary);
        Audit::log('resume.version_saved', 'resume', (int) $resume['id'], ['version_id' => $vid]);
        if ($request->wantsJson()) {
            return Response::json(['version_id' => $vid, 'message' => 'Version saved.']);
        }
        return $this->back($request, "/resumes/$id/versions")->with('success', 'Version saved.');
    }

    /** Journey E: pull Career DNA changes into this version — adds new entries, or fully refreshes. */
    public function refreshFromProfile(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        $current = ResumeBuilder::sanitize($resume['content']);
        // Answers given in Job Match for this resume only are re-applied, so a refresh does not drop them.
        $dna = \App\Services\GapAnswers::overlay(ProfileRepository::load($uid), $current['meta']['job_answers'] ?? []);
        $fresh = ResumeBuilder::fromProfile($dna, ['country' => $current['meta']['country'], 'template' => $current['settings']['template']]);
        $mode = $request->str('mode') === 'replace' ? 'replace' : 'add';
        ResumeRepository::snapshot($uid, (int) $resume['id'], 'manual', null, 'Before refresh from profile');
        $freshBy = array_column($fresh['sections'], null, 'type');
        $added = 0;
        foreach ($current['sections'] as &$section) {
            $src = $freshBy[$section['type']] ?? null;
            if (!$src) {
                continue;
            }
            if ($section['type'] === 'summary') {
                if ($mode === 'replace') {
                    $section['text'] = $src['text'];
                }
                continue;
            }
            $existing = array_column($section['items'], null, 'sid');
            if ($mode === 'replace') {
                $section['items'] = array_map(function ($it) use ($existing) {
                    $old = $existing[$it['sid']] ?? null;
                    return $old ? array_merge($it, ['k' => $old['k'], 'visible' => $old['visible']]) : $it;
                }, $src['items']);
                continue;
            }
            foreach ($src['items'] as $it) {
                if (!isset($existing[$it['sid']])) {
                    $section['items'][] = $it;
                    $added++;
                }
            }
            if ($section['items'] && !$section['visible'] && $added) {
                $section['visible'] = true;
            }
        }
        unset($section);
        ResumeRepository::replaceDraft($uid, (int) $resume['id'], $current);
        ResumeRepository::snapshot($uid, (int) $resume['id'], 'manual', null, $mode === 'replace' ? 'Refreshed all entries from Career Profile' : "Added $added new entries from Career Profile");
        $msg = $mode === 'replace' ? 'All entries refreshed from your Career Profile. The previous state is saved in version history.' : ($added ? "Added $added new " . ($added === 1 ? 'entry' : 'entries') . ' from your Career Profile.' : 'No new profile entries to add.');
        return $this->redirect("/resumes/$id/edit")->with('success', $msg);
    }

    public function versions(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        return $this->view('resumes/versions', [
            'title' => 'Version history — ' . $resume['title'],
            'nav' => 'resumes',
            'resume' => $resume,
            'versions' => ResumeRepository::versions($uid, (int) $id),
        ]);
    }

    public function compare(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        $versions = ResumeRepository::versions($uid, (int) $id);
        $a = $request->query('a') ? ResumeRepository::version($uid, (int) $request->query('a')) : null;
        if ($a && (int) $a['resume_id'] !== (int) $resume['id']) {
            throw new HttpException(404);
        }
        $b = $request->query('b') && $request->query('b') !== 'draft' ? ResumeRepository::version($uid, (int) $request->query('b')) : null;
        if ($b && (int) $b['resume_id'] !== (int) $resume['id']) {
            throw new HttpException(404);
        }
        $a ??= $versions ? ResumeRepository::version($uid, (int) end($versions)['id']) : null;
        $bContent = $b['content'] ?? $resume['content'];
        return $this->view('resumes/compare', [
            'title' => 'Compare versions',
            'nav' => 'resumes',
            'resume' => $resume,
            'versions' => $versions,
            'a' => $a,
            'b' => $b,
            'changes' => $a ? ResumeRepository::compare($a['content'], $bContent) : [],
        ]);
    }

    public function showVersion(Request $request, string $id): Response
    {
        $version = ResumeRepository::version($this->uid(), (int) $id);
        return Response::html(ResumeRenderer::html($version['content'], 'preview'));
    }

    public function revert(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $version = ResumeRepository::version($uid, (int) $id);
        $rid = (int) $version['resume_id'];
        ResumeRepository::replaceDraft($uid, $rid, $version['content']);
        ResumeRepository::snapshot($uid, $rid, 'revert', (int) $version['id'], 'Restored version ' . $version['version_number']);
        Audit::log('resume.reverted', 'resume', $rid, ['version' => (int) $version['version_number']]);
        return $this->redirect("/resumes/$rid/edit")->with('success', 'Version ' . $version['version_number'] . ' restored as a new version. Nothing was deleted.');
    }

    public function duplicate(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        $title = mb_substr($request->str('title') ?: $resume['title'] . ' (copy)', 0, 160);
        $content = $resume['content'];
        if ($country = CountryPacks::find($request->str('country'))) {
            $content['meta']['country'] = $country['code'];
        }
        $newId = ResumeRepository::create($uid, $title, $content, 'duplicate', (int) $resume['id'], 'Duplicated from “' . $resume['title'] . '”');
        Audit::log('resume.duplicated', 'resume', $newId, ['from' => (int) $resume['id']]);
        $to = $country ? "/resumes/$newId/country" : "/resumes/$newId/edit";
        return $this->redirect($to)->with('success', 'Duplicate created.');
    }

    public function rename(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        $data = Validator::validate($request->all(), ['title' => 'required|max:160']);
        Database::update('resumes', ['title' => $data['title'], 'updated_at' => now()], ['id' => $resume['id'], 'user_id' => $uid]);
        return $request->wantsJson() ? Response::json(['title' => $data['title']]) : $this->back($request, '/resumes')->with('success', 'Renamed.');
    }

    public function archive(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        $status = $resume['status'] === 'archived' ? 'active' : 'archived';
        Database::update('resumes', ['status' => $status, 'updated_at' => now()], ['id' => $resume['id'], 'user_id' => $uid]);
        return $this->redirect('/resumes')->with('success', $status === 'archived' ? 'Resume archived.' : 'Resume restored.');
    }

    public function destroy(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        Database::delete('resumes', ['id' => $resume['id'], 'user_id' => $uid]);
        Audit::log('resume.deleted', 'resume', (int) $resume['id']);
        return $this->redirect('/resumes')->with('success', 'Resume and its version history were permanently deleted.');
    }

    public function export(Request $request, string $id, string $format): Response
    {
        $uid = $this->uid();
        RateLimiter::enforce('export:' . $uid, 30, 300);
        $resume = ResumeRepository::find($uid, (int) $id);
        $content = ResumeBuilder::sanitize($resume['content']);
        if ($request->query('ats') === '1' && Templates::find($content['settings']['template'])['ats_level'] !== 'strong') {
            $content['settings']['template'] = Templates::find($content['settings']['template'])['ats_alternative'] ?? 'meridian';
        }
        $response = match ($format) {
            'pdf' => Response::download(Exporter::pdf($content), Exporter::filename($content, 'pdf'), 'application/pdf'),
            'docx' => Response::download(Exporter::docx($content), Exporter::filename($content, 'docx'), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            'txt' => Response::download(Exporter::text($content), Exporter::filename($content, 'txt'), 'text/plain; charset=UTF-8'),
            'json' => Response::download(json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), Exporter::filename($content, 'json'), 'application/json'),
            default => throw new HttpException(404),
        };
        Audit::log('resume.exported', 'resume', (int) $resume['id'], ['format' => $format, 'template' => $content['settings']['template']]);
        return $response;
    }

    public function quality(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        $report = null;
        if ($job = self::jobReport($uid, $resume)) {
            // Coverage of this version itself (what a reader sees); the profile's items are kept for the "not visible" hints.
            $report = $job['match'];
            $report['coverage'] = JobMatcher::matchContent($job['analysis'], $resume['content'])['coverage'];
        }
        return $this->view('resumes/quality', [
            'title' => 'Quality Lab — ' . $resume['title'],
            'nav' => 'resumes',
            'resume' => $resume,
            'template' => Templates::find($resume['template_slug']),
            'result' => QualityChecker::run($resume['content'], $report),
            'hasReport' => $report !== null,
        ]);
    }

    /** QA-09: generate the export, re-extract its text and check it. */
    public function validateExport(Request $request, string $id): Response
    {
        $uid = $this->uid();
        RateLimiter::enforce('export:' . $uid, 30, 300);
        $resume = ResumeRepository::find($uid, (int) $id);
        $content = ResumeBuilder::sanitize($resume['content']);
        $format = $request->str('format') === 'docx' ? 'docx' : 'pdf';
        $bytes = $format === 'pdf' ? Exporter::pdf($content) : Exporter::docx($content);
        $result = ExportValidator::validate($content, $bytes, $format);
        if ($format === 'pdf') {
            $result['pages'] = preg_match_all('#/Type\s*/Page[^s]#', $bytes);
        }
        $result['text'] = mb_substr($result['text'], 0, 20000);
        return Response::json($result + ['format' => $format]);
    }

    public static function applyOrder(array $sections, array $preferred): array
    {
        $rank = array_flip($preferred);
        $indexed = array_map(fn ($s, $i) => [$s, $rank[$s['type']] ?? 50 + $i], $sections, array_keys($sections));
        usort($indexed, fn ($a, $b) => $a[1] <=> $b[1]);
        return array_column($indexed, 0);
    }
}
