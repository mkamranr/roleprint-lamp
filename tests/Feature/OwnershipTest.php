<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Database;
use App\Services\ResumeBuilder;
use App\Services\ResumeRepository;
use App\Services\ProfileRepository;
use Tests\TestCase;

/** Spec security requirement: a user can never read or change another user's data. */
final class OwnershipTest extends TestCase
{
    public function test_other_users_cannot_access_resumes_versions_or_exports(): void
    {
        $alice = $this->user('alice@example.com');
        $bob = $this->user('bob@example.com');
        $rid = ResumeRepository::create((int) $alice['id'], 'Alice CV', ResumeBuilder::fromProfile(ProfileRepository::load((int) $alice['id'])), 'profile');
        $vid = (int) Database::value('SELECT id FROM resume_versions WHERE resume_id = ?', [$rid]);

        $this->assertSame(200, $this->call('GET', "/resumes/$rid/edit", as: $alice)->status);

        foreach (["/resumes/$rid/edit", "/resumes/$rid/state", "/resumes/$rid/preview", "/resumes/$rid/versions", "/resumes/$rid/quality", "/resumes/$rid/export/pdf", "/resumes/$rid/export/json", "/versions/$vid"] as $path) {
            $this->assertSame(404, $this->call('GET', $path, as: $bob)->status, "GET $path should be hidden from another user");
        }
        foreach (["/resumes/$rid/delete", "/resumes/$rid/duplicate", "/resumes/$rid/rename", "/versions/$vid/revert"] as $path) {
            $this->assertSame(404, $this->call('POST', $path, ['title' => 'x'], as: $bob)->status, "POST $path should be refused");
        }
        $r = $this->call('POST', "/resumes/$rid/autosave", as: $bob, json: ['content' => ['contact' => ['name' => 'Hacked']], 'revision' => 1]);
        $this->assertSame(404, $r->status);
        $this->assertSame('Alice CV', Database::value('SELECT title FROM resumes WHERE id = ?', [$rid]));
    }

    public function test_profile_items_and_applications_are_isolated(): void
    {
        $alice = $this->user('alice@example.com');
        $bob = $this->user('bob@example.com');
        $expId = (int) Database::value('SELECT id FROM experiences WHERE user_id = ? LIMIT 1', [$alice['id']]);
        $this->assertSame(404, $this->call('GET', "/profile/experience/$expId/edit", as: $bob)->status);
        $this->assertSame(404, $this->call('POST', "/profile/experience/$expId/delete", as: $bob)->status);
        $this->assertNotNull(Database::value('SELECT id FROM experiences WHERE id = ?', [$expId]));

        $this->call('POST', '/applications', ['company' => 'Acme', 'job_title' => 'Engineer', 'status' => 'planned'], as: $alice);
        $appId = (int) Database::value('SELECT id FROM applications WHERE user_id = ?', [$alice['id']]);
        $this->assertGreaterThan(0, $appId);
        $this->assertSame(404, $this->call('GET', "/applications/$appId", as: $bob)->status);
        $this->assertSame(404, $this->call('POST', "/applications/$appId/delete", as: $bob)->status);
    }

    public function test_cannot_attach_someone_elses_resume_to_an_application(): void
    {
        $alice = $this->user('alice@example.com');
        $bob = $this->user('bob@example.com');
        $rid = ResumeRepository::create((int) $alice['id'], 'Alice CV', ResumeBuilder::fromProfile(ProfileRepository::load((int) $alice['id'])), 'profile');
        $r = $this->call('POST', '/applications', ['company' => 'Acme', 'job_title' => 'Engineer', 'status' => 'planned', 'resume_id' => $rid], as: $bob);
        $this->assertSame(404, $r->status);
        $this->assertSame(0, (int) Database::value('SELECT COUNT(*) FROM applications WHERE user_id = ?', [$bob['id']]));
    }

    public function test_account_deletion_removes_all_owned_data(): void
    {
        $alice = $this->user('alice@example.com');
        $bob = $this->user('bob@example.com');
        ResumeRepository::create((int) $alice['id'], 'Alice CV', ResumeBuilder::fromProfile(ProfileRepository::load((int) $alice['id'])), 'profile');
        $r = $this->call('POST', '/settings/delete-account', ['current_password' => 'password-123456', 'confirm' => 'DELETE'], as: $alice);
        $this->assertSame(302, $r->status);
        foreach (['users', 'resumes', 'resume_versions', 'experiences', 'skills', 'career_profiles'] as $table) {
            $col = $table === 'users' ? 'id' : 'user_id';
            $this->assertSame(0, (int) Database::value("SELECT COUNT(*) FROM $table WHERE $col = ?", [$alice['id']]), "$table not cleaned");
        }
        $this->assertGreaterThan(0, (int) Database::value('SELECT COUNT(*) FROM experiences WHERE user_id = ?', [$bob['id']]));
    }
}
