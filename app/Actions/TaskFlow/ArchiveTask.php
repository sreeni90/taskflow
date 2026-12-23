<?php

namespace App\Actions\TaskFlow;

use App\Models\Task;
use App\Models\User;
use App\Support\TaskFlow\Ordering;
use App\Support\TaskFlow\TaskHistory;
use Illuminate\Support\Facades\DB;

/**
 * Archive hides a card from the board and the totals. Restore puts it at the
 * end of its column, which always exists: removing a column relocates the
 * archived cards that pointed at it.
 */
class ArchiveTask
{
    use LocksBoard;

    public function archive(User $actor, Task $task): void
    {
        DB::transaction(function () use ($actor, $task) {
            $board = $this->lockBoard($task->board);
            $task = Task::query()->whereKey($task->getKey())->firstOrFail();
            if ($task->isArchived()) {
                return;
            }
            $task->forceFill(['archived_at' => now()])->save();
            Ordering::renumber($task->column->activeTasks()->get(), $task->column_id);
            TaskHistory::record($task, $actor, 'archived');
            $this->bump($board);
        });
    }

    public function restore(User $actor, Task $task): void
    {
        DB::transaction(function () use ($actor, $task) {
            $board = $this->lockBoard($task->board);
            $task = Task::query()->whereKey($task->getKey())->firstOrFail();
            if (! $task->isArchived()) {
                return;
            }
            $column = $board->columns()->whereKey($task->column_id)->first() ?? $board->columns()->firstOrFail();
            $last = (int) $column->tasks()->whereNull('archived_at')->max('position');
            $complete = $board->isDoneColumn($column);
            $newlyComplete = $complete && $task->completed_at === null;
            $task->forceFill([
                'archived_at' => null,
                'column_id' => $column->getKey(),
                'position' => $last + 10,
                'completed_at' => $complete ? ($task->completed_at ?? now()) : null,
            ])->save();
            TaskHistory::record($task, $actor, 'restored', ['to' => $column->title]);
            if ($newlyComplete) {
                app(RepeatTask::class)->afterCompleted($actor, $board, $task);
            }
            $this->bump($board);
        });
    }
}
