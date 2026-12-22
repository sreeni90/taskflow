<?php

namespace App\Support\TaskFlow;

use App\Enums\Role;
use App\Models\Board;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Project access on top of the workspace rules. The workspace was already
 * resolved through an active membership; a project additionally needs a
 * project_members row. A project the user is not on is reported as not
 * found, so its existence is never revealed. Everything is re-read on each
 * request, so removing someone takes effect on their next click.
 */
class ProjectAccess
{
    public function __construct(private CurrentWorkspace $current) {}

    public function user(): User
    {
        return auth()->user();
    }

    public function project(int $id): Project
    {
        $project = $this->current->workspace->projects()->whereKey($id)->first();
        $this->ensureMember($project);

        return $project;
    }

    public function board(int $id): Board
    {
        $board = $this->current->workspace->boards()->whereKey($id)->with('project')->first();
        $this->ensureMember($board?->project);

        return $board;
    }

    public function task(int $id): Task
    {
        $task = $this->current->workspace->tasks()->whereKey($id)->with('board.project')->first();
        $this->ensureMember($task?->board?->project);

        return $task;
    }

    /** Workspace managers (and the owner) can create projects. */
    public function canCreateProjects(): bool
    {
        return $this->current->role->atLeast(Role::Manager);
    }

    /** Managers on the project maintain its members, columns, labels and settings. */
    public function canManage(Project $project): bool
    {
        return $this->current->role->atLeast(Role::Manager) && $project->hasMember($this->user());
    }

    public function ensureCanManage(Project $project): void
    {
        if (! $this->canManage($project)) {
            throw new AccessDeniedHttpException('Only managers on this project can change its setup.');
        }
    }

    /** Archived projects are read-only until a manager restores them. */
    public function ensureWritable(Project $project): void
    {
        if ($project->isArchived()) {
            throw new AccessDeniedHttpException('This project is archived. A manager can restore it from the project settings.');
        }
    }

    private function ensureMember(?Project $project): void
    {
        if (! $project || (int) $project->workspace_id !== (int) $this->current->workspace->getKey() || ! $project->hasMember($this->user())) {
            throw new NotFoundHttpException;
        }
    }
}
