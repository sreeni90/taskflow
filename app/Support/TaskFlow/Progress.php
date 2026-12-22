<?php

namespace App\Support\TaskFlow;

use App\Models\Board;
use Carbon\CarbonImmutable;

/**
 * Totals for a board, from the same rows the board shows: archived cards are
 * left out, a card is complete while it is in the completion column, and a
 * reopened card counts as open again.
 */
class Progress
{
    public static function for(Board $board): array
    {
        $today = CarbonImmutable::now($board->project->timezone)->format('Y-m-d');
        $active = $board->tasks()->whereNull('archived_at');

        $completed = (clone $active)->where('column_id', $board->done_column_id)->count();
        $open = (clone $active)->where('column_id', '!=', $board->done_column_id)->count();
        $overdue = (clone $active)->where('column_id', '!=', $board->done_column_id)->whereNotNull('due_on')->where('due_on', '<', $today)->count();
        $reopened = (clone $active)->where('reopen_count', '>', 0)->where('column_id', '!=', $board->done_column_id)->count();

        return compact('open', 'overdue', 'completed', 'reopened');
    }
}
