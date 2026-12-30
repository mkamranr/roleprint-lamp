<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Database;
use App\Services\DemoSeeder;
use App\Services\GapAnswers;
use Tests\TestCase;

final class GapAnswersTest extends TestCase
{
    private function report(array $u, string $extra): int
    {
        $job = DemoSeeder::sampleJob();
        $this->call('POST', '/job-match', ['job_title' => 'AI Engineer', 'company' => 'Example', 'country' => 'NL', 'description' => $job['description_text'] . "\n" . $extra], as: $u);
        return (int) Database::value('SELECT MAX(id) FROM job_match_reports WHERE user_id = ?', [$u['id']]);
    }

    private function skills(array $u): array
    {
        return array_column(Database::select('SELECT name FROM skills WHERE user_id = ?', [$u['id']]), 'name');
    }

    private function stored(int $id): array
    {
        return json_decode((string) Database::value('SELECT analysis_json FROM job_match_reports WHERE id = ?', [$id]), true);
    }

    public function test_questions_cover_missing_skills_and_yes_answers_become_profile_evidence(): void
    {
        $u = $this->user();
        $id = $this->report($u, "Required: hands-on experience with Azure AI Foundry, Semantic Kernel and Haskell.");
        $data = $this->stored($id);
        $questions = GapAnswers::questions($data['match']);
        $byName = array_column($questions, null, 'requirement');
        $this->assertArrayHasKey('Azure AI Foundry', $byName);
        $this->assertArrayHasKey('Semantic Kernel', $byName);
        $this->assertArrayHasKey('Haskell', $byName);
        $this->assertSame('Have you worked with Azure AI Foundry?', $byName['Azure AI Foundry']['question']);

        $page = $this->call('GET', "/job-match/$id", as: $u);
        $this->assertStringContainsString('Do you have this experience?', $page->body);
        $this->assertStringContainsString('Have you worked with Semantic Kernel?', $page->body);

        $exp = Database::first('SELECT id, technologies_json FROM experiences WHERE user_id = ? ORDER BY id LIMIT 1', [$u['id']]);
        $before = (int) Database::value('SELECT coverage_score FROM job_match_reports WHERE id = ?', [$id]);
        $r = $this->call('POST', "/job-match/$id/answers", ['answers' => [
            $byName['Azure AI Foundry']['key'] => ['answer' => 'yes', 'where' => 'exp:' . $exp['id'], 'detail' => "built a support assistant on it\x07 for   3 teams"],
            $byName['Semantic Kernel']['key'] => ['answer' => 'yes', 'where' => 'skills', 'detail' => 'ignored without a role'],
            $byName['Haskell']['key'] => ['answer' => 'no'],
        ]], as: $u);
        $this->assertSame(302, $r->status);

        $skills = $this->skills($u);
        $this->assertContains('Azure AI Foundry', $skills);
        $this->assertContains('Semantic Kernel', $skills);
        $this->assertNotContains('Haskell', $skills);
        $tech = json_decode((string) Database::value('SELECT technologies_json FROM experiences WHERE id = ?', [$exp['id']]), true);
        $this->assertContains('Azure AI Foundry', $tech);
        $bullet = Database::value("SELECT bullet_text FROM experience_bullets WHERE experience_id = ? AND evidence_note = 'Added from a job-match answer'", [$exp['id']]);
        $this->assertSame('Built a support assistant on it for 3 teams.', $bullet); // control characters and extra spaces removed
        $this->assertSame(1, (int) Database::value("SELECT COUNT(*) FROM experience_bullets WHERE user_id = ? AND evidence_note = 'Added from a job-match answer'", [$u['id']]));

        $data = $this->stored($id);
        $this->assertSame(['azure ai foundry' => 'yes', 'semantic kernel' => 'yes', 'haskell' => 'no'], $data['answers']);
        $items = array_column($data['match']['items'], null, 'requirement');
        $this->assertSame('supported', $items['Azure AI Foundry']['status']);
        $this->assertNotSame('supported', $items['Haskell']['status']);
        $this->assertGreaterThan($before, (int) Database::value('SELECT coverage_score FROM job_match_reports WHERE id = ?', [$id]));
        $this->assertStringContainsString('Coverage', $_SESSION['_flash_next']['success'] ?? '');

        // Answered questions keep their answer; a "no" is passed to the AI so it does not ask again.
        $again = array_column(GapAnswers::questions($data['match'], $data['answers']), null, 'requirement');
        $this->assertSame('no', $again['Haskell']['previous']);

        // A tailored resume can now include the newly evidenced skill.
        $this->call('POST', "/job-match/$id/tailor", ['accept' => ['add_skills'], 'title' => 'T', 'template' => 'meridian'], as: $u);
        $text = \App\Services\Exporter::text(json_decode((string) Database::value("SELECT content_json FROM resumes WHERE user_id = ? AND source_type = 'tailored'", [$u['id']]), true));
        $this->assertStringContainsString('Azure AI Foundry', $text);
        $this->assertStringNotContainsString('Haskell', $text);
    }

