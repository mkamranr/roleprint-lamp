<?php

declare(strict_types=1);

namespace App\Modules\JobMatch;

use App\Core\Audit;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Modules\Controller;
use App\Modules\Resume\ResumeController;
use App\Services\CountryPacks;
use App\Services\JobMatcher;
use App\Services\ProfileRepository;
use App\Services\ResumeBuilder;
use App\Services\ResumeRepository;
use App\Services\Templates;

final class JobMatchController extends Controller
{
    public function index(Request $request): Response
    {
        $uid = $this->uid();
        $recent = Database::select(
            'SELECT r.id, r.coverage_score, r.created_at, j.job_title, j.company, j.country_code FROM job_match_reports r JOIN job_descriptions j ON j.id = r.job_description_id WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 8',
            [$uid]
        );
        $settings = Database::first('SELECT default_country_code FROM user_settings WHERE user_id = ?', [$uid]);
        return $this->view('jobmatch/index', [
            'title' => 'Job Match Studio',
            'nav' => 'jobmatch',
            'recent' => $recent,
            'countries' => CountryPacks::options(),
            'defaultCountry' => $settings['default_country_code'] ?? null,
            'sample' => $request->query('sample') ? \App\Services\DemoSeeder::sampleJob() : null,
        ]);
    }

    public function analyze(Request $request): Response
    {
        $uid = $this->uid();
        RateLimiter::enforce('jobmatch:' . $uid, 20, 300);
        $data = Validator::validate($request->all(), [
            'job_title' => 'required|max:160',
            'company' => 'max:160',
            'country' => 'in:' . implode(',', array_keys(CountryPacks::all())),
            'description' => 'required|min:80|max:20000',
            'source_url' => 'url|max:255',
        ], ['description' => 'Job description']);
        $dna = ProfileRepository::load($uid);
        // The job description is untrusted text: it is only pattern-matched, never executed or used as instructions.
        $analysis = JobMatcher::analyze($data['description'], $data['job_title']);
        $match = JobMatcher::match($analysis, $dna);
        $reportId = Database::transaction(function () use ($uid, $data, $analysis, $match) {
            $jdId = Database::insert('job_descriptions', [
                'user_id' => $uid,
                'company' => $data['company'],
                'job_title' => $data['job_title'],
                'country_code' => $data['country'],
                'description_text' => $data['description'],
                'source_url' => $data['source_url'],
                'created_at' => now(),
            ]);
            return Database::insert('job_match_reports', [
                'user_id' => $uid,
                'job_description_id' => $jdId,
                'analysis_json' => json_encode(['analysis' => $analysis, 'match' => $match], JSON_UNESCAPED_UNICODE),
                'coverage_score' => $match['coverage'],
                'created_at' => now(),
            ]);
        });
        Audit::log('jobmatch.analyzed', 'job_match_report', $reportId, ['requirements' => count($match['items'])]);
        return $this->redirect("/job-match/$reportId");
    }

    public function show(Request $request, string $id): Response
    {
        $uid = $this->uid();
        [$report, $jd] = $this->load($uid, (int) $id);
        $data = json_decode($report['analysis_json'], true);
        $resumes = ResumeRepository::list($uid);
        return $this->view('jobmatch/show', [
            'title' => 'Match: ' . $jd['job_title'],
            'nav' => 'jobmatch',
            'report' => $report,
            'jd' => $jd,
            'analysis' => $data['analysis'],
            'match' => $data['match'],
            'country' => CountryPacks::find($jd['country_code']),
            'templates' => Templates::all(),
            'resumes' => $resumes,
            'aiAvailable' => \App\Services\AI\AIService::status($uid)['available'],
        ]);
    }

