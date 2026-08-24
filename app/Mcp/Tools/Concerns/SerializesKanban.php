<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\Board;
use App\Models\Card;
use App\Models\User;

trait SerializesKanban
{
    /** @return array<string, mixed> */
    private function boardSummary(Board $board): array
    {
        return [
            'id' => $board->id,
            'title' => $board->title,
            'description' => $board->description,
            'color' => $board->color,
            'visibility' => $board->visibility,
            'archivedAt' => $board->archived_at?->toIso8601String(),
            'owner' => $board->owner?->only(['id', 'name']),
            'participants' => $board->participants
                ->map(fn (User $participant): array => $participant->only(['id', 'name']))
                ->values()
                ->all(),
            'columnCount' => $board->columns_count,
            'cardCount' => $board->cards_count,
            'updatedAt' => $board->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function cardSummary(Card $card): array
    {
        return [
            'id' => $card->id,
            'boardId' => $card->board_id,
            'boardTitle' => $card->board?->title,
            'columnId' => $card->board_column_id,
            'columnTitle' => $card->column?->title,
            'title' => $card->title,
            'priority' => $card->priority,
            'dueAt' => $card->due_at?->toIso8601String(),
            'completedAt' => $card->completed_at?->toIso8601String(),
            'archivedAt' => $card->archived_at?->toIso8601String(),
            'isOverdue' => $card->completed_at === null && $card->due_at?->isPast(),
            'updatedAt' => $card->updated_at?->toIso8601String(),
        ];
    }
}
