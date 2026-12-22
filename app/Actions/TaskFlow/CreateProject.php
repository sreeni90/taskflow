<?php

namespace App\Actions\TaskFlow;

use App\Models\Board;
use App\Models\Membership;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a project, its member list (the creator plus chosen workspace
 * members) and one board with three starting columns, one of which is the
 * completion column.
 */
class CreateProject
{
    public const DEFAULT_COLUMNS = ['To do', 'Doing', 'Done'];

    /**
     * @param  array{name: string, timezone: string, done_column?: int, members?: array<int>}  $data
     */
    public function handle(User $actor, Workspace $workspace, array $data): Project
    {
        return DB::transaction(function () use ($actor, $workspace, $data) {
            $memberIds = collect($data['members'] ?? [])->map(fn ($id) => (int) $id)->push($actor->getKey())->unique();
            $eligible = Membership::query()->active()->where('workspace_id', $workspace->getKey())
                ->whereIn('user_id', $memberIds)->pluck('user_id');
            if ($eligible->count() !== $memberIds->count()) {
                throw ValidationException::withMessages(['members' => 'Choose people who are active members of this workspace.']);
            }

            $project = Project::query()->create([
                'workspace_id' => $workspace->getKey(),
                'name' => $data['name'],
                'timezone' => $data['timezone'],
                'created_by' => $actor->getKey(),
            ]);

            foreach ($memberIds as $userId) {
                $project->members()->create(['user_id' => $userId, 'added_by' => $actor->getKey()]);
            }

            $board = Board::query()->create([
                'workspace_id' => $workspace->getKey(),
                'project_id' => $project->getKey(),
                'title' => $data['name'],
                'revision' => 1,
            ]);

            $doneIndex = (int) ($data['done_column'] ?? 2);
            $doneIndex = array_key_exists($doneIndex, self::DEFAULT_COLUMNS) ? $doneIndex : 2;
            foreach (self::DEFAULT_COLUMNS as $i => $title) {
                $column = $board->columns()->create(['title' => $title, 'position' => ($i + 1) * 10]);
                if ($i === $doneIndex) {
                    $board->done_column_id = $column->getKey();
                }
            }
            $board->save();

            ActivityLogger::record($workspace, $actor, 'project.created', $project, ['name' => $project->name]);

            return $project;
        });
    }
}
