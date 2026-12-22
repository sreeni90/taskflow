<?php

namespace App\Actions\TaskFlow;

use App\Models\Board;
use App\Models\Task;
use App\Models\User;
use App\Support\TaskFlow\TaskHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a card at the end of a column on the same board. The assignee, when
 * given, must be an eligible project member.
 */
class CreateTask
{
    use LocksBoard;

    public function handle(User $actor, Board $board, array $data): Task
    {
        return DB::transaction(function () use ($actor, $board, $data) {
            $board = $this->lockBoard($board);
            $column = $board->columns()->whereKey((int) $data['column_id'])->first();
            if (! $column) {
                throw ValidationException::withMessages(['column_id' => 'Choose a column on this board.']);
            }

            $assigneeId = isset($data['assignee_id']) ? (int) $data['assignee_id'] : null;
            if ($assigneeId !== null && ! $board->project->eligibleUsers()->whereKey($assigneeId)->exists()) {
                throw ValidationException::withMessages(['assignee_id' => 'Choose an active member of this project.']);
            }

            $last = (int) $column->tasks()->whereNull('archived_at')->max('position');
            $task = Task::query()->create([
                'workspace_id' => $board->workspace_id,
                'board_id' => $board->getKey(),
                'column_id' => $column->getKey(),
                'position' => $last + 10,
                'title' => $data['title'],
                'assignee_id' => $assigneeId,
                'priority' => $data['priority'] ?? 'normal',
                'completed_at' => $board->isDoneColumn($column) ? now() : null,
                'version' => 1,
                'reopen_count' => 0,
                'created_by' => $actor->getKey(),
            ]);

            TaskHistory::record($task, $actor, 'created', ['to' => $column->title]);
            if ($assigneeId !== null) {
                TaskHistory::record($task, $actor, 'assigned', ['to' => $task->assignee->name]);
            }
            $this->bump($board);

            return $task;
        });
    }
}
