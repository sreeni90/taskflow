<?php

namespace App\Http\Controllers\TaskFlow;

use App\Actions\TaskFlow\TrackTime;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\TimeEntry;
use App\Support\Csv;
use App\Support\CurrentWorkspace;
use App\Support\TaskFlow\ProjectAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class TimeController extends Controller
{
    public function start(Request $request, CurrentWorkspace $current, ProjectAccess $access, TrackTime $time, string $task): RedirectResponse
    {
        $task = $access->task((int) $task);
        $access->ensureWritable($task->board->project);
        try {
            [, $stopped] = $time->start($request->user(), $task);
        } catch (ValidationException $e) {
            throw $e->errorBag('time');
        }
        $message = 'Timer started.';
        if ($stopped) {
            $message .= ' Your timer on “'.$stopped->task()->value('title').'” was stopped at '.TimeEntry::format($stopped->minutes).'.';
        }

        return $this->back($current, $task->id, $message);
    }

    public function stop(Request $request, CurrentWorkspace $current, ProjectAccess $access, TrackTime $time, string $task): RedirectResponse
    {
        $task = $access->task((int) $task);
        $entry = $time->stop($request->user(), $task);

        return $this->back($current, $task->id, $entry ? 'Timer stopped: '.TimeEntry::format($entry->minutes).' logged.' : 'No timer was running on this card.');
    }

    public function store(Request $request, CurrentWorkspace $current, ProjectAccess $access, TrackTime $time, string $task): RedirectResponse
    {
        $task = $access->task((int) $task);
        $access->ensureWritable($task->board->project);
        $data = $request->validateWithBag('time', [
            'spent_on' => ['required', 'date_format:Y-m-d'],
            'hours' => ['nullable', 'integer', 'min:0', 'max:24'],
            'minutes' => ['nullable', 'integer', 'min:0', 'max:59'],
            'note' => ['nullable', 'string', 'max:200'],
        ], [], ['spent_on' => 'date', 'hours' => 'hours', 'minutes' => 'minutes']);
        $minutes = (int) ($data['hours'] ?? 0) * 60 + (int) ($data['minutes'] ?? 0);

        try {
            $entry = $time->log($request->user(), $task, $data['spent_on'], $minutes, $data['note'] ?? null);
        } catch (ValidationException $e) {
            throw $e->errorBag('time');
        }

        return $this->back($current, $task->id, 'Logged '.TimeEntry::format($entry->minutes).'.');
    }

    public function destroy(Request $request, CurrentWorkspace $current, ProjectAccess $access, TrackTime $time, string $entry): RedirectResponse
    {
        $record = TimeEntry::query()->where('workspace_id', $current->workspace->getKey())->whereKey((int) $entry)->firstOrFail();
        $task = $access->task((int) $record->task_id);
        $project = $task->board->project;
        $access->ensureWritable($project);
        if ((int) $record->user_id !== (int) $request->user()->getKey() && ! $access->canManage($project)) {
            throw new AccessDeniedHttpException('Only the person who logged this time or a manager on the project can remove it.');
        }
        $time->delete($record);

        return $this->back($current, $task->id, 'Time entry removed.');
    }

    /** Time on one project for a date range (this week by default), by person and by card. */
    public function report(Request $request, CurrentWorkspace $current, ProjectAccess $access, string $board): View
    {
        $board = $access->board((int) $board);
        [$from, $to] = $this->range($request, $board);
        $entries = $this->entries($board, $from, $to)->get();
        $running = TimeEntry::query()->running()->where('project_id', $board->project_id)
            ->with(['user:id,name', 'task:id,title'])->orderBy('started_at')->get();

        return view('taskflow.time', [
            'workspace' => $current->workspace,
            'board' => $board,
            'project' => $board->project,
            'from' => $from,
            'to' => $to,
            'total' => (int) $entries->sum('minutes'),
            'byPerson' => $entries->groupBy(fn ($e) => $e->user?->name ?? 'Former member')->map->sum('minutes')->sortKeys(),
            'byCard' => $entries->groupBy('task_id')->map(fn ($rows) => ['task' => $rows->first()->task, 'minutes' => (int) $rows->sum('minutes')])->sortByDesc('minutes')->values(),
            'entries' => $entries->sortByDesc(fn ($e) => $e->spent_on->format('Y-m-d').sprintf('%012d', $e->id))->take(200)->values(),
            'entryCount' => $entries->count(),
            'running' => $running,
            'prev' => [$from->subWeek()->format('Y-m-d'), $from->subDay()->format('Y-m-d')],
            'next' => [$to->addDay()->format('Y-m-d'), $to->addWeek()->format('Y-m-d')],
        ]);
    }

    public function export(Request $request, ProjectAccess $access, string $board): StreamedResponse
    {
        $board = $access->board((int) $board);
        [$from, $to] = $this->range($request, $board);
        $rows = $this->entries($board, $from, $to)->orderBy('spent_on')->orderBy('id')->lazy()->map(fn (TimeEntry $e) => [
            $e->spent_on->format('Y-m-d'),
            $e->user?->name ?? 'Former member',
            $e->task?->title,
            $e->minutes,
            number_format($e->minutes / 60, 2, '.', ''),
            $e->note,
        ]);
        $name = 'time-'.str($board->project->name)->slug()->limit(40, '').'-'.$from->format('Y-m-d').'-to-'.$to->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows) {
            fpassthru(Csv::toStream(['date', 'person', 'card', 'minutes', 'hours', 'note'], $rows));
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function range(Request $request, Board $board): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $tz = $board->project->timezone;
        $week = CarbonImmutable::now($tz)->startOfWeek(CarbonImmutable::MONDAY);
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'], $tz) : $week;
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'], $tz) : $from->addDays(6);
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > 366) {
            $to = $from->addDays(366);
        }

        return [$from->startOfDay(), $to->startOfDay()];
    }

    private function entries(Board $board, CarbonImmutable $from, CarbonImmutable $to)
    {
        return TimeEntry::query()->finished()->where('project_id', $board->project_id)
            ->whereBetween('spent_on', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->with(['user:id,name', 'task:id,title']);
    }

    private function back(CurrentWorkspace $current, int $taskId, string $message): RedirectResponse
    {
        return redirect()->to(route('tasks.show', [$current->workspace->slug, $taskId]).'#time')->with('status', $message)->setStatusCode(303);
    }
}
