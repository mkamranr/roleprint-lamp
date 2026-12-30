<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Database;
use Tests\TestCase;

/** Moving applications between stages on the tracker board. */
final class ApplicationBoardTest extends TestCase
{
    private function app(array $u, string $status = 'planned', ?string $applied = null): int
    {
        $this->call('POST', '/applications', ['company' => 'Acme', 'job_title' => 'Engineer', 'status' => $status, 'applied_at' => $applied ?? ''], as: $u);
        return (int) Database::value('SELECT id FROM applications WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$u['id']]);
    }

    private function row(int $id): array
    {
        return Database::first('SELECT * FROM applications WHERE id = ?', [$id]);
    }

    public function test_board_cards_can_be_dragged_and_moved_with_a_menu(): void
    {
        $u = $this->user();
        $id = $this->app($u);
        $body = $this->call('GET', '/applications', as: $u)->body;
        $this->assertStringContainsString('data-kanban', $body);
        $this->assertStringContainsString('data-status="interview"', $body);
        $this->assertStringContainsString('draggable="true" data-id="' . $id . '"', $body);
        $this->assertStringContainsString('applications/' . $id . '/status', $body);
        $this->assertStringContainsString('data-applied-dialog', $body, 'the date dialog for moves into Applied');
    }

    public function test_dragging_changes_only_the_status(): void
    {
        $u = $this->user();
        $id = $this->app($u);
        Database::execute("UPDATE applications SET updated_at = '2020-01-01 00:00:00', notes = 'keep me' WHERE id = ?", [$id]);
        $res = $this->call('POST', "/applications/$id/status", as: $u, json: ['status' => 'interview']);
        $this->assertSame(200, $res->status);
        $this->assertSame('Interview', json_decode($res->body, true)['label']);
        $row = $this->row($id);
        $this->assertSame('interview', $row['status']);
        $this->assertSame('keep me', $row['notes']);
        $this->assertNotSame('2020-01-01 00:00:00', $row['updated_at']);
        $this->assertEmpty($row['applied_at'], 'no date unless it moves to Applied');
    }

    public function test_moving_to_applied_uses_the_chosen_date_or_today_and_keeps_an_existing_one(): void
    {
        $u = $this->user();
        $picked = $this->app($u);
        $res = $this->call('POST', "/applications/$picked/status", as: $u, json: ['status' => 'applied', 'applied_at' => '2026-12-01']);
        $this->assertSame('2026-12-01', json_decode($res->body, true)['applied_at']);
        $this->assertSame('2026-12-01', $this->row($picked)['applied_at']);

        $today = $this->app($u);
        $this->call('POST', "/applications/$today/status", as: $u, json: ['status' => 'applied']);
        $this->assertSame(date('Y-m-d'), $this->row($today)['applied_at']);

        $dated = $this->app($u, 'interview', '2026-11-15');
        $this->call('POST', "/applications/$dated/status", as: $u, json: ['status' => 'applied', 'applied_at' => '2026-12-20']);
        $this->assertSame('2026-11-15', $this->row($dated)['applied_at'], 'an existing date is never overwritten by a move');
    }

    public function test_bad_input_and_other_users_are_rejected(): void
    {
        $alice = $this->user('alice@example.com');
        $bob = $this->user('bob@example.com');
        $id = $this->app($alice);
        $this->assertSame(422, $this->call('POST', "/applications/$id/status", as: $alice, json: ['status' => 'hired'])->status);
        $this->assertSame(422, $this->call('POST', "/applications/$id/status", as: $alice, json: ['status' => 'applied', 'applied_at' => 'yesterday'])->status);
        $this->assertSame(404, $this->call('POST', "/applications/$id/status", as: $bob, json: ['status' => 'offer'])->status);
        $this->assertNotSame(200, $this->call('POST', "/applications/$id/status", as: $alice, csrf: false, json: ['status' => 'offer'])->status);
        $this->assertSame('planned', $this->row($id)['status']);
    }

    public function test_the_menu_works_without_javascript(): void
    {
        $u = $this->user();
        $id = $this->app($u);
        $res = $this->call('POST', "/applications/$id/status", ['status' => 'offer'], as: $u);
        $this->assertSame(302, $res->status);
        $this->assertStringEndsWith('/applications', $res->headers['Location']);
        $this->assertStringContainsString('to Offer', (string) ($_SESSION['_flash_next']['success'] ?? ''));
        $this->assertSame('offer', $this->row($id)['status']);
    }
}
