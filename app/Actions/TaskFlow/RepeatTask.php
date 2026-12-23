<?php

namespace App\Actions\TaskFlow;

use App\Models\Board;
use App\Models\Task;
use App\Models\TaskRepeat;
use App\Models\User;
use App\Support\TaskFlow\TaskHistory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Repeating cards. The rule sits on the open occurrence. When that card is
 * completed, the next occurrence is created in the board's first open column
 * with the same title, description, priority, labels, assignee (if still on
 * the project) and checklist (unticked), and the rule moves to it.
 *
 * No scheduler is needed: the next card appears the moment the current one is
 * completed, so repeats work on hosts where cron is missing or paused. The
 * caller holds the board lock, so two completions cannot both create a copy,
 * and a reopened card no longer carries the rule.
 */
class RepeatTask
{
    use LocksBoard;

    /** Sets, changes or removes (frequency "none") the rule on an open card. */
    public function set(User $actor, Task $task, array $data): ?TaskRepeat
    {
        return DB::transaction(function () use ($actor, $task, $data) {
            $board = $this->lockBoard($task->board);
            $task = Task::query()->whereKey($task->getKey())->where('board_id', $board->getKey())->with('board.project', 'repeat')->firstOrFail();
            $project = $task->board->project;
            $current = $task->repeat;
            $frequency = $data['frequency'] ?? 'none';

            if ($frequency === 'none') {
                if ($current) {
                    $current->delete();
                    TaskHistory::record($task, $actor, 'repeat_removed');
                }

                return null;
            }

            if ($task->isArchived()) {
                throw ValidationException::withMessages(['frequency' => 'Restore this card before making it repeat.']);
            }
            if ($task->isComplete()) {
                throw ValidationException::withMessages(['frequency' => 'This card is already complete. Set the repeat on an open card.']);
            }
            if (! array_key_exists($frequency, TaskRepeat::FREQUENCIES)) {
                throw ValidationException::withMessages(['frequency' => 'Choose how often the card repeats.']);
            }
            $every = (int) ($data['every'] ?? 1);
            if ($every < 1 || $every > TaskRepeat::MAX_EVERY) {
                throw ValidationException::withMessages(['every' => 'Choose a number from 1 to '.TaskRepeat::MAX_EVERY.'.']);
            }
            $endsOn = ($data['ends_on'] ?? null) ?: null;
            $today = CarbonImmutable::now($project->timezone)->format('Y-m-d');
            if ($endsOn !== null && $endsOn < $today) {
                throw ValidationException::withMessages(['ends_on' => 'Choose an end date from today on, or leave it empty.']);
            }

            $values = ['frequency' => $frequency, 'every' => $every, 'ends_on' => $endsOn];
            if ($current && $current->frequency === $frequency && $current->every === $every && $current->ends_on?->format('Y-m-d') === $endsOn) {
                return $current;
            }

            $repeat = $current
                ? tap($current)->update($values)
                : $task->repeat()->create($values + ['created_by' => $actor->getKey()]);
            TaskHistory::record($task, $actor, 'repeat_set', ['rule' => $repeat->fresh()->describe()]);

            return $repeat;
        });
    }

    /**
     * Called inside the caller's transaction, with the board row locked,
     * right after $task became complete. Returns the new occurrence, or null.
     */
    public function afterCompleted(User $actor, Board $board, Task $task, ?int $excludeColumnId = null): ?Task
    {
        $repeat = TaskRepeat::query()->where('task_id', $task->getKey())->lockForUpdate()->first();
        if (! $repeat) {
            return null;
        }

        $project = $board->project()->firstOrFail();
        $today = CarbonImmutable::now($project->timezone);
        $base = $task->due_on
            ? CarbonImmutable::parse($task->due_on->format('Y-m-d'), $project->timezone)
            : ($task->completed_at ? CarbonImmutable::parse($task->completed_at)->setTimezone($project->timezone) : $today);
        $due = $repeat->nextDue($base, $today);

        if ($repeat->ends_on !== null && $due->format('Y-m-d') > $repeat->ends_on->format('Y-m-d')) {
            $repeat->delete();
            TaskHistory::record($task, $actor, 'repeat_ended');

            return null;
        }

        $column = $board->columns()->orderBy('position')->orderBy('id')->get()
            ->first(fn ($c) => (int) $c->getKey() !== (int) $board->done_column_id && (int) $c->getKey() !== (int) $excludeColumnId);
        if (! $column) {
            return null; // Only the completion column is left; the rule stays until there is an open column.
        }

        $assigneeId = $task->assignee_id !== null && $project->eligibleUsers()->whereKey($task->assignee_id)->exists()
            ? (int) $task->assignee_id : null;

        $last = (int) $column->tasks()->whereNull('archived_at')->max('position');
        $next = Task::query()->create([
            'workspace_id' => $board->workspace_id,
            'board_id' => $board->getKey(),
            'column_id' => $column->getKey(),
            'position' => $last + 10,
            'title' => $task->title,
            'body' => $task->body,
            'assignee_id' => $assigneeId,
            'priority' => $task->priority,
            'due_on' => $due->format('Y-m-d'),
            'completed_at' => null,
            'version' => 1,
            'reopen_count' => 0,
            'created_by' => $actor->getKey(),
            'repeated_from_id' => $task->getKey(),
        ]);
        $next->labels()->sync($task->labels()->pluck('labels.id')->all());
        foreach ($task->checklist()->get() as $item) {
            $next->checklist()->create(['label' => $item->label, 'position' => $item->position]);
        }

        $repeat->forceFill(['task_id' => $next->getKey()])->save();

        TaskHistory::record($next, $actor, 'repeated', ['to' => $column->title]);
        TaskHistory::record($task, $actor, 'repeat_next', ['to' => $due->format('j M Y')]);

        return $next;
    }
}
