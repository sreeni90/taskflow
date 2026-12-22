<?php

namespace App\Support\TaskFlow;

use App\Models\Task;
use Illuminate\Support\Collection;

/**
 * Card order inside a column. Positions are renumbered in steps of ten after
 * every change, and ties are broken by id, so every reader sees the same
 * order. Only rows whose position changed are written.
 */
class Ordering
{
    public const STEP = 10;

    /**
     * @param  Collection<int, Task>  $tasks  in the wanted order
     */
    public static function renumber(Collection $tasks, int $columnId): void
    {
        $position = self::STEP;
        foreach ($tasks->values() as $task) {
            if ($task->position !== $position || (int) $task->column_id !== $columnId) {
                Task::query()->whereKey($task->getKey())->update(['position' => $position, 'column_id' => $columnId]);
                $task->position = $position;
                $task->column_id = $columnId;
            }
            $position += self::STEP;
        }
    }

    /** Insert $task before the card with id $beforeId, or at the end when null. */
    public static function insert(Collection $others, Task $task, ?int $beforeId): Collection
    {
        $others = $others->reject(fn (Task $t) => $t->is($task))->values();
        $index = $beforeId === null ? $others->count() : $others->search(fn (Task $t) => (int) $t->getKey() === $beforeId);
        $others->splice($index === false ? $others->count() : $index, 0, [$task]);

        return $others;
    }
}
