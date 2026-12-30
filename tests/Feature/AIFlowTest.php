<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Database;
use App\Services\AI\AIException;
use App\Services\AI\AIService;
use App\Services\ResumeBuilder;
use App\Services\ResumeRepository;
use App\Services\ProfileRepository;
use Tests\FakeProvider;
use Tests\TestCase;

final class AIFlowTest extends TestCase
{
    private function enableAi(array $user, array|\Throwable $response): FakeProvider
    {
        Database::insert('ai_provider_settings', ['scope' => 'global', 'user_id' => null, 'provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'encrypted_api_key' => \App\Core\Crypto::encrypt('k'), 'settings_json' => json_encode(['daily_limit' => 3]), 'is_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Database::execute('UPDATE user_settings SET ai_enabled = 1 WHERE user_id = ?', [$user['id']]);
        return AIService::$fake = new FakeProvider($response);
    }

    protected function tearDown(): void
    {
        AIService::$fake = null;
    }

    public function test_ai_is_off_until_configured_and_opted_in(): void
    {
        $u = $this->user();
        $r = $this->call('POST', '/ai/preview', as: $u, json: ['action' => 'bullet', 'input' => ['text' => 'Worked on APIs and improved performance.']]);
        $this->assertSame(409, $r->status);
        $this->assertSame(0, (int) Database::value('SELECT COUNT(*) FROM ai_usage'));
    }

    public function test_preview_consent_run_and_accept(): void
    {
        $u = $this->user();
        $fake = $this->enableAi($u, ['suggestions' => [['text' => 'Optimised backend API workflows to improve performance.', 'note' => 'Stronger verb']], 'questions' => ['How much faster?']]);
        $rid = ResumeRepository::create((int) $u['id'], 'CV', ResumeBuilder::fromProfile(ProfileRepository::load((int) $u['id'])), 'profile');

        $p = json_decode($this->call('POST', '/ai/preview', as: $u, json: ['action' => 'bullet', 'resume_id' => $rid, 'input' => ['text' => 'Worked on APIs and improved performance.', 'title' => 'ML Engineer']])->body, true);
        $this->assertTrue($p['needs_consent']);
        $this->assertStringContainsString('Worked on APIs', $p['sends']);
        $this->assertCount(0, $fake->calls, 'nothing is sent at preview');

        $noConsent = $this->call('POST', '/ai/run', as: $u, json: ['preview_id' => $p['preview_id']]);
        $this->assertSame(428, $noConsent->status);
        $this->assertCount(0, $fake->calls);

        $ok = $this->call('POST', '/ai/run', as: $u, json: ['preview_id' => $p['preview_id'], 'consent' => true]);
        $this->assertSame(200, $ok->status, $ok->body);
        $this->assertSame($p['sends'], $fake->calls[0]['user'], 'what was shown is exactly what was sent');
        $this->assertSame('Optimised backend API workflows to improve performance.', json_decode($ok->body, true)['suggestions'][0]['text']);

        $usage = Database::first('SELECT * FROM ai_usage');
        $this->assertSame('ok', $usage['status']);
        $this->assertSame(0, (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE metadata_json LIKE '%Worked on%'"), 'no content in logs');

        $before = (int) Database::value('SELECT COUNT(*) FROM resume_versions WHERE resume_id = ?', [$rid]);
        $this->call('POST', '/ai/accepted', as: $u, json: ['action' => 'bullet', 'resume_id' => $rid]);
        $this->assertSame($before + 1, (int) Database::value("SELECT COUNT(*) FROM resume_versions WHERE resume_id = ? AND source_type = 'ai'", [$rid]) + $before);

        // Consent is remembered for this provider.
        $p2 = json_decode($this->call('POST', '/ai/preview', as: $u, json: ['action' => 'bullet', 'input' => ['text' => 'Worked on APIs and improved performance.']])->body, true);
        $this->assertFalse($p2['needs_consent']);
    }

    public function test_provider_failure_is_non_blocking_and_quota_is_enforced(): void
    {
        $u = $this->user();
        $this->enableAi($u, new AIException('The AI provider is temporarily unavailable. You can keep editing manually.', 'http_503'));
        $statuses = [];
        for ($i = 0; $i < 4; $i++) {
            $p = json_decode($this->call('POST', '/ai/preview', as: $u, json: ['action' => 'bullet', 'input' => ['text' => 'Worked on APIs and improved performance.']])->body, true);
            $statuses[] = $this->call('POST', '/ai/run', as: $u, json: ['preview_id' => $p['preview_id'], 'consent' => true])->status;
        }
        $this->assertSame([502, 502, 502, 429], $statuses);
        $this->assertSame(3, (int) Database::value("SELECT COUNT(*) FROM ai_usage WHERE status = 'failed'"));
    }

    public function test_global_kill_switch(): void
    {
        $u = $this->user();
        $this->enableAi($u, ['suggestions' => [], 'questions' => []]);
        Database::insert('feature_flags', ['flag_key' => 'ai', 'is_enabled' => 0, 'updated_at' => now()]);
        $this->assertSame(409, $this->call('POST', '/ai/preview', as: $u, json: ['action' => 'bullet', 'input' => ['text' => 'Worked on APIs and improved performance.']])->status);
    }

    public function test_cannot_use_ai_on_another_users_application(): void
    {
        $alice = $this->user('alice@example.com');
        $bob = $this->user('bob@example.com');
        $this->enableAi($bob, ['questions' => []]);
        $this->call('POST', '/applications', ['company' => 'Acme', 'job_title' => 'Dev', 'status' => 'planned'], as: $alice);
        $appId = (int) Database::value('SELECT id FROM applications WHERE user_id = ?', [$alice['id']]);
        $this->assertSame(404, $this->call('POST', '/ai/preview', as: $bob, json: ['action' => 'interview', 'application_id' => $appId])->status);
    }

    public function test_settings_never_return_the_api_key(): void
    {
        $u = $this->user();
        Database::execute('UPDATE user_settings SET ai_enabled = 1 WHERE user_id = ?', [$u['id']]);
        $this->call('POST', '/settings/ai', ['ai_enabled' => '1', 'provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'api_key' => 'sk-ant-very-secret-9876'], as: $u);
        $row = AIService::userSettings((int) $u['id']);
        $this->assertNotNull($row);
        $this->assertStringNotContainsString('very-secret', $row['encrypted_api_key']);
        $page = $this->call('GET', '/settings', as: $u)->body;
        $this->assertStringNotContainsString('very-secret', $page);
        $this->assertStringContainsString('••••9876', $page);
    }

    public function test_job_match_suggestions_are_fact_checked_and_applied_only_when_chosen(): void
    {
        $u = $this->user();
        $dna = ProfileRepository::load((int) $u['id']);
        $orig = $dna['experience'][0]['bullets'][0]['bullet_text'];
        $fake = $this->enableAi($u, [
            'rewrites' => [
                ['original' => $orig, 'text' => 'Clearly ' . lcfirst($orig), 'note' => 'Addresses delivery'],
                ['original' => $orig . ' extra', 'text' => 'Something the user never wrote', 'note' => 'x'],
                ['original' => $dna['experience'][0]['bullets'][1]['bullet_text'], 'text' => 'Grew revenue by 987% for 4321 clients', 'note' => 'invented'],
            ],
            'summary' => 'Engineer who served 55555 customers.',
            'advice' => ['Add evidence of stakeholder management if you have it.'],
            'questions' => [],
        ]);
        $job = \App\Services\DemoSeeder::sampleJob();
        $this->call('POST', '/job-match', ['job_title' => 'Senior AI Engineer', 'company' => 'Example', 'country' => 'NL', 'description' => $job['description_text']], as: $u);
        $mid = (int) Database::value('SELECT id FROM job_match_reports WHERE user_id = ?', [$u['id']]);
        $this->assertStringContainsString('data-ai-panel', $this->call('GET', "/job-match/$mid", as: $u)->body);

        $p = json_decode($this->call('POST', '/ai/preview', as: $u, json: ['action' => 'job_match', 'report_id' => $mid])->body, true);
        $this->assertStringContainsString('<match_check>', $p['sends']);
        $this->assertStringNotContainsString($u['email'], $p['sends']);
        $out = json_decode($this->call('POST', '/ai/run', as: $u, json: ['preview_id' => $p['preview_id'], 'consent' => true])->body, true);
        $this->assertCount(1, $out['rewrites'], 'unknown originals and invented facts are dropped');
        $this->assertSame($orig, $out['rewrites'][0]['original']);
        $this->assertSame('', $out['summary']);
        $this->assertSame(2, $out['removed']);
        $this->assertCount(1, $out['advice']);
        $this->assertCount(1, $fake->calls);

        // Another user cannot run it on this report.
        $bob = $this->user('bob@example.com');
        $this->enableAi($bob, ['rewrites' => [], 'summary' => '', 'advice' => [], 'questions' => []]);
        $this->assertSame(404, $this->call('POST', '/ai/preview', as: $bob, json: ['action' => 'job_match', 'report_id' => $mid])->status);

        // Applied only when the user submits the chosen ones with the tailor form.
        $this->call('POST', "/job-match/$mid/tailor", ['accept' => [], 'title' => 'Tailored', 'template' => 'meridian',
            'ai_rewrites' => [['original' => $orig, 'text' => $out['rewrites'][0]['text']]], 'ai_summary' => 'My own chosen summary.'], as: $u);
        $rid = (int) Database::value("SELECT id FROM resumes WHERE user_id = ? AND title = 'Tailored'", [$u['id']]);
        $content = ResumeRepository::find((int) $u['id'], $rid)['content'];
        $json = json_encode($content);
        $this->assertStringContainsString(json_encode('Clearly ' . lcfirst($orig)), $json);
        $this->assertStringNotContainsString(json_encode($orig), $json);
        $this->assertSame('My own chosen summary.', array_values(array_filter($content['sections'], fn ($s) => $s['type'] === 'summary'))[0]['text']);
        $this->assertSame($orig, ProfileRepository::load((int) $u['id'])['experience'][0]['bullets'][0]['bullet_text'], 'master profile unchanged');
    }

    public function test_ai_drafts_what_did_you_do_for_the_chosen_role_and_is_fact_checked(): void
    {
        $u = $this->user();
        $fake = $this->enableAi($u, ['suggestions' => [
            ['text' => 'Delivered NLP projects on Azure AI Foundry for enterprise clients.', 'note' => 'Shows the platform in context'],
            ['text' => 'Used Azure AI Foundry to serve 98765 users.', 'note' => 'invented number'],
            ['text' => 'Built Azure AI Foundry agents in Haskell.', 'note' => 'another skill from the advert'],
        ], 'questions' => ['How many clients used it?']]);
        $job = \App\Services\DemoSeeder::sampleJob();
        $this->call('POST', '/job-match', ['job_title' => 'AI Engineer', 'company' => 'Example', 'country' => 'NL', 'description' => $job['description_text'] . "\nRequired: hands-on experience with Azure AI Foundry and Haskell."], as: $u);
        $mid = (int) Database::value('SELECT MAX(id) FROM job_match_reports WHERE user_id = ?', [$u['id']]);
        $stored = json_decode((string) Database::value('SELECT analysis_json FROM job_match_reports WHERE id = ?', [$mid]), true);
        $key = array_column(\App\Services\GapAnswers::questions($stored['match']), null, 'requirement')['Azure AI Foundry']['key'];
        $dna = ProfileRepository::load((int) $u['id']);
        $where = 'exp:' . $dna['experience'][0]['id'];

        $page = $this->call('GET', "/job-match/$mid", as: $u)->body;
        $this->assertStringContainsString('data-ai-gap="' . $key . '"', $page);
        $this->assertStringContainsString('data-ai-gap-cfg', $page);

        // A role or project is needed and the question must exist.
        $this->assertSame(422, $this->call('POST', '/ai/preview', as: $u, json: ['action' => 'gap_bullet', 'report_id' => $mid, 'key' => $key, 'where' => 'skills'])->status);
        $this->assertSame(422, $this->call('POST', '/ai/preview', as: $u, json: ['action' => 'gap_bullet', 'report_id' => $mid, 'key' => 'nope', 'where' => $where])->status);

        $p = json_decode($this->call('POST', '/ai/preview', as: $u, json: ['action' => 'gap_bullet', 'report_id' => $mid, 'key' => $key, 'where' => $where, 'draft' => 'used it for client assistants'])->body, true);
        $this->assertStringContainsString('Azure AI Foundry', $p['sends']);
        $this->assertStringContainsString('Existing bullets:', $p['sends']);
        $this->assertStringContainsString($dna['experience'][0]['bullets'][0]['bullet_text'], $p['sends'], 'the role\'s bullets are sent so the style can be matched');
        $this->assertStringContainsString('used it for client assistants', $p['sends']);
        $this->assertStringNotContainsString($u['email'], $p['sends']);

        $out = json_decode($this->call('POST', '/ai/run', as: $u, json: ['preview_id' => $p['preview_id'], 'consent' => true])->body, true);
        $this->assertCount(1, $out['suggestions'], 'invented numbers and other skills from the advert are dropped');
        $this->assertSame('Delivered NLP projects on Azure AI Foundry for enterprise clients.', $out['suggestions'][0]['text']);
        $this->assertSame(2, $out['removed']);
        $this->assertCount(1, $fake->calls);

        // Only the owner can ask.
        $bob = $this->user('bob@example.com');
        $this->enableAi($bob, ['suggestions' => [], 'questions' => []]);
        $this->assertSame(404, $this->call('POST', '/ai/preview', as: $bob, json: ['action' => 'gap_bullet', 'report_id' => $mid, 'key' => $key, 'where' => $where])->status);
    }

    public function test_country_suggestions_apply_with_snapshot(): void
    {
        $u = $this->user();
        $content = ResumeBuilder::fromProfile(ProfileRepository::load((int) $u['id']));
        $rid = ResumeRepository::create((int) $u['id'], 'CV', $content, 'profile');
        $summary = array_values(array_filter($content['sections'], fn ($s) => $s['type'] === 'summary'))[0]['text'];
        $this->enableAi($u, ['rewrites' => [['original' => $summary, 'text' => 'Factual: ' . $summary, 'note' => 'Plainer tone suits Germany']], 'summary' => '', 'advice' => ['State your German level on the CEFR scale.'], 'questions' => []]);
        $this->assertStringContainsString('data-ai-panel', $this->call('GET', "/resumes/$rid/country?country=DE", as: $u)->body);

        $p = json_decode($this->call('POST', '/ai/preview', as: $u, json: ['action' => 'country', 'resume_id' => $rid, 'country' => 'DE'])->body, true);
        $this->assertStringContainsString('<country_guide>', $p['sends']);
        $this->assertStringContainsString('Germany', $p['sends']);
        $out = json_decode($this->call('POST', '/ai/run', as: $u, json: ['preview_id' => $p['preview_id'], 'consent' => true])->body, true);
        $this->assertCount(1, $out['rewrites']);

        $versions = (int) Database::value('SELECT COUNT(*) FROM resume_versions WHERE resume_id = ?', [$rid]);
        $this->call('POST', "/resumes/$rid/country", ['country' => 'DE', 'accept' => [], 'ai_rewrites' => [['original' => $summary, 'text' => $out['rewrites'][0]['text']]]], as: $u);
        $after = ResumeRepository::find((int) $u['id'], $rid)['content'];
        $this->assertStringStartsWith('Factual: ', array_values(array_filter($after['sections'], fn ($s) => $s['type'] === 'summary'))[0]['text']);
        $this->assertGreaterThan($versions, (int) Database::value('SELECT COUNT(*) FROM resume_versions WHERE resume_id = ?', [$rid]));
        $this->assertSame(1, (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'ai.accepted'"));
    }

    /** The job-match page says why AI is missing instead of silently hiding it. */
    public function test_pages_explain_why_ai_is_unavailable(): void
    {
        $u = $this->user();
        Database::insert('ai_provider_settings', ['scope' => 'global', 'user_id' => null, 'provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'encrypted_api_key' => \App\Core\Crypto::encrypt('k'), 'settings_json' => '{}', 'is_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $job = \App\Services\DemoSeeder::sampleJob();
        $this->call('POST', '/job-match', ['job_title' => 'Senior AI Engineer', 'company' => 'Example', 'country' => 'NL', 'description' => $job['description_text']], as: $u);
        $mid = (int) Database::value('SELECT id FROM job_match_reports WHERE user_id = ?', [$u['id']]);
        $body = $this->call('GET', "/job-match/$mid", as: $u)->body;
        $this->assertStringNotContainsString('data-ai-panel', $body);
        $this->assertStringContainsString('AI assistance is off for your account', $body);

        Database::execute('UPDATE user_settings SET ai_enabled = 1 WHERE user_id = ?', [$u['id']]);
        Database::execute('UPDATE ai_provider_settings SET is_enabled = 0');
        $this->assertStringContainsString('not offered to users yet', $this->call('GET', "/job-match/$mid", as: $u)->body);
    }

    /** Admins can check the provider with one tiny request; the result and any adjustments are shown. */
    public function test_admin_can_test_the_ai_connection(): void
    {
        $admin = $this->user('admin@example.com', false, 'admin');
        AIService::$fake = new FakeProvider(['reply' => 'ready']);
        $r = $this->call('POST', '/admin/ai/test', ['feature_enabled' => '1', 'is_enabled' => '1', 'provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'api_key' => 'sk-test', 'timeout' => '90', 'reasoning' => 'medium'], as: $admin);
        $this->assertSame(302, $r->status);
        $row = AIService::globalSettings();
        $this->assertSame('medium', json_decode($row['settings_json'], true)['reasoning']);
        $this->assertSame(90, json_decode($row['settings_json'], true)['timeout']);
        $test = $_SESSION['_flash_next']['ai_test'];
        $this->assertTrue($test['ok']);
        $this->assertContains('Reply: ready', $test['details']);
        // The page shows it on the next request.
        $_SESSION['_flash_now'] = $_SESSION['_flash_next'];
        $this->assertStringContainsString('Connection works', $this->call('GET', '/admin/ai', as: $admin)->body);
        $this->assertSame(0, (int) Database::value('SELECT COUNT(*) FROM ai_usage'), 'tests do not use up the daily limit');

        AIService::$fake = new FakeProvider(new AIException('The AI provider rejected the API key. Check the AI settings.', 'http_401'));
        $this->call('POST', '/admin/ai/test', ['feature_enabled' => '1', 'is_enabled' => '1', 'provider' => 'anthropic', 'model' => 'claude-opus-5-5'], as: $admin);
        $this->assertFalse($_SESSION['_flash_next']['ai_test']['ok']);
        $this->assertStringContainsString('rejected the API key', $_SESSION['_flash_next']['ai_test']['message']);
    }
}
