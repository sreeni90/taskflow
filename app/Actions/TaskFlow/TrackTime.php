<?php

namespace App\Actions\TaskFlow;

use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Time on cards: a timer you start and stop, or minutes logged by hand.
 *
 * A person has at most one running timer. Starting and stopping lock the
 * person's user row, so two tabs cannot leave two timers running; starting a
 * timer while another runs stops the other one first. A timer counts whole
 * minutes, at least one, and at most a day; anything longer is cut to a day,
 * because a forgotten timer should not turn into a week of work.
 */
class TrackTime
{
    /** @return array{0: TimeEntry, 1: ?TimeEntry} the new timer and the one it stopped, if any */
    public function start(User $actor, Task $task): array
    {
        return DB::transaction(function () use ($actor, $task) {
            $this->lockPerson($actor);
            $task->loadMissing('board.project');
            $this->ensureOpen($task);

            $stopped = null;
            $running = TimeEntry::query()->running()->where('user_id', $actor->getKey())->first();
            if ($running && (int) $running->task_id === (int) $task->getKey()) {
                return [$running, null];
            }
            if ($running) {
                $stopped = $this->finish($running);
            }

            $project = $task->board->project;
            $entry = TimeEntry::query()->create([
                'workspace_id' => $task->workspace_id,
                'project_id' => $project->getKey(),
                'task_id' => $task->getKey(),
                'user_id' => $actor->getKey(),
                'spent_on' => CarbonImmutable::now($project->timezone)->format('Y-m-d'),
                'started_at' => now(),
            ]);

            return [$entry, $stopped];
        });
    }

    /** Stops the person's running timer on this card. Null when none was running. */
    public function stop(User $actor, Task $task): ?TimeEntry
    {
        return DB::transaction(function () use ($actor, $task) {
            $this->lockPerson($actor);
            $running = TimeEntry::query()->running()->where('user_id', $actor->getKey())->where('task_id', $task->getKey())->first();

            return $running ? $this->finish($running) : null;
        });
    }

    public function log(User $actor, Task $task, string $spentOn, int $minutes, ?string $note): TimeEntry
    {
        return DB::transaction(function () use ($actor, $task, $spentOn, $minutes, $note) {
            $task->loadMissing('board.project');
            $this->ensureOpen($task);
            $project = $task->board->project;

            if ($minutes < 1 || $minutes > TimeEntry::MAX_MINUTES) {
                throw ValidationException::withMessages(['hours' => 'Enter between 1 minute and 24 hours.']);
            }
            if ($spentOn > CarbonImmutable::now($project->timezone)->format('Y-m-d')) {
                throw ValidationException::withMessages(['spent_on' => 'Time cannot be logged for a future date.']);
            }

            return TimeEntry::query()->create([
                'workspace_id' => $task->workspace_id,
                'project_id' => $project->getKey(),
                'task_id' => $task->getKey(),
                'user_id' => $actor->getKey(),
                'spent_on' => $spentOn,
                'minutes' => $minutes,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ]);
        });
    }

    public function delete(TimeEntry $entry): void
    {
        $entry->delete();
    }

    /** Stops every running timer of a person on one project (used when they leave it). */
    public function stopAllOnProject(int $userId, int $projectId): int
    {
        $count = 0;
        TimeEntry::query()->running()->where('user_id', $userId)->where('project_id', $projectId)->get()
            ->each(function (TimeEntry $entry) use (&$count) {
                $this->finish($entry);
                $count++;
            });

        return $count;
    }

    /** Stops every running timer of a person in one workspace (used when they are removed from it). */
    public function stopAllInWorkspace(int $userId, int $workspaceId): int
    {
        $count = 0;
        TimeEntry::query()->running()->where('user_id', $userId)->where('workspace_id', $workspaceId)->get()
            ->each(function (TimeEntry $entry) use (&$count) {
                $this->finish($entry);
                $count++;
            });

        return $count;
    }

    private function finish(TimeEntry $entry): TimeEntry
    {
        $now = now();
        $seconds = max(0, $now->getTimestamp() - $entry->started_at->getTimestamp());
        $minutes = min(TimeEntry::MAX_MINUTES, max(1, (int) ceil($seconds / 60)));
        $entry->forceFill(['minutes' => $minutes, 'stopped_at' => $now])->save();

        return $entry;
    }

    private function ensureOpen(Task $task): void
    {
        if ($task->isArchived()) {
            throw ValidationException::withMessages(['time' => 'Restore this card before tracking time on it.']);
        }
    }

    private function lockPerson(User $actor): void
    {
        User::query()->whereKey($actor->getKey())->lockForUpdate()->first();
    }
}
