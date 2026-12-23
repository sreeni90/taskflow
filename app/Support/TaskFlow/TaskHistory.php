<?php

namespace App\Support\TaskFlow;

use App\Models\Task;
use App\Models\TaskEvent;
use App\Models\User;

/**
 * Writes one history line per successful change. Callers write it inside the
 * same transaction as the change, so a rolled-back change leaves no line.
 */
class TaskHistory
{
    private const ALLOWED = ['from', 'to', 'fields', 'label', 'rule', 'file'];

    public static function record(Task $task, ?User $actor, string $event, array $details = []): TaskEvent
    {
        $details = array_intersect_key($details, array_flip(self::ALLOWED));

        return TaskEvent::query()->create([
            'task_id' => $task->getKey(),
            'actor_id' => $actor?->getKey(),
            'event' => $event,
            'details' => $details ?: null,
        ]);
    }
}