    public function test_answers_cannot_touch_other_users_records_or_add_unasked_skills(): void
    {
        $other = $this->user('b@example.com');
        $otherExp = (int) Database::value('SELECT id FROM experiences WHERE user_id = ? LIMIT 1', [$other['id']]);
        $otherTech = Database::value('SELECT technologies_json FROM experiences WHERE id = ?', [$otherExp]);
        $u = $this->user();
        $id = $this->report($u, 'Required: experience with Haskell.');
        $q = array_column(GapAnswers::questions($this->stored($id)['match']), null, 'requirement')['Haskell'];

        $this->call('POST', "/job-match/$id/answers", ['answers' => [
            $q['key'] => ['answer' => 'yes', 'where' => "exp:$otherExp", 'detail' => 'should not land anywhere else'],
            'deadbeef00' => ['answer' => 'yes'],
        ]], as: $u);
        $this->assertSame($otherTech, Database::value('SELECT technologies_json FROM experiences WHERE id = ?', [$otherExp]));
        $this->assertSame(0, (int) Database::value('SELECT COUNT(*) FROM experience_bullets WHERE experience_id = ? AND evidence_note = ?', [$otherExp, 'Added from a job-match answer']));
        $this->assertContains('Haskell', $this->skills($u)); // falls back to the skills list
        $this->assertSame(1, count(array_filter($this->skills($u), fn ($n) => $n === 'Haskell')));

        // Someone else's report is not reachable.
        $this->assertSame(404, $this->call('POST', "/job-match/$id/answers", ['answers' => []], as: $other)->status);
    }

    public function test_user_can_add_their_own_item_and_refresh_an_old_report(): void
    {
        $u = $this->user();
        $id = $this->report($u, 'Nice to have: Microsoft Purview.');
        $proj = Database::first('SELECT id, description FROM projects WHERE user_id = ? LIMIT 1', [$u['id']]);
        $this->call('POST', "/job-match/$id/answers", ['custom' => ['skill' => 'microsoft purview', 'where' => 'proj:' . $proj['id'], 'detail' => 'applied sensitivity labels to the knowledge base']], as: $u);
        $this->assertContains('Microsoft Purview', $this->skills($u));
        $desc = (string) Database::value('SELECT description FROM projects WHERE id = ?', [$proj['id']]);
        $this->assertStringEndsWith("\nApplied sensitivity labels to the knowledge base.", $desc);

        // An old report analysed before the dictionary knew a term picks it up on "Re-check match".
        $data = $this->stored($id);
        $data['analysis']['skills'] = [];
        $data['match']['items'] = [];
        Database::update('job_match_reports', ['analysis_json' => json_encode($data)], ['id' => $id]);
        $this->call('POST', "/job-match/$id/refresh", [], as: $u);
        $items = array_column($this->stored($id)['match']['items'], null, 'requirement');
        $this->assertSame('supported', $items['Microsoft Purview']['status'] ?? null);
    }

