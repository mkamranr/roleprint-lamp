<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Database;
use App\Services\DemoSeeder;
use Tests\TestCase;

/** End-to-end flows through the real controllers. */
final class WorkflowTest extends TestCase
{
    public function test_create_resume_autosave_and_conflict_detection(): void
    {
        $u = $this->user();
        $r = $this->call('POST', '/resumes', ['title' => 'General', 'template' => 'meridian', 'country' => 'GB'], as: $u);
        $this->assertSame(302, $r->status);
        $rid = (int) Database::value('SELECT id FROM resumes WHERE user_id = ?', [$u['id']]);
        $state = json_decode($this->call('GET', "/resumes/$rid/state", as: $u)->body, true);
        $content = $state['content'];
        $content['contact']['name'] = 'Changed Name';

        $ok = $this->call('POST', "/resumes/$rid/autosave", as: $u, json: ['content' => $content, 'revision' => $state['revision']]);
        $this->assertSame(200, $ok->status);
        $stale = $this->call('POST', "/resumes/$rid/autosave", as: $u, json: ['content' => $content, 'revision' => $state['revision']]);
        $this->assertSame(409, $stale->status, 'a save based on an old revision must not overwrite newer work');

        $pdf = $this->call('GET', "/resumes/$rid/export/pdf", as: $u);
        $this->assertSame(200, $pdf->status);
        $this->assertStringStartsWith('%PDF', $pdf->body);
        $docx = $this->call('GET', "/resumes/$rid/export/docx", as: $u);
        $this->assertStringStartsWith("PK\x03\x04", $docx->body);
    }

    public function test_job_match_and_tailoring_never_add_unsupported_skills(): void
    {
        $u = $this->user();
        $job = DemoSeeder::sampleJob();
        $job['description_text'] .= "\nRequired: hands-on experience with Haskell and COBOL.";
        $r = $this->call('POST', '/job-match', ['job_title' => 'Senior AI Engineer', 'company' => 'Example', 'country' => 'NL', 'description' => $job['description_text']], as: $u);
        $this->assertSame(302, $r->status);
        $mid = (int) Database::value('SELECT id FROM job_match_reports WHERE user_id = ?', [$u['id']]);
        $this->assertGreaterThan(0, $mid);
        $this->assertSame(200, $this->call('GET', "/job-match/$mid", as: $u)->status);

        $this->call('POST', "/job-match/$mid/tailor", ['accept' => ['add_skills', 'reorder', 'headline'], 'title' => 'Tailored', 'template' => 'meridian'], as: $u);
        $content = json_decode((string) Database::value("SELECT content_json FROM resumes WHERE user_id = ? AND source_type = 'tailored'", [$u['id']]), true);
        $this->assertIsArray($content);
        $text = \App\Services\Exporter::text($content);
        $this->assertStringNotContainsStringIgnoringCase('Haskell', $text);
        $this->assertStringNotContainsStringIgnoringCase('COBOL', $text);
        $this->assertGreaterThan(0, (int) Database::value("SELECT COUNT(*) FROM resume_versions WHERE user_id = ? AND source_type = 'tailored'", [$u['id']]));
    }

    public function test_job_posting_link_is_shown_on_the_report_and_application(): void
    {
        $u = $this->user();
        $job = DemoSeeder::sampleJob();
        $this->call('POST', '/job-match', ['job_title' => 'AI Engineer', 'company' => 'Example', 'country' => 'NL', 'description' => $job['description_text'], 'source_url' => 'https://jobs.example.com/ai-engineer?id=7&ref=x'], as: $u);
        $mid = (int) Database::value('SELECT id FROM job_match_reports WHERE user_id = ?', [$u['id']]);
        $page = $this->call('GET', "/job-match/$mid", as: $u)->body;
        $this->assertStringContainsString('href="https://jobs.example.com/ai-engineer?id=7&amp;ref=x"', $page);
        $this->assertStringContainsString('rel="noopener noreferrer nofollow"', $page);

        $this->call('POST', "/job-match/$mid/tailor", ['accept' => [], 'title' => 'T', 'template' => 'meridian', 'create_application' => '1'], as: $u);
        $aid = (int) Database::value('SELECT id FROM applications WHERE user_id = ?', [$u['id']]);
        $this->assertStringContainsString('href="https://jobs.example.com/ai-engineer?id=7&amp;ref=x"', $this->call('GET', "/applications/$aid", as: $u)->body);

        // Only http(s) links are accepted.
        $r = $this->call('POST', '/job-match', ['job_title' => 'X', 'description' => $job['description_text'], 'source_url' => 'javascript:alert(1)'], as: $u);
        $this->assertSame(1, (int) Database::value('SELECT COUNT(*) FROM job_descriptions WHERE user_id = ?', [$u['id']]));
    }

    public function test_import_txt_requires_confirmation_before_saving(): void
    {
        $u = $this->user('new@example.com', false);
        $tmp = tempnam(sys_get_temp_dir(), 'rp');
        file_put_contents($tmp, "Jordan Lee\njordan@example.com\n\nEXPERIENCE\nDesigner, Brightpay — Bristol\nMar 2021 – Present\n- Led onboarding redesign\n\nSKILLS\nFigma, Prototyping\n");
        $_FILES = [];
        $req = new \App\Core\Request('POST', '/import', [], ['_token' => \App\Core\Csrf::token()], ['resume' => ['name' => 'cv.txt', 'type' => 'text/plain', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)]], ['REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'roleprint.test']);
        \App\Core\Auth::actingAs($u);
        $router = require dirname(__DIR__, 2) . '/routes/web.php';
        $resp = (new \App\Core\Kernel($router))->handle($req);
        $this->assertSame(302, $resp->status, $resp->body);
        $upload = Database::first('SELECT * FROM uploads WHERE user_id = ?', [$u['id']]);
        $this->assertSame('parsed', $upload['status']);
        $this->assertSame(0, (int) Database::value('SELECT COUNT(*) FROM experiences WHERE user_id = ?', [$u['id']]), 'nothing is saved before review');

        $this->call('POST', "/import/{$upload['id']}/confirm", ['experience' => [['include' => '1', 'title' => 'Designer', 'org' => 'Brightpay', 'start' => '2021-03', 'current' => '1', 'bullets' => 'Led onboarding redesign']], 'skills' => 'Figma'], as: $u);
        $this->assertSame(1, (int) Database::value('SELECT COUNT(*) FROM experiences WHERE user_id = ?', [$u['id']]));
        $this->assertSame(1, (int) Database::value('SELECT COUNT(*) FROM skills WHERE user_id = ?', [$u['id']]));

        $this->call('POST', "/import/{$upload['id']}/delete", as: $u);
        $this->assertFileDoesNotExist(storage_path('private/uploads/' . $upload['stored_filename']));
    }

    public function test_data_export_contains_profile_and_resumes(): void
    {
        $u = $this->user();
        $this->call('POST', '/resumes', ['title' => 'General', 'template' => 'meridian'], as: $u);
        $r = $this->call('GET', '/settings/export', as: $u);
        $data = json_decode($r->body, true);
        $this->assertSame('a@example.com', $data['account']['email']);
        $this->assertNotEmpty($data['career_profile']['experience']);
        $this->assertNotEmpty($data['resumes'][0]['versions']);
    }
}
