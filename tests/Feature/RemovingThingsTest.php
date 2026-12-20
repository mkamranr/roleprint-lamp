<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Database;
use App\Services\DemoSeeder;
use Tests\TestCase;

final class RemovingThingsTest extends TestCase
{
    public function test_skills_and_languages_can_be_removed_one_by_one_or_together(): void
    {
        $other = $this->user('b@example.com');
        $u = $this->user();
        $page = $this->call('GET', '/profile', as: $u)->body;
        $skill = Database::first('SELECT id, name FROM skills WHERE user_id = ? ORDER BY id LIMIT 1', [$u['id']]);
        $this->assertStringContainsString('action="/profile/skills/' . $skill['id'] . '/delete"', $page);
        $this->assertStringContainsString('aria-label="Remove ' . e($skill['name']) . '"', $page);
        $this->assertStringContainsString('Remove several skills', $page);

        // Edit page has a Delete button too.
        $edit = $this->call('GET', "/profile/skills/{$skill['id']}/edit", as: $u)->body;
        $this->assertStringContainsString('form="delete-item"', $edit);
        $this->assertStringContainsString('action="/profile/skills/' . $skill['id'] . '/delete"', $edit);

        $this->assertSame(302, $this->call('POST', "/profile/skills/{$skill['id']}/delete", as: $u)->status);
        $this->assertNull(Database::first('SELECT id FROM skills WHERE id = ?', [$skill['id']]));

        // Bulk removal: only the user's own rows are touched.
        $mine = array_column(Database::select('SELECT id FROM skills WHERE user_id = ? ORDER BY id LIMIT 3', [$u['id']]), 'id');
        $theirs = (int) Database::value('SELECT id FROM skills WHERE user_id = ? LIMIT 1', [$other['id']]);
        $countBefore = (int) Database::value('SELECT COUNT(*) FROM skills WHERE user_id = ?', [$u['id']]);
        $this->call('POST', '/profile/skills/delete-selected', ['ids' => array_merge($mine, [$theirs, 'x'])], as: $u);
        $this->assertSame($countBefore - 3, (int) Database::value('SELECT COUNT(*) FROM skills WHERE user_id = ?', [$u['id']]));
        $this->assertNotNull(Database::first('SELECT id FROM skills WHERE id = ?', [$theirs]));
        $this->assertStringContainsString('Removed 3 skills', $_SESSION['_flash_next']['success'] ?? '');

        $lang = (int) Database::value('SELECT id FROM languages WHERE user_id = ? LIMIT 1', [$u['id']]);
        $this->call('POST', '/profile/languages/delete-selected', ['ids' => [$lang]], as: $u);
        $this->assertNull(Database::first('SELECT id FROM languages WHERE id = ?', [$lang]));

        // Another user's item cannot be deleted directly either.
        $this->assertSame(404, $this->call('POST', "/profile/skills/$theirs/delete", as: $u)->status);
    }

    public function test_match_reports_can_be_deleted_and_keep_what_was_made_from_them(): void
    {
        $u = $this->user();
        $job = DemoSeeder::sampleJob();
        $post = fn () => $this->call('POST', '/job-match', ['job_title' => 'AI Engineer', 'company' => 'Example', 'country' => 'NL', 'description' => $job['description_text']], as: $u);
        $post();
        $a = (int) Database::value('SELECT MAX(id) FROM job_match_reports WHERE user_id = ?', [$u['id']]);
        $this->assertStringContainsString("action=\"/job-match/$a/delete\"", $this->call('GET', '/job-match', as: $u)->body);

        // Unused: report and job description both go.
        $jdA = (int) Database::value('SELECT job_description_id FROM job_match_reports WHERE id = ?', [$a]);
        $this->call('POST', "/job-match/$a/delete", as: $u);
        $this->assertNull(Database::first('SELECT id FROM job_match_reports WHERE id = ?', [$a]));
        $this->assertNull(Database::first('SELECT id FROM job_descriptions WHERE id = ?', [$jdA]));

        // Used by a tailored resume and an application: those and the job description stay.
        $post();
        $b = (int) Database::value('SELECT MAX(id) FROM job_match_reports WHERE user_id = ?', [$u['id']]);
        $this->call('POST', "/job-match/$b/tailor", ['accept' => [], 'title' => 'T', 'template' => 'meridian', 'create_application' => '1'], as: $u);
        $jdB = (int) Database::value('SELECT job_description_id FROM job_match_reports WHERE id = ?', [$b]);
        $other = $this->user('b@example.com');
        $this->assertSame(404, $this->call('POST', "/job-match/$b/delete", as: $other)->status);
        $this->call('POST', "/job-match/$b/delete", as: $u);
        $this->assertNull(Database::first('SELECT id FROM job_match_reports WHERE id = ?', [$b]));
        $this->assertNotNull(Database::first('SELECT id FROM job_descriptions WHERE id = ?', [$jdB]));
        $this->assertSame(1, (int) Database::value('SELECT COUNT(*) FROM applications WHERE user_id = ?', [$u['id']]));
        $this->assertSame(1, (int) Database::value("SELECT COUNT(*) FROM resumes WHERE user_id = ? AND source_type = 'tailored'", [$u['id']]));
        $this->assertSame(200, $this->call('GET', '/applications/' . Database::value('SELECT id FROM applications WHERE user_id = ?', [$u['id']]), as: $u)->status);
    }
}
