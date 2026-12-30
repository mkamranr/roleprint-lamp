<?php

declare(strict_types=1);

namespace App\Modules\JobMatch;

use App\Core\Audit;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Modules\Controller;
use App\Modules\Resume\ResumeController;
use App\Services\CountryPacks;
use App\Services\GapAnswers;
use App\Services\JobMatcher;
use App\Services\ProfileRepository;
use App\Services\ResumeBuilder;
use App\Services\ResumeRepository;
use App\Services\Templates;
use App\Services\TextUtil;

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
        $analysis = JobMatcher::analyze($data['description'], $data['job_title'], JobMatcher::personalTerms($dna));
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
        $this->rematch($uid, $report, $jd, json_decode($report['analysis_json'], true)['answers'] ?? []); // always against the current profile
        [$report, $jd] = $this->load($uid, (int) $id);
        $data = json_decode($report['analysis_json'], true);
        $resumes = ResumeRepository::list($uid);
        $answers = $data['answers'] ?? [];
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
            'questions' => GapAnswers::questions($data['match'], $answers),
            'places' => GapAnswers::places(ProfileRepository::load($uid)),
            'answered' => $answers,
            'resumeAnswers' => $data['resume_answers'] ?? [],
        ]);
    }

    /**
     * "Do you have this experience?" answers. A yes adds the skill (and, if the user says where and what,
     * the tool and an achievement in their own words) to the master profile; the match is then recalculated.
     */
    public function answers(Request $request, string $id): Response
    {
        $uid = $this->uid();
        RateLimiter::enforce('jobmatch:' . $uid, 20, 300);
        [$report, $jd] = $this->load($uid, (int) $id);
        $data = json_decode($report['analysis_json'], true);
        $previous = $data['answers'] ?? [];
        $questions = GapAnswers::questions($data['match'], $previous);
        $input = array_filter((array) $request->input('answers', []), 'is_array');
        unset($input['custom']);
        if ($custom = GapAnswers::custom((array) $request->input('custom', []))) {
            $questions[] = $custom[0];
            $input['custom'] = $custom[1];
        }
        if ($request->str('save_to') === 'resume') {
            return $this->answersForResume($uid, $report, $data, $input, $questions);
        }
        $result = GapAnswers::apply($uid, $input, $questions);
        $resumeOnly = $data['resume_answers'] ?? [];
        foreach ($result['yes'] as $n) {
            unset($resumeOnly[mb_strtolower($n)]); // now in the profile itself
            $previous[mb_strtolower($n)] = 'yes';
        }
        foreach ($result['no'] as $n) {
            $previous[mb_strtolower($n)] = 'no';
        }
        foreach ($result['no'] as $n) {
            unset($resumeOnly[mb_strtolower($n)]);
        }
        $before = (int) $report['coverage_score'];
        $after = $this->rematch($uid, $report, $jd, $previous, false, $resumeOnly);
        if ($result['lines']) {
            // Remembered so a tailored resume keeps these achievements last in their role (see tailor()).
            $fresh = json_decode((string) Database::value('SELECT analysis_json FROM job_match_reports WHERE id = ? AND user_id = ?', [$report['id'], $uid]), true) ?: [];
            $fresh['added_lines'] = array_slice(array_values(array_unique(array_merge($fresh['added_lines'] ?? [], $result['lines']))), -200);
            Database::update('job_match_reports', ['analysis_json' => json_encode($fresh, JSON_UNESCAPED_UNICODE)], ['id' => $report['id'], 'user_id' => $uid]);
        }
        Audit::log('jobmatch.answered', 'job_match_report', (int) $report['id'], ['yes' => count($result['yes']), 'no' => count($result['no']), 'skills' => $result['skills'], 'achievements' => $result['bullets']]);
        if (!$result['yes'] && !$result['no']) {
            return $this->redirect("/job-match/{$report['id']}#experience-questions")->with('info', 'No answers were selected.');
        }
        $parts = [];
        if ($result['yes']) {
            $parts[] = 'Saved ' . count($result['yes']) . ' “yes” answer' . (count($result['yes']) > 1 ? 's' : '') . ' to your profile'
                . ($result['bullets'] ? ' (' . $result['bullets'] . ' new achievement' . ($result['bullets'] > 1 ? 's' : '') . ')' : '');
        }
        if ($result['no']) {
            $parts[] = count($result['no']) . ' marked as not your experience';
        }
        $msg = implode('; ', $parts) . ". Coverage $before% → $after%.";
        if ($result['yes']) {
            $msg .= ' Tailoring and AI suggestions can now use them.';
        }
        return $this->redirect("/job-match/{$report['id']}#experience-questions")->with('success', $msg);
    }

    /** "Use in this tailored resume only": answers are kept with the report and never written to the profile. */
    private function answersForResume(int $uid, array $report, array $data, array $input, array $questions): Response
    {
        $result = GapAnswers::collect($input, $questions, GapAnswers::places(ProfileRepository::load($uid)));
        if (!$result['yes'] && !$result['no']) {
            return $this->redirect("/job-match/{$report['id']}#experience-questions")->with('info', 'No answers were selected.');
        }
        $previous = $data['answers'] ?? [];
        $resumeOnly = $data['resume_answers'] ?? [];
        foreach ($result['yes'] as $k => $a) {
            $previous[$k] = 'resume';
            $resumeOnly[$k] = $a;
        }
        foreach ($result['no'] as $name) {
            $previous[mb_strtolower($name)] = 'no';
            unset($resumeOnly[mb_strtolower($name)]);
        }
        $data['answers'] = $previous;
        $data['resume_answers'] = $resumeOnly;
        Database::update('job_match_reports', ['analysis_json' => json_encode($data, JSON_UNESCAPED_UNICODE)], ['id' => $report['id'], 'user_id' => $uid]);
        Audit::log('jobmatch.answered', 'job_match_report', (int) $report['id'], ['yes' => count($result['yes']), 'no' => count($result['no']), 'resume_only' => true]);
        $with = (int) JobMatcher::match($data['analysis'], GapAnswers::overlay(ProfileRepository::load($uid), $resumeOnly))['coverage'];
        $parts = [];
        if ($result['yes']) {
            $parts[] = count($result['yes']) . ' “yes” answer' . (count($result['yes']) > 1 ? 's' : '') . ' will be added to the tailored resume you create below — not to your profile';
        }
        if ($result['no']) {
            $parts[] = count($result['no']) . ' marked as not your experience';
        }
        return $this->redirect("/job-match/{$report['id']}#tailor")->with('success', implode('; ', $parts) . ". Coverage with these answers: $with% (your profile alone: {$report['coverage_score']}%).");
    }

    /** Re-reads the job description (with the current skills dictionary) and checks it against the current profile. */
    public function refresh(Request $request, string $id): Response
    {
        $uid = $this->uid();
        RateLimiter::enforce('jobmatch:' . $uid, 20, 300);
        [$report, $jd] = $this->load($uid, (int) $id);
        $data = json_decode($report['analysis_json'], true);
        $before = (int) $report['coverage_score'];
        $after = $this->rematch($uid, $report, $jd, $data['answers'] ?? [], true);
        return $this->redirect("/job-match/{$report['id']}")->with('success', "Match refreshed against your current profile. Coverage $before% → $after%.");
    }

    /**
     * Requirements the user picked from the AI's "the automatic check missed these" list. Each one is checked
     * again against the job ad: its quoted words must be in it. Stored with the report and merged on every check.
     */
    public function addRequirements(Request $request, string $id): Response
    {
        $uid = $this->uid();
        RateLimiter::enforce('jobmatch:' . $uid, 20, 300);
        [$report, $jd] = $this->load($uid, (int) $id);
        $data = json_decode($report['analysis_json'], true);
        $extra = [];
        foreach ($data['extra_requirements'] ?? [] as $r) {
            $extra[mb_strtolower($r['name'])] = $r;
        }
        $added = 0;
        foreach (array_slice((array) ($request->json()['items'] ?? []), 0, 12) as $item) {
            $name = trim(preg_replace('/\s+/u', ' ', str_replace(['<', '>'], ' ', (string) ($item['name'] ?? ''))) ?? '');
            $quote = mb_substr(trim((string) ($item['quote'] ?? '')), 0, 240);
            if (mb_strlen($name) < 2 || mb_strlen($name) > 60 || isset($extra[mb_strtolower($name)]) || !JobMatcher::quoteInText($quote, (string) $jd['description_text'])) {
                continue;
            }
            $extra[mb_strtolower($name)] = ['name' => $name, 'importance' => ($item['importance'] ?? '') === 'preferred' ? 'preferred' : 'required', 'context' => $quote];
            $added++;
        }
        if ($added) {
            $data['extra_requirements'] = array_slice(array_values($extra), 0, 30);
            Database::update('job_match_reports', ['analysis_json' => json_encode($data, JSON_UNESCAPED_UNICODE)], ['id' => $report['id'], 'user_id' => $uid]);
            [$report] = $this->load($uid, (int) $id);
            $this->rematch($uid, $report, $jd, $data['answers'] ?? []);
            Audit::log('jobmatch.requirements_added', 'job_match_report', (int) $report['id'], ['count' => $added]);
            Session::flash('success', "Added $added requirement" . ($added > 1 ? 's' : '') . ' the automatic check missed. Answer them in “Do you have this experience?”.');
        }
        return Response::json(['added' => $added]);
    }

    /** Removes a requirement the user added from the AI list. */
    public function removeRequirement(Request $request, string $id): Response
    {
        $uid = $this->uid();
        [$report, $jd] = $this->load($uid, (int) $id);
        $data = json_decode($report['analysis_json'], true);
        $name = mb_strtolower($request->str('name'));
        $data['extra_requirements'] = array_values(array_filter($data['extra_requirements'] ?? [], fn ($r) => mb_strtolower($r['name']) !== $name));
        Database::update('job_match_reports', ['analysis_json' => json_encode($data, JSON_UNESCAPED_UNICODE)], ['id' => $report['id'], 'user_id' => $uid]);
        [$report] = $this->load($uid, (int) $id);
        $this->rematch($uid, $report, $jd, $data['answers'] ?? []);
        return $this->redirect("/job-match/{$report['id']}")->with('success', 'Requirement removed from this match.');
    }

    /** Deletes a match report. The job description goes too, unless an application or resume still uses it. */
    public function destroy(Request $request, string $id): Response
    {
        $uid = $this->uid();
        [$report, $jd] = $this->load($uid, (int) $id);
        Database::transaction(function () use ($uid, $report, $jd) {
            Database::delete('job_match_reports', ['id' => $report['id'], 'user_id' => $uid]);
            $used = (int) Database::value('SELECT COUNT(*) FROM applications WHERE user_id = ? AND job_description_id = ?', [$uid, $jd['id']])
                + (int) Database::value('SELECT COUNT(*) FROM resumes WHERE user_id = ? AND job_description_id = ?', [$uid, $jd['id']])
                + (int) Database::value('SELECT COUNT(*) FROM job_match_reports WHERE user_id = ? AND job_description_id = ?', [$uid, $jd['id']]);
            if (!$used) {
                Database::delete('job_descriptions', ['id' => $jd['id'], 'user_id' => $uid]);
            }
        });
        Audit::log('jobmatch.deleted', 'job_match_report', (int) $report['id']);
        return $this->redirect('/job-match')->with('success', 'Match report deleted. Tailored resumes and applications made from it were kept.');
    }

    /**
     * Re-reads the job ad (dictionary + the user's own skill names + requirements they added) and checks it
     * against the current profile. Writes only when something changed. Returns the coverage.
     */
    private function rematch(int $uid, array $report, array $jd, array $answers, bool $reanalyze = true, ?array $resumeOnly = null): int
    {
        $data = json_decode($report['analysis_json'], true);
        $resumeOnly ??= $data['resume_answers'] ?? [];
        $dna = ProfileRepository::load($uid);
        $analysis = JobMatcher::withExtraRequirements(
            JobMatcher::analyze($jd['description_text'], $jd['job_title'], JobMatcher::personalTerms($dna)),
            $data['extra_requirements'] ?? []
        );
        $match = JobMatcher::match($analysis, $dna);
        $next = array_merge($data, ['analysis' => $analysis, 'match' => $match, 'answers' => $answers, 'resume_answers' => $resumeOnly]);
        if ($next != $data) {
            Database::update('job_match_reports', [
                'analysis_json' => json_encode($next, JSON_UNESCAPED_UNICODE),
                'coverage_score' => $match['coverage'],
            ], ['id' => $report['id'], 'user_id' => $uid]);
        }
        return (int) $match['coverage'];
    }

    private static function lineKey(string $text): string
    {
        return mb_strtolower(rtrim(trim($text), '.!? '));
    }

    /**
     * Bullets that came from job-match answers, as a set of lineKey()s: profile bullets marked when
     * they were added, lines recorded with this report, and lines added by resume-only answers.
     */
    private static function answerLines(array $profileDna, array $dna, array $recorded): array
    {
        $set = [];
        foreach ($recorded as $line) {
            $set[self::lineKey((string) $line)] = true;
        }
        foreach ($dna['experience'] as $e) {
            foreach ($e['bullets'] as $b) {
                if (($b['evidence_note'] ?? '') === 'Added from a job-match answer' || str_starts_with((string) ($b['id'] ?? ''), 'answer')) {
                    $set[self::lineKey((string) $b['bullet_text'])] = true;
                }
            }
        }
        $before = array_column($profileDna['projects'], 'description', 'id');
        foreach ($dna['projects'] as $p) {
            $old = array_map([self::class, 'lineKey'], TextUtil::lines((string) ($before[$p['id']] ?? '')));
            foreach (TextUtil::lines((string) $p['description']) as $line) {
                if (!in_array(self::lineKey($line), $old, true)) {
                    $set[self::lineKey($line)] = true; // added by a resume-only answer
                }
            }
        }
        return $set;
    }

    /** JOB-06: create a new tailored version; the master profile is never modified. */
    public function tailor(Request $request, string $id): Response
    {
        $uid = $this->uid();
        [$report, $jd] = $this->load($uid, (int) $id);
        $this->rematch($uid, $report, $jd, json_decode($report['analysis_json'], true)['answers'] ?? []);
        [$report, $jd] = $this->load($uid, (int) $id);
        $data = json_decode($report['analysis_json'], true);
        $analysis = $data['analysis'];
        $accepted = (array) $request->input('accept', []);
        $template = Templates::find($request->str('template')) ? $request->str('template') : 'meridian';
        $dna = ProfileRepository::load($uid);
        $profileDna = $dna;
        // Answers the user gave for this resume only: added to this version, never to the profile.
        $resumeOnly = $request->bool('use_answers') ? ($data['resume_answers'] ?? []) : [];
        if ($resumeOnly) {
            $dna = GapAnswers::overlay($dna, $resumeOnly);
        }
        $added = self::answerLines($profileDna, $dna, $data['added_lines'] ?? []);

        $options = [
            'template' => $template,
            'country' => $jd['country_code'],
            'target_role' => in_array('headline', $accepted, true) ? $jd['job_title'] : null,
            'job_description_id' => (int) $jd['id'],
        ];
        if (in_array('reorder', $accepted, true)) {
            $options['rank'] = function (string $type, array $item) use ($analysis, $added): float {
                if ($type === 'bullet' && isset($added[self::lineKey($item['text'])])) {
                    return -1.0; // achievements added from job-match answers stay last in their role
                }
                $text = $type === 'bullet' ? $item['text'] : implode(' ', [$item['title'] ?? '', $item['subtitle'] ?? '', implode(' ', $item['bullets'] ?? []), implode(' ', $item['tags'] ?? [])]);
                return JobMatcher::relevance($text, $analysis)['score'];
            };
        }
        $content = ResumeBuilder::fromProfile($dna, $options);
        if (!in_array('headline', $accepted, true)) {
            $content['meta']['target_role'] = $jd['job_title'];
        }
        $content['meta']['job_answers'] = array_values($resumeOnly);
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
        if ($resumeOnly) {
            $changes[] = 'Added ' . count($resumeOnly) . ' of your job-match answers to this version only (' . implode(', ', array_map(fn ($a) => $a['requirement'], array_slice(array_values($resumeOnly), 0, 6))) . (count($resumeOnly) > 6 ? ', …' : '') . ')';
        }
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
        $resumeCoverage = (int) JobMatcher::matchContent($analysis, $content)['coverage'];
        return $this->redirect("/resumes/$resumeId/edit")->with('success', "Tailored version created. This resume now matches $resumeCoverage% of the job description (your profile alone: {$report['coverage_score']}%). Your master profile was not changed." . ($resumeOnly ? ' Your resume-only answers are in this version only (they stay there even after “Refresh from profile”).' : ''));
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
