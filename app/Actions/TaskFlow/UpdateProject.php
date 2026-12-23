<?php

namespace App\Actions\TaskFlow;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\TaskFlow\TaskHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Renames a project, changes its timezone or completion column, and
 * archives or restores it. Changing the completion column completes the
 * cards already in the new one and reopens the cards left in the old one.
 */
class UpdateProject
{
    use LocksBoard;

    public function handle(User $actor, Project $project, array $data): Project
    {
        return DB::transaction(function () use ($actor, $project, $data) {
            $project = Project::query()->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
            $fields = [];

            foreach (['name', 'timezone'] as $field) {
                if (array_key_exists($field, $data) && $data[$field] !== $project->{$field}) {
                    $project->{$field} = $data[$field];
                    $fields[] = $field;
                }
            }

            if (array_key_exists('archived', $data)) {
                $archived = (bool) $data['archived'];
                if ($archived !== $project->isArchived()) {
                    $project->archived_at = $archived ? now() : null;
                    $fields[] = $archived ? 'archived' : 'restored';
                }
            }
            $project->save();

            if (isset($data['done_column_id'])) {
                $board = $this->lockBoard($project->board);
                $column = $board->columns()->whereKey((int) $data['done_column_id'])->first();
                if (! $column) {
                    throw ValidationException::withMessages(['done_column_id' => 'Choose a column on this board.']);
                }
                if (! $board->isDoneColumn($column)) {
                    $this->changeDoneColumn($actor, $board, $column->getKey());
                    $fields[] = 'completion column';
                }
            }

            if ($fields) {
                ActivityLogger::record($project->workspace, $actor, 'project.updated', $project, ['fields' => $fields, 'name' => $project->name]);
            }

            return $project;
        });
    }

    private function changeDoneColumn(User $actor, $board, int $columnId): void
    {
        $old = $board->done_column_id;
        $board->done_column_id = $columnId;
        $board->save();

        $now = now();
        Task::query()->where('board_id', $board->getKey())->whereNull('archived_at')->where('column_id', $columnId)->whereNull('completed_at')
            ->get()->each(function (Task $task) use ($actor, $now, $board) {
                $task->forceFill(['completed_at' => $now])->save();
                TaskHistory::record($task, $actor, 'completed');
                app(RepeatTask::class)->afterCompleted($actor, $board, $task);
            });

        if ($old) {
            Task::query()->where('board_id', $board->getKey())->whereNull('archived_at')->where('column_id', $old)->whereNotNull('completed_at')
                ->get()->each(function (Task $task) use ($actor) {
                    $task->forceFill(['completed_at' => null, 'reopen_count' => $task->reopen_count + 1])->save();
                    TaskHistory::record($task, $actor, 'reopened');
                });
        }

        $this->bump($board);
    }
}
