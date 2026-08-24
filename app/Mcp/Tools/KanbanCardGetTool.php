<?php

namespace App\Mcp\Tools;

use App\Mcp\McpRequestContext;
use App\Mcp\McpTool;
use App\Mcp\McpToolResult;
use App\Mcp\Tools\Concerns\SerializesKanban;
use App\Mcp\Tools\Concerns\ValidatesMcpInput;
use App\Models\Card;
use Illuminate\Support\Facades\Gate;

class KanbanCardGetTool implements McpTool
{
    use SerializesKanban;
    use ValidatesMcpInput;

    public function name(): string
    {
        return 'kanban.card.get';
    }

    public function description(): string
    {
        return 'Returns a safe summary for one Kanban card when the authenticated user is authorized to view it. This tool does not return comments, checklists, attachments, activity history, file paths, or storage keys.';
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

        $card = Card::query()
            ->with([
                'board:id,title',
                'column:id,title',
                'assignees:id,name',
                'labels:id,name,color',
            ])
            ->findOrFail((int) $validated['id']);

        Gate::forUser($context->user)->authorize('view', $card);

        return new McpToolResult([
            ...$this->cardSummary($card),
            'startsAt' => $card->starts_at?->toIso8601String(),
            'assignees' => $card->assignees
                ->map(fn ($assignee): array => $assignee->only(['id', 'name']))
                ->values()
                ->all(),
            'labels' => $card->labels
                ->map(fn ($label): array => $label->only(['id', 'name', 'color']))
                ->values()
                ->all(),
        ], 'kanban_card', $card->getKey());
    }
}
