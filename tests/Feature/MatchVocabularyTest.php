<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Database;
use App\Services\AI\AIService;
use App\Services\DemoSeeder;
use App\Services\GapAnswers;
use Tests\FakeProvider;
use Tests\TestCase;

final class MatchVocabularyTest extends TestCase
{
    protected function tearDown(): void
    {
        AIService::$fake = null;
    }

    private function report(array $u, string $extra): int
    {
        $this->call('POST', '/job-match', ['job_title' => 'AI Engineer', 'company' => 'Example', 'country' => 'NL', 'description' => DemoSeeder::sampleJob()['description_text'] . "\n" . $extra], as: $u);
        return (int) Database::value('SELECT MAX(id) FROM job_match_reports WHERE user_id = ?', [$u['id']]);
    }

    private function items(int $id): array
    {
        return array_column(json_decode((string) Database::value('SELECT analysis_json FROM job_match_reports WHERE id = ?', [$id]), true)['match']['items'], null, 'requirement');
    }

    public function test_the_users_own_skills_aliases_and_tools_are_found_in_job_ads(): void
    {
        $u = $this->user();
        $exp = (int) Database::value('SELECT id FROM experiences WHERE user_id = ? ORDER BY id LIMIT 1', [$u['id']]);
        $id = $this->report($u, "Required: Power Virtual Agents and Dataverse.\nNice to have: Quantum Basket Weaving.");
        $this->assertArrayNotHasKey('Copilot Studio', $this->items($id), 'unknown to the dictionary at first');

        // A skill with an "also known as" name, and a tool on a role, neither in the dictionary.
        $this->call('POST', '/profile/skills', ['name' => 'Copilot Studio', 'aliases' => 'Power Virtual Agents, PVA'], as: $u);
        $this->assertSame('Power Virtual Agents, PVA', Database::value("SELECT aliases FROM skills WHERE user_id = ? AND name = 'Copilot Studio'", [$u['id']]));
        $tech = json_decode((string) Database::value('SELECT technologies_json FROM experiences WHERE id = ?', [$exp]), true);
        Database::update('experiences', ['technologies_json' => json_encode(array_merge($tech, ['Dataverse']))], ['id' => $exp]);

        // Opening the report re-reads the ad with the user's own vocabulary.
        $this->call('GET', "/job-match/$id", as: $u);
        $items = $this->items($id);
        $this->assertSame('supported', $items['Copilot Studio']['status']);
        $this->assertTrue($items['Copilot Studio']['listed']);
        $this->assertSame('required', $items['Copilot Studio']['importance']);
        $this->assertSame('supported', $items['Dataverse']['status']);
        $this->assertFalse($items['Dataverse']['listed'], 'shown on a role');
        $this->assertArrayNotHasKey('Quantum Basket Weaving', $items, 'things nobody knows are not invented');
        $this->assertStringContainsString('Also known as', $this->call('GET', '/profile/skills/new', as: $u)->body);
    }

