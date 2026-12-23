<?php

namespace App\Actions\TaskFlow;

use App\Models\Board;
use App\Models\Task;
use App\Models\User;
use App\Support\TaskFlow\Ordering;
use App\Support\TaskFlow\TaskHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one move action, used by drag and drop and by the keyboard Move menu.
 *
 * Inside one transaction it locks the board row, compares the revision the
 * page was loaded at, validates the target column and the card to place
 * before, renumbers the affected columns in steps of ten, sets or clears the
 * completion time, writes one history line and raises the revision. A stale
 * revision or a target from another board writes nothing.
 */
class MoveTask
{
    use LocksBoard;

    public function __construct(private RepeatTask $repeats) {}

    public function handle(User $actor, Task $task, int $columnId, ?int $beforeId, int $expectedRevision): Task
    {
        return DB::transaction(function () use ($actor, $task, $columnId, $beforeId, $expectedRevision) {
            $board = $this->lockBoard($task->board, $expectedRevision);
            $task = Task::query()->whereKey($task->getKey())->where('board_id', $board->getKey())->firstOrFail();

            if ($task->isArchived()) {
                throw ValidationException::withMessages(['task' => 'Restore this card before moving it.']);
            }

            $target = $board->columns()->whereKey($columnId)->first();
            if (! $target) {
                throw ValidationException::withMessages(['column_id' => 'That column is not on this board.']);
            }

            $before = null;
            if ($beforeId !== null) {
                $before = Task::query()->whereKey($beforeId)->where('board_id', $board->getKey())
                    ->where('column_id', $target->getKey())->whereNull('archived_at')->first();
                if (! $before || $before->is($task)) {
                    throw ValidationException::withMessages(['before_id' => 'Choose a card in the target column.']);
                }
            }

            $source = $task->column;
            $wanted = Ordering::insert($target->activeTasks()->get(), $task, $beforeId);
            if ($source->is($target) && $wanted->pluck('id')->all() === $target->activeTasks()->pluck('id')->all()) {
                return $task; // Already in place: no change, no history, no new revision.
            }

            Ordering::renumber($wanted, $target->getKey());
            if (! $source->is($target)) {
                Ordering::renumber($source->activeTasks()->get(), $source->getKey());
            }

            $task->refresh();
            $wasComplete = $task->isComplete();
            $nowComplete = $board->isDoneColumn($target);
            if ($nowComplete && ! $wasComplete) {
                $task->completed_at = now();
            } elseif (! $nowComplete && $wasComplete) {
                $task->completed_at = null;
                $task->reopen_count++;
            }
            $task->save();

            TaskHistory::record($task, $actor, $source->is($target) ? 'reordered' : 'moved', ['from' => $source->title, 'to' => $target->title]);
            if ($nowComplete !== $wasComplete) {
                TaskHistory::record($task, $actor, $nowComplete ? 'completed' : 'reopened');
            }
            if ($nowComplete && ! $wasComplete) {
                $this->repeats->afterCompleted($actor, $board, $task);
            }
            $this->bump($board);

            return $task;
        });
    }
}
