<?php

namespace Tests\Concerns;

use App\Actions\TaskFlow\CreateProject;
use App\Actions\TaskFlow\CreateTask;
use App\Enums\Role;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;

trait BuildsProjects
{
    /** A workspace, its owner (a manager on the project) and one project with To do, Doing and Done. */
    protected function project(?Workspace $workspace = null, array $members = [], string $name = 'Site launch', string $timezone = 'UTC'): Project
    {
        $workspace ??= Workspace::factory()->create();

        return app(CreateProject::class)->handle($workspace->owner, $workspace, [
            'name' => $name,
            'timezone' => $timezone,
            'done_column' => 2,
            'members' => collect($members)->map(fn (User $u) => $u->id)->all(),
        ]);
    }

    protected function boardOf(Project $project): Board
    {
        return $project->board()->firstOrFail();
    }

    protected function col(Project $project, string $title): BoardColumn
    {
        return $this->boardOf($project)->columns()->where('title', $title)->firstOrFail();
    }

    protected function card(Project $project, string $title, string $column = 'To do', array $extra = []): Task
    {
        return app(CreateTask::class)->handle($project->workspace->owner, $this->boardOf($project), array_merge([
            'column_id' => $this->col($project, $column)->id,
            'title' => $title,
        ], $extra));
    }

    /** A workspace member who is also on the project. */
    protected function teammate(Project $project, Role $role = Role::Member): User
    {
        $user = $this->memberOf($project->workspace, $role);
        $project->members()->create(['user_id' => $user->id]);

        return $user;
    }

    /** Card titles of a column in saved order. */
    protected function order(Project $project, string $column): array
    {
        return $this->col($project, $column)->activeTasks()->pluck('title')->all();
    }

    protected function revision(Project $project): int
    {
        return $this->boardOf($project)->fresh()->revision;
    }
}
