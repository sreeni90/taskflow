<?php

namespace App\Actions\TaskFlow;

use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\TaskFlow\Ordering;
use App\Support\TaskFlow\TaskHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Column changes. Each one locks the board, raises its revision and keeps
 * column positions in steps of ten. A column holding active cards is removed
 * only together with a relocation of those cards to another column.
 */
class ManageColumns
{
    use LocksBoard;

    public const MAX_COLUMNS = 12;

    public function add(User $actor, Board $board, string $title): BoardColumn
    {
        return DB::transaction(function () use ($actor, $board, $title) {
            $board = $this->lockBoard($board);
            $count = $board->columns()->count();
            if ($count >= self::MAX_COLUMNS) {
                throw ValidationException::withMessages(['title' => 'A board can have up to '.self::MAX_COLUMNS.' columns.']);
            }
            $column = $board->columns()->create(['title' => $title, 'position' => ($count + 1) * 10]);
            $this->renumber($board);
            $this->bump($board);
            $this->log($actor, $board, 'board.column_added', $title);

            return $column;
        });
    }

    public function rename(User $actor, Board $board, BoardColumn $column, string $title): void
    {
        DB::transaction(function () use ($actor, $board, $column, $title) {
            $board = $this->lockBoard($board);
            $column = $this->columnOf($board, $column->getKey());
            if ($column->title === $title) {
                return;
            }
            $column->update(['title' => $title]);
            $this->bump($board);
            $this->log($actor, $board, 'board.column_renamed', $title);
        });
    }

    /** Moves a column one place left (-1) or right (+1). */
    public function shift(User $actor, Board $board, BoardColumn $column, int $direction): void
    {
        DB::transaction(function () use ($actor, $board, $column, $direction) {
            $board = $this->lockBoard($board);
            $columns = $board->columns()->get()->values();
            $index = $columns->search(fn ($c) => $c->is($column));
            $target = $index === false ? false : $index + ($direction < 0 ? -1 : 1);
            if ($index === false || $target < 0 || $target >= $columns->count()) {
                return;
            }
            [$columns[$index], $columns[$target]] = [$columns[$target], $columns[$index]];
            $this->renumber($board, $columns);
            $this->bump($board);
            $this->log($actor, $board, 'board.column_moved', $column->title);
        });
    }

    /**
     * Removes a column. When it still holds active cards, $relocateTo must
     * name another column on the same board; the cards move there (after
     * the cards already in it) in the same transaction. Archived cards that
     * pointed at the column move too, so a later restore finds a column.
     */
    public function remove(User $actor, Board $board, BoardColumn $column, ?int $relocateTo): void
    {
        DB::transaction(function () use ($actor, $board, $column, $relocateTo) {
            $board = $this->lockBoard($board);
            $column = $this->columnOf($board, $column->getKey());
            $columns = $board->columns()->get();

            if ($columns->count() <= 1) {
                throw ValidationException::withMessages(['column' => 'A board needs at least one column.']);
            }
            if ($board->isDoneColumn($column)) {
                throw ValidationException::withMessages(['column' => 'This is the completion column. Choose another completion column in the project settings first.']);
            }

            $active = $column->activeTasks()->get();
            $target = null;
            if ($relocateTo !== null) {
                $target = $columns->first(fn ($c) => (int) $c->getKey() === $relocateTo && ! $c->is($column));
                if (! $target) {
                    throw ValidationException::withMessages(['relocate_to' => 'Choose another column on this board for the cards.']);
                }
            }
            if ($active->isNotEmpty() && ! $target) {
                throw ValidationException::withMessages(['relocate_to' => 'This column still holds '.$active->count().' '.str('card')->plural($active->count()).'. Choose where to move them first.']);
            }
            $target ??= $columns->first(fn ($c) => ! $c->is($column));

            if ($active->isNotEmpty()) {
                $ordered = $target->activeTasks()->get()->concat($active);
                Ordering::renumber($ordered, $target->getKey());
                $completes = $board->isDoneColumn($target);
                foreach ($active as $task) {
                    $newlyComplete = $completes && $task->completed_at === null;
                    $task->forceFill(['completed_at' => $completes ? ($task->completed_at ?? now()) : null])->save();
                    TaskHistory::record($task, $actor, 'relocated', ['from' => $column->title, 'to' => $target->title]);
                    if ($completes) {
                        TaskHistory::record($task, $actor, 'completed');
                    }
                    if ($newlyComplete) {
                        app(RepeatTask::class)->afterCompleted($actor, $board, $task, $column->getKey());
                    }
                }
            }

            Task::query()->where('column_id', $column->getKey())->whereNotNull('archived_at')
                ->update(['column_id' => $target->getKey()]);

            $column->delete();
            $this->renumber($board);
            $this->bump($board);
            $this->log($actor, $board, 'board.column_removed', $column->title);
        });
    }

    private function columnOf(Board $board, int $id): BoardColumn
    {
        return $board->columns()->whereKey($id)->firstOrFail();
    }

    private function renumber(Board $board, $columns = null): void
    {
        $position = 10;
        foreach (($columns ?? $board->columns()->get()) as $column) {
            if ($column->position !== $position) {
                $column->update(['position' => $position]);
            }
            $position += 10;
        }
    }

    private function log(User $actor, Board $board, string $event, string $name): void
    {
        ActivityLogger::record($board->project->workspace, $actor, $event, $board, ['name' => $name]);
    }
}
