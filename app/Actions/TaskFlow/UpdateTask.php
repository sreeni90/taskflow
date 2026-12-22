<?php

namespace App\Actions\TaskFlow;

use App\Models\Task;
use App\Models\User;
use App\Support\TaskFlow\StaleBoard;
use App\Support\TaskFlow\TaskHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves a card's details: title, description, due date, priority, labels and
 * the one assignee. The form carries the version it was loaded at; a newer
 * version means someone else saved first, and nothing is written. Only
 * changed fields are recorded, once.
 */
class UpdateTask
{
    public function handle(User $actor, Task $task, int $expectedVersion, array $data): Task
    {
        return DB::transaction(function () use ($actor, $task, $expectedVersion, $data) {
            $task = Task::query()->whereKey($task->getKey())->lockForUpdate()->with('board.project')->firstOrFail();
            $project = $task->board->project;

            if ($task->version !== $expectedVersion) {
                throw new StaleBoard($task->version, 'Someone else saved this card after you opened it. Your changes were not saved.');
            }

            $changed = [];
            foreach (['title', 'body', 'priority'] as $field) {
                $value = $data[$field] ?? ($field === 'body' ? null : $task->{$field});
                if ($value !== $task->{$field}) {
                    $task->{$field} = $value;
                    $changed[] = $field === 'body' ? 'description' : $field;
                }
            }

            $due = $data['due_on'] ?? null;
            if ($due !== $task->due_on?->format('Y-m-d')) {
                $task->due_on = $due;
                $changed[] = 'due date';
            }

            $labelIds = collect($data['labels'] ?? [])->map(fn ($id) => (int) $id)->unique()->sort()->values();
            $valid = $project->labels()->whereKey($labelIds)->pluck('id')->sort()->values();
            if ($valid->count() !== $labelIds->count()) {
                throw ValidationException::withMessages(['labels' => 'Choose labels from this project.']);
            }
            $current = $task->labels()->pluck('labels.id')->sort()->values();
            if ($current->all() !== $labelIds->all()) {
                $task->labels()->sync($labelIds->all());
                $changed[] = 'labels';
            }

            $assigneeId = isset($data['assignee_id']) && $data['assignee_id'] !== '' ? (int) $data['assignee_id'] : null;
            $assigneeChanged = $assigneeId !== ($task->assignee_id === null ? null : (int) $task->assignee_id);
            if ($assigneeChanged) {
                if ($assigneeId !== null && ! $project->eligibleUsers()->whereKey($assigneeId)->exists()) {
                    throw ValidationException::withMessages(['assignee_id' => 'Choose an active member of this project.']);
                }
                $task->assignee_id = $assigneeId;
            }

            if (! $changed && ! $assigneeChanged) {
                return $task;
            }

            $task->version++;
            $task->save();

            if ($changed) {
                TaskHistory::record($task, $actor, 'edited', ['fields' => $changed]);
            }
            if ($assigneeChanged) {
                TaskHistory::record($task, $actor, 'assigned', $assigneeId ? ['to' => $task->assignee()->value('name')] : []);
            }

            return $task;
        });
    }
}
