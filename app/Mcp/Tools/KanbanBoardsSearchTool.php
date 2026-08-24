<?php

namespace App\Mcp\Tools;

use App\Mcp\McpRequestContext;
use App\Mcp\McpTool;
use App\Mcp\McpToolResult;
use App\Mcp\Tools\Concerns\SerializesKanban;
use App\Mcp\Tools\Concerns\ValidatesMcpInput;
use App\Models\Board;
use Illuminate\Support\Facades\Gate;

class KanbanBoardsSearchTool implements McpTool
{
    use SerializesKanban;
    use ValidatesMcpInput;

    public function name(): string
    {
        return 'kanban.boards.search';
    }

    public function description(): string
    {
        return 'Searches Kanban boards the authenticated user is authorized to view. This tool does not create, edit, archive, or delete boards.';
    }

    public function actionType(): string
    {
        return 'read';
    }

    public function requiredScopes(): array
    {
        return ['mcp.read'];
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'maxLength' => 120],
                'archived' => ['type' => 'boolean'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                'cursor' => ['type' => 'integer', 'minimum' => 0],
            ],
            'additionalProperties' => false,
        ];
    }

    public function handle(McpRequestContext $context, array $input): McpToolResult
    {
        Gate::forUser($context->user)->authorize('viewAny', Board::class);

        $validated = $this->validateInput($input, [
            'query' => ['nullable', 'string', 'max:120'],
            'archived' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'cursor' => ['nullable', 'integer', 'min:0'],
        ]);
        $query = trim((string) ($validated['query'] ?? ''));
        $archived = (bool) ($validated['archived'] ?? false);
        $limit = (int) ($validated['limit'] ?? 20);
        $cursor = (int) ($validated['cursor'] ?? 0);

        $boards = Board::query()
            ->accessibleTo($context->user)
            ->with(['owner:id,name', 'participants:id,name'])
            ->withCount([
                'columns' => fn ($query) => $query->whereNull('archived_at'),
                'cards' => fn ($query) => $query->whereNull('archived_at'),
            ])
            ->when($archived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->when($query !== '', fn ($builder) => $builder->where(function ($builder) use ($query): void {
                $builder->where('title', 'like', "%{$query}%")
                    ->orWhere('description', 'like', "%{$query}%");
            }))
            ->latest('updated_at')
            ->offset($cursor)
            ->limit($limit + 1)
            ->get();

        $hasMore = $boards->count() > $limit;
        $data = $boards->take($limit)->map(fn (Board $board): array => $this->boardSummary($board))->values()->all();

        return new McpToolResult([
            'data' => $data,
            'nextCursor' => $hasMore ? $cursor + $limit : null,
        ], 'kanban_board');
    }
}
