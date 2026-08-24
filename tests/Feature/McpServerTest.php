<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\Card;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class McpServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_anonymous_mcp_request_is_rejected(): void
    {
        config()->set('mcp.enabled', true);

        $this->postJson(route('mcp'), $this->toolCall('system.health'))
            ->assertUnauthorized()
            ->assertJsonPath('error.message', 'Authentication required.');
    }

    public function test_invalid_mcp_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->configureMcp($user);

        $this->postJson(route('mcp'), $this->toolCall('system.health'), [
            'Authorization' => 'Bearer wrong-token',
        ])->assertUnauthorized()
            ->assertJsonPath('error.message', 'Invalid MCP credentials.');
    }

    public function test_authenticated_user_with_scope_can_execute_health_tool(): void
    {
        $user = User::factory()->create();
        $this->grantAccess($user, ['mcp.read']);
        $this->configureMcp($user);

        $this->mcp($this->toolCall('system.health'))
            ->assertOk()
            ->assertJsonPath('result.structuredContent.status', 'ok')
            ->assertJsonMissing(['password'])
            ->assertJsonMissing(['token']);

        $this->assertDatabaseHas('mcp_tool_audits', [
            'actor_id' => $user->id,
            'tool' => 'system.health',
            'action_type' => 'read',
            'result' => 'success',
        ]);
    }

    public function test_user_without_mcp_scope_cannot_execute_tools(): void
    {
        $user = User::factory()->create();
        $this->configureMcp($user);

        $this->mcp($this->toolCall('system.health'))
            ->assertOk()
            ->assertJsonPath('error.code', -32003)
            ->assertJsonPath('error.message', 'Missing MCP scope [mcp.read].');

        $this->assertDatabaseHas('mcp_tool_audits', [
            'actor_id' => $user->id,
            'tool' => 'system.health',
            'result' => 'failure',
        ]);
    }

    public function test_user_me_omits_sensitive_user_fields(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->grantAccess($user, ['mcp.read']);
        $this->configureMcp($user);

        $payload = $this->mcp($this->toolCall('user.me'))
            ->assertOk()
            ->json('result.structuredContent');

        $this->assertSame($user->id, $payload['id']);
        $this->assertSensitiveKeysAreAbsent($payload);
    }

    public function test_mcp_scope_does_not_bypass_kanban_policy(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $this->grantAccess($outsider, ['mcp.read', 'kanban.view', 'kanban.view_card']);
        $this->configureMcp($outsider);

        $board = Board::factory()->for($owner, 'owner')->create();

        $this->mcp($this->toolCall('kanban.board.get', ['id' => $board->id]))
            ->assertOk()
            ->assertJsonPath('error.code', -32003);
    }

    public function test_authorized_user_can_search_boards_with_bounded_pagination(): void
    {
        $user = User::factory()->create();
        $this->grantAccess($user, ['mcp.read']);
        $this->configureMcp($user);

        Board::factory()->count(3)->for($user, 'owner')->create();
        Board::factory()->create();

        $payload = $this->mcp($this->toolCall('kanban.boards.search', ['limit' => 2]))
            ->assertOk()
            ->json('result.structuredContent');

        $this->assertCount(2, $payload['data']);
        $this->assertSame(2, $payload['nextCursor']);
        $this->assertSensitiveKeysAreAbsent($payload);
    }

    public function test_authorized_user_can_get_safe_card_summary(): void
    {
        $user = User::factory()->create();
        $this->grantAccess($user, ['mcp.read']);
        $this->configureMcp($user);

        $board = Board::factory()->for($user, 'owner')->create();
        $column = BoardColumn::factory()->for($board)->create();
        $card = Card::factory()->create([
            'board_id' => $board->id,
            'board_column_id' => $column->id,
            'description' => 'Internal detail that should not be returned in the MCP summary.',
        ]);

        $payload = $this->mcp($this->toolCall('kanban.card.get', ['id' => $card->id]))
            ->assertOk()
            ->json('result.structuredContent');

        $this->assertSame($card->id, $payload['id']);
        $this->assertArrayNotHasKey('description', $payload);
        $this->assertArrayNotHasKey('comments', $payload);
        $this->assertArrayNotHasKey('attachments', $payload);
        $this->assertArrayNotHasKey('activity', $payload);
        $this->assertSensitiveKeysAreAbsent($payload);
    }

    /** @param array<string, mixed> $arguments */
    private function toolCall(string $name, array $arguments = []): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => 'test-request',
            'method' => 'tools/call',
            'params' => [
                'name' => $name,
                'arguments' => $arguments,
            ],
        ];
    }

    /** @param array<string, mixed> $payload */
    private function mcp(array $payload): TestResponse
    {
        return $this->postJson(route('mcp'), $payload, [
            'Authorization' => 'Bearer test-mcp-token',
            'MCP-Client-Name' => 'phpunit',
        ]);
    }

    private function configureMcp(User $user): void
    {
        config()->set('mcp.enabled', true);
        config()->set('mcp.auth.local_token_enabled', true);
        config()->set('mcp.auth.local_token', 'test-mcp-token');
        config()->set('mcp.auth.local_user_id', $user->id);
    }

    /** @param array<string, mixed> $payload */
    private function assertSensitiveKeysAreAbsent(array $payload): void
    {
        $encoded = json_encode($payload, JSON_THROW_ON_ERROR);

        foreach (['password', 'token', 'secret', 'private_key', 'access_token', 'refresh_token'] as $key) {
            $this->assertStringNotContainsString($key, strtolower($encoded));
        }
    }
}
