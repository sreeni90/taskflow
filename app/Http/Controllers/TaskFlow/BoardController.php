<?php

namespace App\Http\Controllers\TaskFlow;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Support\CurrentWorkspace;
use App\Support\TaskFlow\Progress;
use App\Support\TaskFlow\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class BoardController extends Controller
{
    public function show(Request $request, CurrentWorkspace $current, ProjectAccess $access, string $board): Response
    {
        $board = $access->board((int) $board);

        return response(view('taskflow.board', self::data($current, $access, $board)));
    }

    /** Lightweight revision check for optional polling. */
    public function revision(ProjectAccess $access, string $board): JsonResponse
    {
        return response()->json(['revision' => $access->board((int) $board)->revision]);
    }

    public function archived(CurrentWorkspace $current, ProjectAccess $access, string $board): Response
    {
        $board = $access->board((int) $board);

        return response(view('taskflow.archived', [
            'workspace' => $current->workspace,
            'board' => $board,
            'project' => $board->project,
            'tasks' => $board->tasks()->whereNotNull('archived_at')->with('column')->latest('archived_at')->get(),
            'writable' => ! $board->project->isArchived(),
        ]));
    }

    /** Everything the board view needs; also used to answer a stale move with 409. */
    public static function data(CurrentWorkspace $current, ProjectAccess $access, Board $board, array $extra = []): array
    {
        $board->refresh();
        $project = $board->project;
        $columns = $board->columns()->with(['activeTasks' => fn ($q) => $q->with(['assignee:id,name', 'labels', 'repeat'])->withCount([
            'checklist', 'checklist as checked_count' => fn ($c) => $c->whereNotNull('checked_at'), 'files',
        ])->withSum('timeEntries as minutes_logged', 'minutes')])->get();

        return array_merge([
            'workspace' => $current->workspace,
            'board' => $board,
            'project' => $project,
            'columns' => $columns,
            'progress' => Progress::for($board),
            'assignees' => $project->eligibleUsers()->get(['users.id', 'users.name']),
            'canManage' => $access->canManage($project),
            'writable' => ! $project->isArchived(),
            'pollSeconds' => max(0, (int) config('taskflow.poll_seconds')),
            'conflict' => null,
        ], $extra);
    }
}