    public function test_languages_and_soft_skills_get_fitting_questions(): void
    {
        $u = $this->user();
        $id = $this->report($u, 'Required: fluent Japanese and strong stakeholder management.');
        $q = array_column(GapAnswers::questions($this->stored($id)['match']), null, 'requirement');
        $this->assertSame('Do you speak Japanese at a working level?', $q['Japanese']['question']);
        $this->call('POST', "/job-match/$id/answers", ['answers' => [$q['Japanese']['key'] => ['answer' => 'yes', 'detail' => 'Native']]], as: $u);
        $this->assertSame('Native', Database::value("SELECT level FROM languages WHERE user_id = ? AND name = 'Japanese'", [$u['id']]));
        $this->assertNotContains('Japanese', $this->skills($u));
    }

    public function test_skills_list_counts_as_a_match_and_reports_follow_the_profile(): void
    {
        $u = $this->user();
        $id = $this->report($u, 'Required: Rust and Elixir experience.');
        $items = array_column($this->stored($id)['match']['items'], null, 'requirement');
        $this->assertNotSame('supported', $items['Rust']['status']);
        $before = (int) Database::value('SELECT coverage_score FROM job_match_reports WHERE id = ?', [$id]);

        // Add Rust to the Skills list only, and Elixir to the summary only.
        $pid = (int) Database::value('SELECT id FROM career_profiles WHERE user_id = ?', [$u['id']]);
        Database::insert('skills', ['user_id' => $u['id'], 'profile_id' => $pid, 'name' => 'Rust', 'sort_order' => 99, 'created_at' => now(), 'updated_at' => now()]);
        Database::execute("UPDATE career_profiles SET summary = summary || ' Curious about Elixir.' WHERE id = ?", [$pid]);

        // Opening the report re-checks it against the current profile.
        $page = $this->call('GET', "/job-match/$id", as: $u);
        $this->assertStringContainsString('Skills list</span>', $page->body);
        $items = array_column($this->stored($id)['match']['items'], null, 'requirement');
        $this->assertSame('supported', $items['Rust']['status']);
        $this->assertTrue($items['Rust']['listed']);
        $this->assertSame('partial', $items['Elixir']['status']);
        $this->assertGreaterThan($before, (int) Database::value('SELECT coverage_score FROM job_match_reports WHERE id = ?', [$id]));

        // Listed skills are offered as optional "make it stronger" questions, not as gaps.
        $q = array_column(GapAnswers::questions($this->stored($id)['match']), null, 'requirement');
        $this->assertTrue($q['Rust']['strengthen']);
        $this->assertStringContainsString('Make your listed skills stronger', $page->body);

        // Saying where it was used turns it into evidence from that role.
        $exp = (int) Database::value('SELECT id FROM experiences WHERE user_id = ? ORDER BY id LIMIT 1', [$u['id']]);
        $this->call('POST', "/job-match/$id/answers", ['answers' => [$q['Rust']['key'] => ['answer' => 'yes', 'where' => "exp:$exp"]]], as: $u);
        $items = array_column($this->stored($id)['match']['items'], null, 'requirement');
        $this->assertSame('supported', $items['Rust']['status']);
        $this->assertFalse($items['Rust']['listed']);
        $this->assertSame(1, count(array_filter($this->skills($u), fn ($n) => $n === 'Rust')));
    }