    public function test_ai_can_add_requirements_the_check_missed_but_only_with_real_quotes(): void
    {
        $u = $this->user();
        $id = $this->report($u, "Experience with Copilot Studio and Power Automate flows is required.\nFamiliarity with Fabric Lakehouse is a plus.");
        Database::insert('ai_provider_settings', ['scope' => 'global', 'user_id' => null, 'provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'encrypted_api_key' => \App\Core\Crypto::encrypt('k'), 'settings_json' => '{}', 'is_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Database::execute('UPDATE user_settings SET ai_enabled = 1 WHERE user_id = ?', [$u['id']]);
        $fake = AIService::$fake = new FakeProvider([
            'rewrites' => [], 'summary' => '', 'advice' => [], 'questions' => [],
            'requirements' => [
                ['name' => 'Copilot Studio', 'importance' => 'required', 'quote' => 'Experience with Copilot Studio and Power Automate flows is required'],
                ['name' => 'Fabric Lakehouse', 'importance' => 'preferred', 'quote' => 'Familiarity with  Fabric Lakehouse is a plus.'],
                ['name' => 'Kubernetes Wizardry', 'importance' => 'required', 'quote' => 'Ten years of Kubernetes wizardry'], // not in the ad
                ['name' => 'Python', 'importance' => 'required', 'quote' => 'Python'], // already found
            ],
        ]);
        $p = json_decode($this->call('POST', '/ai/preview', as: $u, json: ['action' => 'job_match', 'report_id' => $id])->body, true);
        $this->assertStringContainsString('Already found by the automatic check: ', $p['sends']);
        $out = json_decode($this->call('POST', '/ai/run', as: $u, json: ['preview_id' => $p['preview_id'], 'consent' => true])->body, true);
        $this->assertSame(['Copilot Studio', 'Fabric Lakehouse'], array_column($out['requirements'], 'name'));
        $this->assertCount(1, $fake->calls);

        // The user adds them; a forged item is checked again on the server.
        $out['requirements'][] = ['name' => 'Forged', 'importance' => 'required', 'quote' => 'not in the advert at all'];
        $r = json_decode($this->call('POST', "/job-match/$id/requirements", as: $u, json: ['items' => $out['requirements']])->body, true);
        $this->assertSame(2, $r['added']);
        $items = $this->items($id);
        $this->assertSame('ai', $items['Copilot Studio']['source']);
        $this->assertSame('required', $items['Copilot Studio']['importance']);
        $this->assertSame('preferred', $items['Fabric Lakehouse']['importance']);
        $this->assertArrayNotHasKey('Forged', $items);

        // They stay through re-checks, become questions, and can be removed.
        $this->call('GET', "/job-match/$id", as: $u);
        $this->assertArrayHasKey('Fabric Lakehouse', $this->items($id));
        $data = json_decode((string) Database::value('SELECT analysis_json FROM job_match_reports WHERE id = ?', [$id]), true);
        $this->assertContains('Have you worked with Copilot Studio?', array_column(GapAnswers::questions($data['match']), 'question'));
        $this->call('POST', "/job-match/$id/requirements/remove", ['name' => 'Fabric Lakehouse'], as: $u);
        $this->assertArrayNotHasKey('Fabric Lakehouse', $this->items($id));

        // Someone else cannot add to this report.
        $other = $this->user('b@example.com');
        $this->assertSame(404, $this->call('POST', "/job-match/$id/requirements", as: $other, json: ['items' => $out['requirements']])->status);
    }

    public function test_refresh_from_profile_keeps_resume_only_answers(): void
    {
        $u = $this->user();
        $id = $this->report($u, 'Required: Azure AI Foundry.');
        $data = json_decode((string) Database::value('SELECT analysis_json FROM job_match_reports WHERE id = ?', [$id]), true);
        $q = array_column(GapAnswers::questions($data['match']), null, 'requirement')['Azure AI Foundry'];
        $exp = (int) Database::value('SELECT id FROM experiences WHERE user_id = ? ORDER BY id LIMIT 1', [$u['id']]);
        $this->call('POST', "/job-match/$id/answers", ['save_to' => 'resume', 'answers' => [$q['key'] => ['answer' => 'yes', 'where' => "exp:$exp", 'detail' => 'built a support assistant']]], as: $u);
        $this->call('POST', "/job-match/$id/tailor", ['use_answers' => '1', 'accept' => [], 'title' => 'R', 'template' => 'meridian'], as: $u);
        $rid = (int) Database::value("SELECT id FROM resumes WHERE user_id = ? AND title = 'R'", [$u['id']]);
        $text = fn () => \App\Services\Exporter::text(json_decode((string) Database::value('SELECT content_json FROM resumes WHERE id = ?', [$rid]), true));
        $this->assertStringContainsString('Built a support assistant.', $text());

        foreach (['replace', 'add'] as $mode) {
            $this->call('POST', "/resumes/$rid/refresh", ['mode' => $mode], as: $u);
            $this->assertStringContainsString('Built a support assistant.', $text(), "kept after $mode");
            $this->assertStringContainsString('Azure AI Foundry', $text());
        }
        $this->assertSame(0, (int) Database::value("SELECT COUNT(*) FROM skills WHERE user_id = ? AND name = 'Azure AI Foundry'", [$u['id']]));
    }
}
