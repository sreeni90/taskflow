<?php

namespace App\Actions\TaskFlow;

use App\Models\Board;
use App\Models\Membership;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\TaskFlow\TaskHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a workspace member to a project, or removes one. A removed person
 * loses access on their next request and is unassigned from open cards.
 */
class ChangeProjectMembers
{
    public function add(User $actor, Project $project, int $userId): void
    {
        DB::transaction(function () use ($actor, $project, $userId) {
            $active = Membership::query()->active()->where('workspace_id', $project->workspace_id)->where('user_id', $userId)->exists();
            if (! $active) {
                throw ValidationException::withMessages(['user_id' => 'Choose an active member of this workspace.']);
            }
            if ($project->hasMember($userId)) {
                return;
            }

            $project->members()->create(['user_id' => $userId, 'added_by' => $actor->getKey()]);
            ActivityLogger::record($project->workspace, $actor, 'project.member_added', $project, ['name' => User::query()->whereKey($userId)->value('name')]);
        });
    }

    public function remove(User $actor, Project $project, int $userId): void
    {
        DB::transaction(function () use ($actor, $project, $userId) {
            $row = $project->members()->where('user_id', $userId)->lockForUpdate()->first();
            if (! $row) {
                throw ValidationException::withMessages(['user_id' => 'That person is not on this project.']);
            }
            if ($project->members()->count() <= 1) {
                throw ValidationException::withMessages(['user_id' => 'A project needs at least one member.']);
            }

            $row->delete();

            // Someone must still be able to manage the project: a workspace manager or the owner on its member list.
            $remaining = $project->members()->pluck('user_id');
            $managers = Membership::query()->active()->where('workspace_id', $project->workspace_id)
                ->whereIn('user_id', $remaining)->where('role', 'manager')->exists()
                || $remaining->contains((int) $project->workspace->owner_user_id);
            if (! $managers) {
                throw ValidationException::withMessages(['user_id' => 'Keep at least one manager on the project, so someone can still change its setup.']);
            }

            Task::query()->where('workspace_id', $project->workspace_id)
                ->whereIn('board_id', Board::query()->where('project_id', $project->getKey())->select('id'))
                ->where('assignee_id', $userId)->whereNull('completed_at')->get()
                ->each(function (Task $task) use ($actor) {
                    $task->forceFill(['assignee_id' => null, 'version' => $task->version + 1])->save();
                    TaskHistory::record($task, $actor, 'assigned');
                });

            // A timer left running on a project the person can no longer open is stopped now.
            app(TrackTime::class)->stopAllOnProject($userId, (int) $project->getKey());

            ActivityLogger::record($project->workspace, $actor, 'project.member_removed', $project, ['name' => User::query()->whereKey($userId)->value('name')]);
        });
    }
}
