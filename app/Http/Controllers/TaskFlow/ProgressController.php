<?php

namespace App\Http\Controllers\TaskFlow;

use App\Http\Controllers\Controller;
use App\Support\CurrentWorkspace;
use App\Support\TaskFlow\Progress;
use App\Support\TaskFlow\ProjectAccess;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

class ProgressController extends Controller
{
    public function __invoke(CurrentWorkspace $current, ProjectAccess $access, string $board): View
    {
        $board = $access->board((int) $board);
        $project = $board->project;
        $today = CarbonImmutable::now($project->timezone)->format('Y-m-d');
        $active = $board->tasks()->whereNull('archived_at')->with('assignee:id,name')->get();

        $byAssignee = $active->where('column_id', '!=', $board->done_column_id)
            ->groupBy(fn ($t) => $t->assignee?->name ?? 'Unassigned')
            ->map(fn ($tasks) => [
                'open' => $tasks->count(),
                'overdue' => $tasks->filter(fn ($t) => $t->due_on && $t->due_on->format('Y-m-d') < $today)->count(),
            ])->sortKeys();

        return view('taskflow.progress', [
            'workspace' => $current->workspace,
            'board' => $board,
            'project' => $project,
            'progress' => Progress::for($board),
            'columns' => $board->columns()->withCount(['tasks as active_count' => fn ($q) => $q->whereNull('archived_at')])->get(),
            'byAssignee' => $byAssignee,
            'completedThisWeek' => $active->filter(fn ($t) => $t->completed_at && $t->completed_at->gte(now()->subDays(7)))->count(),
            'today' => $today,
        ]);
    }
}
