<?php

namespace App\Actions\TaskFlow;

use App\Models\Label;
use App\Models\Project;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Project labels. Names are unique per project, ignoring case. */
class ManageLabels
{
    public function add(User $actor, Project $project, string $name): Label
    {
        return DB::transaction(function () use ($actor, $project, $name) {
            if ($project->labels()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
                throw ValidationException::withMessages(['name' => 'This project already has a label with that name.']);
            }
            $label = $project->labels()->create(['name' => $name]);
            ActivityLogger::record($project->workspace, $actor, 'project.label_added', $project, ['name' => $name]);

            return $label;
        });
    }

    public function remove(User $actor, Project $project, Label $label): void
    {
        DB::transaction(function () use ($actor, $project, $label) {
            $label->delete();
            ActivityLogger::record($project->workspace, $actor, 'project.label_removed', $project, ['name' => $label->name]);
        });
    }
}