    public function test_answers_can_go_to_one_tailored_resume_without_touching_the_profile(): void
    {
        $u = $this->user();
        $id = $this->report($u, 'Required: hands-on experience with Azure AI Foundry and Semantic Kernel. Nice to have: Japanese.');
        $q = array_column(GapAnswers::questions($this->stored($id)['match']), null, 'requirement');
        $exp = (int) Database::value('SELECT id FROM experiences WHERE user_id = ? ORDER BY id LIMIT 1', [$u['id']]);
        $snapshot = fn () => [
            $this->skills($u),
            Database::select('SELECT technologies_json FROM experiences WHERE user_id = ? ORDER BY id', [$u['id']]),
            (int) Database::value('SELECT COUNT(*) FROM experience_bullets WHERE user_id = ?', [$u['id']]),
            (int) Database::value('SELECT COUNT(*) FROM languages WHERE user_id = ?', [$u['id']]),
        ];
        $before = $snapshot();
        $coverage = (int) Database::value('SELECT coverage_score FROM job_match_reports WHERE id = ?', [$id]);

        $r = $this->call('POST', "/job-match/$id/answers", ['save_to' => 'resume', 'answers' => [
            $q['Azure AI Foundry']['key'] => ['answer' => 'yes', 'where' => "exp:$exp", 'detail' => 'built a support assistant on Azure AI Foundry'],
            $q['Japanese']['key'] => ['answer' => 'yes', 'detail' => 'Conversational'],
            $q['Semantic Kernel']['key'] => ['answer' => 'no'],
        ], 'custom' => ['skill' => 'Prompt Flow', 'where' => 'skills']], as: $u);
        $this->assertSame(302, $r->status);
        $this->assertStringContainsString('not to your profile', $_SESSION['_flash_next']['success'] ?? '');

        // Profile and stored coverage are untouched.
        $this->assertSame($before, $snapshot());
        $this->assertSame($coverage, (int) Database::value('SELECT coverage_score FROM job_match_reports WHERE id = ?', [$id]));
        $data = $this->stored($id);
        $this->assertSame(['azure ai foundry', 'japanese', 'prompt flow'], array_keys($data['resume_answers']));
        $this->assertSame('resume', $data['answers']['azure ai foundry']);
        $this->assertSame('no', $data['answers']['semantic kernel']);

        // Page offers them for the tailored resume and keeps the answers filled in.
        $page = $this->call('GET', "/job-match/$id", as: $u)->body;
        $this->assertStringContainsString('Add my answers to this resume only', $page);
        $this->assertStringContainsString('This resume only', $page);
        $this->assertStringContainsString('value="built a support assistant on Azure AI Foundry"', $page);
        $this->assertArrayHasKey('resume_answers', $this->stored($id), 'opening the report keeps them');

        // The tailored resume contains them; the profile still does not.
        $this->call('POST', "/job-match/$id/tailor", ['use_answers' => '1', 'accept' => ['add_skills'], 'title' => 'With answers', 'template' => 'meridian'], as: $u);
        $content = json_decode((string) Database::value("SELECT content_json FROM resumes WHERE user_id = ? AND title = 'With answers'", [$u['id']]), true);
        $text = \App\Services\Exporter::text($content);
        $this->assertStringContainsString('Azure AI Foundry', $text);
        $this->assertStringContainsString('Built a support assistant on Azure AI Foundry.', $text);
        $this->assertStringContainsString('Prompt Flow', $text);
        $this->assertStringContainsString('Japanese', $text);
        $this->assertStringNotContainsString('Semantic Kernel', $text);
        $this->assertSame($before, $snapshot());

        // Without the option, they are left out.
        $this->call('POST', "/job-match/$id/tailor", ['accept' => [], 'title' => 'Without', 'template' => 'meridian'], as: $u);
        $text = \App\Services\Exporter::text(json_decode((string) Database::value("SELECT content_json FROM resumes WHERE user_id = ? AND title = 'Without'", [$u['id']]), true));
        $this->assertStringNotContainsString('Azure AI Foundry', $text);

        // Saving the same answer to the profile later moves it out of the resume-only list.
        $q = array_column(GapAnswers::questions($this->stored($id)['match'], $this->stored($id)['answers']), null, 'requirement');
        $this->call('POST', "/job-match/$id/answers", ['save_to' => 'profile', 'answers' => [$q['Azure AI Foundry']['key'] => ['answer' => 'yes', 'where' => 'skills']]], as: $u);
        $this->assertContains('Azure AI Foundry', $this->skills($u));
        $this->assertArrayNotHasKey('azure ai foundry', $this->stored($id)['resume_answers']);
    }

