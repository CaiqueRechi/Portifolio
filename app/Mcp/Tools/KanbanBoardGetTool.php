<?php

namespace App\Mcp\Tools;

use App\Mcp\McpRequestContext;
use App\Mcp\McpTool;
use App\Mcp\McpToolResult;
use App\Mcp\Tools\Concerns\SerializesKanban;
use App\Mcp\Tools\Concerns\ValidatesMcpInput;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\Card;
use Illuminate\Support\Facades\Gate;

class KanbanBoardGetTool implements McpTool
{
    use SerializesKanban;
    use ValidatesMcpInput;

    public function name(): string
    {
        return 'kanban.board.get';
    }

    public function description(): string
    {
        return 'Returns one Kanban board with active columns and card summaries when the authenticated user is authorized to view it. This tool has no side effects.';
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
                'id' => ['type' => 'integer', 'minimum' => 1],
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function handle(McpRequestContext $context, array $input): McpToolResult
    {
        $validated = $this->validateInput($input, [
            'id' => ['required', 'integer', 'min:1'],
        ]);

        $board = Board::query()
            ->with([
                'owner:id,name',
                'participants:id,name',
                'labels:id,board_id,name,color',
                'columns' => fn ($query) => $query
                    ->whereNull('archived_at')
                    ->with(['cards' => fn ($query) => $query
                        ->whereNull('archived_at')
                        ->with(['board:id,title', 'column:id,title'])
                        ->orderBy('position')]),
            ])
            ->withCount([
                'columns' => fn ($query) => $query->whereNull('archived_at'),
                'cards' => fn ($query) => $query->whereNull('archived_at'),
            ])
            ->findOrFail((int) $validated['id']);

        Gate::forUser($context->user)->authorize('view', $board);

        return new McpToolResult([
            ...$this->boardSummary($board),
            'labels' => $board->labels
                ->map(fn ($label): array => $label->only(['id', 'name', 'color']))
                ->values()
                ->all(),
            'columns' => $board->columns
                ->map(fn (BoardColumn $column): array => [
                    'id' => $column->id,
                    'title' => $column->title,
                    'position' => $column->position,
                    'cardLimit' => $column->card_limit,
                    'cards' => $column->cards
                        ->map(fn (Card $card): array => $this->cardSummary($card))
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
        ], 'kanban_board', $board->getKey());
    }
}