    /** JOB-06: create a new tailored version; the master profile is never modified. */
    public function tailor(Request $request, string $id): Response
    {
        $uid = $this->uid();
        [$report, $jd] = $this->load($uid, (int) $id);
        $data = json_decode($report['analysis_json'], true);
        $analysis = $data['analysis'];
        $accepted = (array) $request->input('accept', []);
        $template = Templates::find($request->str('template')) ? $request->str('template') : 'meridian';
        $dna = ProfileRepository::load($uid);

        $options = [
            'template' => $template,
            'country' => $jd['country_code'],
            'target_role' => in_array('headline', $accepted, true) ? $jd['job_title'] : null,
            'job_description_id' => (int) $jd['id'],
        ];
        if (in_array('reorder', $accepted, true)) {
            $options['rank'] = function (string $type, array $item) use ($analysis): float {
                $text = $type === 'bullet' ? $item['text'] : implode(' ', [$item['title'] ?? '', $item['subtitle'] ?? '', implode(' ', $item['bullets'] ?? []), implode(' ', $item['tags'] ?? [])]);
                return JobMatcher::relevance($text, $analysis)['score'];
            };
        }
        $content = ResumeBuilder::fromProfile($dna, $options);
        if (!in_array('headline', $accepted, true)) {
            $content['meta']['target_role'] = $jd['job_title'];
        }
        $changes = [];
        if (in_array('add_skills', $accepted, true)) {
            $evidenced = array_filter($data['match']['items'], fn ($i) => $i['type'] === 'skill' && $i['status'] === 'supported');
            foreach ($content['sections'] as &$section) {
                if ($section['type'] !== 'skills') {
                    continue;
                }
                $have = array_map(fn ($i) => mb_strtolower($i['title']), $section['items']);
                $new = [];
                foreach ($evidenced as $ev) {
                    if (!in_array(mb_strtolower($ev['requirement']), $have, true)) {
                        $entry = ResumeBuilder::entry('skills', ['id' => 0, 'name' => $ev['requirement'], 'category' => '']);
                        $entry['sid'] = 'evidence:' . ($ev['evidence'][0]['kind'] ?? 'profile');
                        $new[] = $entry;
                        $changes[] = 'Added evidenced skill ' . $ev['requirement'];
                    }
                }
                $section['items'] = array_merge($new, $section['items']);
                $section['visible'] = $section['visible'] || (bool) $new;
            }
            unset($section);
        }
        // AI-04 suggestions the user picked on the report page (their own approved text, like editor input).
        [$content, $aiApplied] = ResumeBuilder::applyRewrites($content, (array) $request->input('ai_rewrites', []), $request->str('ai_summary'));
        if ($aiApplied) {
            $changes[] = "Applied $aiApplied AI wording suggestion" . ($aiApplied > 1 ? 's' : '') . ' you approved';
        }
        if ($order = Templates::preferredOrder($template)) {
            $content['sections'] = ResumeController::applyOrder($content['sections'], $order);
        }
        if (in_array('reorder', $accepted, true)) {
            $changes[] = 'Reordered skills, projects and bullets by relevance';
        }
        if (in_array('headline', $accepted, true)) {
            $changes[] = 'Headline set to target title';
        }
        $title = mb_substr($request->str('title') ?: ($jd['job_title'] . ($jd['company'] ? ' — ' . $jd['company'] : '')), 0, 160);
        $resumeId = ResumeRepository::create($uid, $title, $content, 'tailored', (int) $jd['id'], 'Tailored to ' . $jd['job_title'] . ($changes ? ': ' . implode('; ', $changes) : ''));
        Database::update('job_match_reports', ['resume_id' => $resumeId], ['id' => $report['id'], 'user_id' => $uid]);

        if ($request->bool('create_application')) {
            Database::insert('applications', [
                'user_id' => $uid,
                'job_description_id' => $jd['id'],
                'resume_id' => $resumeId,
                'company' => $jd['company'] ?: 'Unknown company',
                'job_title' => $jd['job_title'],
                'country_code' => $jd['country_code'],
                'status' => 'planned',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        Audit::log('resume.tailored', 'resume', $resumeId, ['report' => (int) $report['id'], 'accepted' => array_values(array_map('strval', $accepted)), 'ai_applied' => $aiApplied]);
        if ($aiApplied) {
            Audit::log('ai.accepted', 'resume', $resumeId, ['action' => 'job_match', 'count' => $aiApplied]);
        }
        return $this->redirect("/resumes/$resumeId/edit")->with('success', 'Tailored version created. Your master profile was not changed.');
    }

    private function load(int $uid, int $id): array
    {
        $report = Database::first('SELECT * FROM job_match_reports WHERE id = ? AND user_id = ?', [$id, $uid]);
        if (!$report) {
            throw new HttpException(404);
        }
        $jd = Database::first('SELECT * FROM job_descriptions WHERE id = ? AND user_id = ?', [$report['job_description_id'], $uid]);
        return [$report, $jd];
    }
}