    public function test_added_bullets_follow_the_style_of_the_role(): void
    {
        $this->assertSame('Built an assistant', GapAnswers::styled('built an assistant', ['Led a team', 'Shipped a product.', 'Ran workshops']));
        $this->assertSame('Built an assistant', GapAnswers::styled('built an assistant.', ['Led a team', 'Ran workshops']));
        $this->assertSame('Built an assistant.', GapAnswers::styled('built an assistant', ['Led a team.', 'Ran workshops.']));
        $this->assertSame('Built an assistant.', GapAnswers::styled('built an assistant', []));
    }

    /** The bullets of one entry in the newest resume, found by its source id (e.g. experience:3). */
    private function resumeBullets(array $u, string $sid): array
    {
        $content = json_decode((string) Database::value('SELECT content_json FROM resumes WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$u['id']]), true);
        foreach ($content['sections'] as $s) {
            foreach ($s['items'] ?? [] as $it) {
                if (($it['sid'] ?? '') === $sid) {
                    return $it['bullets'];
                }
            }
        }
        $this->fail("No $sid in the resume");
    }

    public function test_answer_bullets_stay_last_when_bullets_are_ordered_by_relevance(): void
    {
        $u = $this->user();
        $id = $this->report($u, 'Required: hands-on experience with Azure AI Foundry and Semantic Kernel.');
        $q = array_column(GapAnswers::questions($this->stored($id)['match']), null, 'requirement');
        $exp = (int) Database::value('SELECT id FROM experiences WHERE user_id = ? ORDER BY id LIMIT 1', [$u['id']]);
        $proj = (int) Database::value("SELECT id FROM projects WHERE user_id = ? AND name = 'SecureFix'", [$u['id']]);
        $this->call('POST', "/job-match/$id/answers", ['save_to' => 'profile', 'answers' => [
            $q['Azure AI Foundry']['key'] => ['answer' => 'yes', 'where' => "exp:$exp", 'detail' => 'Built an Azure AI Foundry assistant with Python and NLP for 3 teams'],
            $q['Semantic Kernel']['key'] => ['answer' => 'yes', 'where' => "proj:$proj", 'detail' => 'Added Semantic Kernel plugins with Python'],
        ]], as: $u);
        $this->assertCount(2, $this->stored($id)['added_lines']);

        $this->call('POST', "/job-match/$id/tailor", ['accept' => ['reorder'], 'title' => 'Ordered', 'template' => 'meridian'], as: $u);
        $role = $this->resumeBullets($u, "experience:$exp");
        $this->assertStringContainsString('Azure AI Foundry assistant', end($role), 'the added achievement is the last bullet of the role');
        $this->assertGreaterThan(1, count($role));
        $project = $this->resumeBullets($u, "projects:$proj");
        $this->assertStringContainsString('Semantic Kernel plugins', end($project), 'and the last line of the project');
    }

    public function test_resume_only_answer_bullets_stay_last_too(): void
    {
        $u = $this->user();
        $id = $this->report($u, 'Required: hands-on experience with Azure AI Foundry.');
        $q = array_column(GapAnswers::questions($this->stored($id)['match']), null, 'requirement');
        $exp = (int) Database::value('SELECT id FROM experiences WHERE user_id = ? ORDER BY id LIMIT 1', [$u['id']]);
        $this->call('POST', "/job-match/$id/answers", ['save_to' => 'resume', 'answers' => [
            $q['Azure AI Foundry']['key'] => ['answer' => 'yes', 'where' => "exp:$exp", 'detail' => 'Built an Azure AI Foundry assistant with Python and NLP'],
        ]], as: $u);
        $this->call('POST', "/job-match/$id/tailor", ['accept' => ['reorder'], 'use_answers' => '1', 'title' => 'Only here', 'template' => 'meridian'], as: $u);
        $role = $this->resumeBullets($u, "experience:$exp");
        $this->assertStringContainsString('Azure AI Foundry assistant', end($role));
    }

    public function test_tailored_resume_shows_how_much_of_the_job_it_matches(): void
    {
        $u = $this->user();
        $id = $this->report($u, 'Required: hands-on experience with Azure AI Foundry.');
        $this->call('POST', "/job-match/$id/tailor", ['accept' => ['add_skills'], 'title' => 'Scored', 'template' => 'meridian'], as: $u);
        $this->assertMatchesRegularExpression('/This resume now matches \d+% of the job description \(your profile alone: \d+%\)/', $_SESSION['_flash_next']['success'] ?? '');
        $rid = (int) Database::value("SELECT id FROM resumes WHERE user_id = ? AND title = 'Scored'", [$u['id']]);

        $page = $this->call('GET', "/resumes/$rid/edit", as: $u)->body;
        $this->assertStringContainsString('data-job-coverage', $page);
        $this->assertStringContainsString("job-match/$id", $page);

        // The number follows the edits: hiding everything drops it.
        $state = json_decode($this->call('GET', "/resumes/$rid/state", as: $u)->body, true);
        $full = json_decode($this->call('POST', "/resumes/$rid/autosave", as: $u, json: ['content' => $state['content'], 'revision' => $state['revision']])->body, true);
        $this->assertIsInt($full['coverage']);
        $this->assertGreaterThan(0, $full['coverage']);
        $hidden = $state['content'];
        foreach ($hidden['sections'] as &$s) {
            $s['visible'] = false;
        }
        unset($s);
        $less = json_decode($this->call('POST', "/resumes/$rid/autosave", as: $u, json: ['content' => $hidden, 'revision' => $full['revision']])->body, true);
        $this->assertLessThan($full['coverage'], $less['coverage']);

        // A resume that is not for a job has no match number.
        $plain = \App\Services\ResumeRepository::create((int) $u['id'], 'Plain', \App\Services\ResumeBuilder::fromProfile(\App\Services\ProfileRepository::load((int) $u['id'])), 'profile');
        $pstate = json_decode($this->call('GET', "/resumes/$plain/state", as: $u)->body, true);
        $saved = json_decode($this->call('POST', "/resumes/$plain/autosave", as: $u, json: ['content' => $pstate['content'], 'revision' => $pstate['revision']])->body, true);
        $this->assertArrayNotHasKey('coverage', $saved);
        $this->assertStringNotContainsString('data-job-coverage', $this->call('GET', "/resumes/$plain/edit", as: $u)->body);
    }

    public function test_ai_request_includes_resume_only_answers_as_facts(): void
    {
        $u = $this->user();
        $exp = (int) Database::value('SELECT id FROM experiences WHERE user_id = ? ORDER BY id LIMIT 1', [$u['id']]);
        $built = \App\Services\AI\AIService::build((int) $u['id'], 'job_match', [
            'job_description' => DemoSeeder::sampleJob()['description_text'], 'job_title' => 'AI Engineer',
            'resume_answers' => [['requirement' => 'Azure AI Foundry', 'kind' => 'skill', 'where' => "exp:$exp", 'detail' => 'built a support assistant']],
        ], false);
        $this->assertStringContainsString('Built a support assistant.', $built['facts']);
        $this->assertStringContainsString('Azure AI Foundry', $built['facts']);
        $this->assertNotContains('Azure AI Foundry', $this->skills($u));
    }
}
