<?php

namespace App\Mcp\Tools;

use App\Mcp\McpRequestContext;
use App\Mcp\McpTool;
use App\Mcp\McpToolResult;
use App\Mcp\Tools\Concerns\SerializesKanban;
use App\Mcp\Tools\Concerns\ValidatesMcpInput;
use App\Models\Board;
use App\Models\Card;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class KanbanCardsSearchTool implements McpTool
{
    use SerializesKanban;
    use ValidatesMcpInput;

    public function name(): string
    {
        return 'kanban.cards.search';
    }

    public function description(): string
    {
        return 'Searches Kanban cards visible to the authenticated user with bounded pagination. This tool does not create, move, edit, archive, or delete cards.';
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
                'boardId' => ['type' => 'integer', 'minimum' => 1],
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
        Gate::forUser($context->user)->authorize('kanban.view_card');

        $validated = $this->validateInput($input, [
            'query' => ['nullable', 'string', 'max:120'],
            'boardId' => ['nullable', 'integer', 'min:1'],
            'archived' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'cursor' => ['nullable', 'integer', 'min:0'],
        ]);
        $query = trim((string) ($validated['query'] ?? ''));
        $archived = (bool) ($validated['archived'] ?? false);
        $limit = (int) ($validated['limit'] ?? 20);
        $cursor = (int) ($validated['cursor'] ?? 0);

        $cardsQuery = Card::query()
            ->with(['board:id,title', 'column:id,title'])
            ->whereHas('board', fn (Builder $builder) => $builder->accessibleTo($context->user))
            ->when($archived, fn (Builder $builder) => $builder->whereNotNull('archived_at'), fn (Builder $builder) => $builder->whereNull('archived_at'))
            ->when($query !== '', fn (Builder $builder) => $builder->where(function (Builder $builder) use ($query): void {
                $builder->where('title', 'like', "%{$query}%")
                    ->orWhere('description', 'like', "%{$query}%");
            }));

        if (isset($validated['boardId'])) {
            $board = Board::query()->findOrFail((int) $validated['boardId']);
            Gate::forUser($context->user)->authorize('view', $board);
            $cardsQuery->where('board_id', $board->getKey());
        }

        $cards = $cardsQuery
            ->latest('updated_at')
            ->offset($cursor)
            ->limit($limit + 1)
            ->get();
        $hasMore = $cards->count() > $limit;

        return new McpToolResult([
            'data' => $cards->take($limit)->map(fn (Card $card): array => $this->cardSummary($card))->values()->all(),
            'nextCursor' => $hasMore ? $cursor + $limit : null,
        ], 'kanban_card');
    }
}
