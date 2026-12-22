<?php

namespace App\Http\Controllers\TaskFlow;

use App\Actions\TaskFlow\ChangeProjectMembers;
use App\Actions\TaskFlow\CreateProject;
use App\Actions\TaskFlow\ManageLabels;
use App\Actions\TaskFlow\UpdateProject;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Project;
use App\Support\CurrentWorkspace;
use App\Support\TaskFlow\Progress;
use App\Support\TaskFlow\ProjectAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current, ProjectAccess $access): View
    {
        $projects = $current->workspace->projects()->visibleTo($request->user())
            ->with('board')->orderByRaw('archived_at IS NOT NULL')->orderBy('name')->get();

        return view('taskflow.projects', [
            'workspace' => $current->workspace,
            'projects' => $projects,
            'progress' => $projects->mapWithKeys(fn (Project $p) => [$p->id => $p->board ? Progress::for($p->board) : null]),
            'canCreate' => $access->canCreateProjects(),
            'people' => $this->workspaceMembers($current),
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current, ProjectAccess $access, CreateProject $create): RedirectResponse
    {
        abort_unless($access->canCreateProjects(), 403, 'Only managers can create projects.');
        $data = $request->validateWithBag('newProject', [
            'name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'timezone:all'],
            'done_column' => ['required', 'integer', Rule::in([0, 1, 2])],
            'members' => ['array', 'max:200'],
            'members.*' => ['integer'],
        ]);

        try {
            $project = $create->handle($request->user(), $current->workspace, $data);
        } catch (ValidationException $e) {
            throw $e->errorBag('newProject');
        }

        return redirect()->route('boards.show', [$current->workspace->slug, $project->board->id])
            ->with('status', 'Project created with To do, Doing and Done columns.')->setStatusCode(303);
    }

    public function settings(Request $request, CurrentWorkspace $current, ProjectAccess $access, string $project): View
    {
        $project = $access->project((int) $project);
        $board = $project->board;
        $members = $project->members()->with('user')->get()->sortBy('user.name');

        return view('taskflow.settings', [
            'workspace' => $current->workspace,
            'project' => $project,
            'board' => $board,
            'columns' => $board->columns()->withCount(['tasks as active_count' => fn ($q) => $q->whereNull('archived_at')])->get(),
            'members' => $members,
            'candidates' => $this->workspaceMembers($current)->reject(fn ($u) => $members->pluck('user_id')->contains($u->id)),
            'labels' => $project->labels()->get(),
            'canManage' => $access->canManage($project),
        ]);
    }

    public function update(Request $request, CurrentWorkspace $current, ProjectAccess $access, UpdateProject $update, string $project): RedirectResponse
    {
        $project = $access->project((int) $project);
        $access->ensureCanManage($project);
        if (! $request->has('archived')) {
            $access->ensureWritable($project);
        }

        $data = $request->validateWithBag('project', [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'timezone' => ['sometimes', 'required', 'timezone:all'],
            'done_column_id' => ['sometimes', 'required', 'integer'],
            'archived' => ['sometimes', 'boolean'],
        ]);
        $update->handle($request->user(), $project, $data);

        $message = match (true) {
            isset($data['archived']) => $data['archived'] ? 'Project archived. Its board is read-only until it is restored.' : 'Project restored.',
            default => 'Project settings saved.',
        };

        return $this->back($current, $project, $message);
    }

    public function addMember(Request $request, CurrentWorkspace $current, ProjectAccess $access, ChangeProjectMembers $members, string $project): RedirectResponse
    {
        $project = $access->project((int) $project);
        $access->ensureCanManage($project);
        $access->ensureWritable($project);
        $data = $request->validateWithBag('members', ['user_id' => ['required', 'integer']]);
        $members->add($request->user(), $project, (int) $data['user_id']);

        return $this->back($current, $project, 'Added to the project.');
    }

    public function removeMember(Request $request, CurrentWorkspace $current, ProjectAccess $access, ChangeProjectMembers $members, string $project, string $user): RedirectResponse
    {
        $project = $access->project((int) $project);
        $access->ensureCanManage($project);
        $access->ensureWritable($project);
        $members->remove($request->user(), $project, (int) $user);

        return $this->back($current, $project, 'Removed from the project. Their open cards are now unassigned.');
    }

    public function addLabel(Request $request, CurrentWorkspace $current, ProjectAccess $access, ManageLabels $labels, string $project): RedirectResponse
    {
        $project = $access->project((int) $project);
        $access->ensureCanManage($project);
        $access->ensureWritable($project);
        $data = $request->validateWithBag('labels', ['name' => ['required', 'string', 'max:40']]);
        try {
            $labels->add($request->user(), $project, trim($data['name']));
        } catch (ValidationException $e) {
            throw $e->errorBag('labels');
        }

        return $this->back($current, $project, 'Label added.');
    }

    public function removeLabel(Request $request, CurrentWorkspace $current, ProjectAccess $access, ManageLabels $labels, string $project, string $label): RedirectResponse
    {
        $project = $access->project((int) $project);
        $access->ensureCanManage($project);
        $access->ensureWritable($project);
        $labels->remove($request->user(), $project, $project->labels()->whereKey((int) $label)->firstOrFail());

        return $this->back($current, $project, 'Label removed.');
    }

    private function back(CurrentWorkspace $current, Project $project, string $message): RedirectResponse
    {
        return redirect()->route('projects.settings', [$current->workspace->slug, $project->id])->with('status', $message)->setStatusCode(303);
    }

    private function workspaceMembers(CurrentWorkspace $current)
    {
        return Membership::query()->active()->where('workspace_id', $current->workspace->getKey())
            ->with('user:id,name,email')->get()->pluck('user')->filter()->sortBy('name')->values();
    }
}
