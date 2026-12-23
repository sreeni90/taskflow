<?php

namespace App\Http\Controllers\TaskFlow;

use App\Actions\TaskFlow\ArchiveTask;
use App\Actions\TaskFlow\CreateTask;
use App\Actions\TaskFlow\MoveTask;
use App\Actions\TaskFlow\UpdateTask;
use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Support\CurrentWorkspace;
use App\Support\TaskFlow\ProjectAccess;
use App\Support\TaskFlow\StaleBoard;
use App\Support\TaskFlow\UploadLimit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class TaskController extends Controller
{
    public function store(Request $request, CurrentWorkspace $current, ProjectAccess $access, CreateTask $create, string $board): RedirectResponse
    {
        $board = $access->board((int) $board);
        $access->ensureWritable($board->project);
        $data = $request->validateWithBag('newTask', [
            'column_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:200'],
            'assignee_id' => ['nullable', 'integer'],
            'priority' => ['nullable', Rule::in(array_keys(Task::PRIORITIES))],
        ], [], ['title' => 'card title']);
        try {
            $task = $create->handle($request->user(), $board, array_filter($data, fn ($v) => $v !== null));
        } catch (ValidationException $e) {
            throw $e->errorBag('newTask');
        }

        return redirect()->to(route('boards.show', [$current->workspace->slug, $board->id]).'#task-'.$task->id)
            ->with('status', 'Card added.')->setStatusCode(303);
    }

    public function show(Request $request, CurrentWorkspace $current, ProjectAccess $access, string $task): View
    {
        $task = $access->task((int) $task);
        $project = $task->board->project;
        // Each comment is written together with one "commented" history line, so the
        // nth such line carries the nth comment and the order is the order of writes.
        $comments = $task->comments()->with('author:id,name')->orderBy('id')->get()->values();
        $next = 0;
        $timeline = $task->events()->with('actor:id,name')->get()->map(function ($e) use ($comments, &$next) {
            $comment = $e->event === 'commented' ? $comments->get($next++) : null;

            return ['at' => $e->created_at, 'actor' => $e->actor?->name, 'text' => $e->summary(), 'comment' => $comment?->body, 'event' => $comment ? 'comment' : $e->event];
        });

        return view('taskflow.task', [
            'workspace' => $current->workspace,
            'task' => $task,
            'board' => $task->board,
            'project' => $project,
            'column' => $task->column,
            'labels' => $project->labels()->get(),
            'taskLabels' => $task->labels()->pluck('labels.id')->all(),
            'assignees' => $project->eligibleUsers()->get(['users.id', 'users.name']),
            'checklist' => $task->checklist()->with('checker:id,name')->get(),
            'timeline' => $timeline,
            'timezone' => $request->user()->timezone ?: $project->timezone,
            'writable' => ! $project->isArchived(),
            'canManage' => $access->canManage($project),
            'repeat' => $task->repeat,
            'repeatedFrom' => $task->repeatedFrom()->first(['id', 'title', 'due_on']),
            'files' => $task->files()->with(['attachment', 'adder:id,name'])->get(),
            'uploadLimit' => UploadLimit::label(),
            'extensions' => array_keys(config('starter.uploads.allowed')),
            'timeEntries' => $task->timeEntries()->finished()->with('user:id,name')->orderByDesc('spent_on')->orderByDesc('id')->limit(50)->get(),
            'timeTotal' => (int) $task->timeEntries()->finished()->sum('minutes'),
            'myTimer' => $task->timeEntries()->running()->where('user_id', $request->user()->id)->first(),
            'otherTimer' => TimeEntry::query()->running()->where('user_id', $request->user()->id)->where('workspace_id', $task->workspace_id)->where('task_id', '!=', $task->id)->with('task:id,title')->first(),
            'today' => CarbonImmutable::now($project->timezone)->format('Y-m-d'),
        ]);
    }

    public function update(Request $request, CurrentWorkspace $current, ProjectAccess $access, UpdateTask $update, string $task): Response
    {
        $task = $access->task((int) $task);
        $access->ensureWritable($task->board->project);
        $data = $request->validateWithBag('details', [
            'version' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:20000'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'priority' => ['required', Rule::in(array_keys(Task::PRIORITIES))],
            'assignee_id' => ['nullable', 'integer'],
            'labels' => ['array', 'max:50'],
            'labels.*' => ['integer'],
        ], [], ['body' => 'description', 'due_on' => 'due date', 'assignee_id' => 'assignee']);

        try {
            $update->handle($request->user(), $task, (int) $data['version'], $data);
        } catch (ValidationException $e) {
            throw $e->errorBag('details');
        } catch (StaleBoard $e) {
            return redirect()->route('tasks.show', [$current->workspace->slug, $task->id])
                ->with('conflict', $e->getMessage())->setStatusCode(303);
        }

        return redirect()->route('tasks.show', [$current->workspace->slug, $task->id])->with('status', 'Card saved.')->setStatusCode(303);
    }

    /**
     * The one move endpoint for drag and drop and the keyboard Move menu.
     * Stale input answers 409: JSON for scripts, otherwise the board with a
     * refresh notice and a button that retries the same move.
     */
    public function move(Request $request, CurrentWorkspace $current, ProjectAccess $access, MoveTask $move, string $task): Response
    {
        $task = $access->task((int) $task);
        $access->ensureWritable($task->board->project);
        $data = $request->validate([
            'column_id' => ['required', 'integer'],
            'before_id' => ['nullable', 'integer'],
            'revision' => ['required', 'integer'],
        ]);
        $before = isset($data['before_id']) ? (int) $data['before_id'] : null;

        try {
            $moved = $move->handle($request->user(), $task, (int) $data['column_id'], $before, (int) $data['revision']);
        } catch (StaleBoard $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'revision' => $e->currentRevision], 409);
            }

            return response(view('taskflow.board', BoardController::data($current, $access, $task->board, [
                'conflict' => [
                    'message' => $e->getMessage(),
                    'task' => $task->fresh(),
                    'column_id' => (int) $data['column_id'],
                    'before_id' => $before,
                    'revision' => $e->currentRevision,
                ],
            ])), 409);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }

            return redirect()->route('boards.show', [$current->workspace->slug, $task->board_id])->withErrors($e->errors())->setStatusCode(303);
        }

        if ($request->expectsJson()) {
            return response()->json(['revision' => $moved->board()->value('revision')]);
        }

        return redirect()->to(route('boards.show', [$current->workspace->slug, $task->board_id]).'#task-'.$task->id)
            ->with('status', 'Moved “'.$task->title.'” to '.$moved->column->title.'.')->setStatusCode(303);
    }

    public function archive(Request $request, CurrentWorkspace $current, ProjectAccess $access, ArchiveTask $archive, string $task): RedirectResponse
    {
        $task = $access->task((int) $task);
        $access->ensureWritable($task->board->project);
        $request->boolean('restore') ? $archive->restore($request->user(), $task) : $archive->archive($request->user(), $task);

        return redirect()->route($request->boolean('restore') ? 'tasks.show' : 'boards.show', [$current->workspace->slug, $request->boolean('restore') ? $task->id : $task->board_id])
            ->with('status', $request->boolean('restore') ? 'Card restored to the board.' : 'Card archived. Find it under Archived cards.')->setStatusCode(303);
    }
}
