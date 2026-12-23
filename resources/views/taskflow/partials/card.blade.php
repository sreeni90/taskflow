@php
    $overdue = $task->isOverdue($project->timezone);
    $others = $columns->reject(fn ($c) => $c->id === $column->id);
    $moves = [];
    if ($index > 0) {
        $moves[] = ['Move up', $column->id, $list[$index - 1]->id];
    }
    if ($index < $list->count() - 1) {
        $moves[] = ['Move down', $column->id, $list[$index + 2]->id ?? null];
    }
    foreach ($others as $other) {
        $first = $other->activeTasks->first();
        if ($first) {
            $moves[] = ['Move to top of '.$other->title, $other->id, $first->id];
            $moves[] = ['Move to bottom of '.$other->title, $other->id, null];
        } else {
            $moves[] = ['Move to '.$other->title, $other->id, null];
        }
    }
@endphp
<li id="task-{{ $task->id }}" class="card !p-3" data-task-id="{{ $task->id }}" data-move-url="{{ route('tasks.move', [$workspace->slug, $task->id]) }}" @if ($writable) draggable="true" @endif>
    <h3 class="font-medium break-words">
        <a class="link" href="{{ route('tasks.show', [$workspace->slug, $task->id]) }}">{{ $task->title }}</a>
    </h3>
    <ul class="mt-2 flex flex-wrap gap-1 text-xs" aria-label="Card details">
        @if ($task->assignee)<li class="rounded bg-zinc-100 px-2 py-0.5 break-words dark:bg-zinc-700">{{ $task->assignee->name }}</li>@endif
        @if ($task->priority !== 'normal')<li class="rounded px-2 py-0.5 {{ in_array($task->priority, ['high', 'urgent']) ? 'bg-red-100 text-red-900 dark:bg-red-900 dark:text-red-100' : 'bg-zinc-100 dark:bg-zinc-700' }}">{{ \App\Models\Task::PRIORITIES[$task->priority] }} priority</li>@endif
        @if ($task->due_on)<li class="rounded px-2 py-0.5 {{ $overdue ? 'bg-red-100 font-semibold text-red-900 dark:bg-red-900 dark:text-red-100' : 'bg-zinc-100 dark:bg-zinc-700' }}">{{ $overdue ? 'Overdue, was due' : 'Due' }} {{ $task->due_on->format('j M Y') }}</li>@endif
        @if ($task->checklist_count)<li class="rounded bg-zinc-100 px-2 py-0.5 dark:bg-zinc-700">{{ $task->checked_count }} of {{ $task->checklist_count }} checks</li>@endif
        @if ($task->repeat)<li class="rounded bg-zinc-100 px-2 py-0.5 dark:bg-zinc-700" data-repeats><span aria-hidden="true">↻</span> {{ $task->repeat->short() }}</li>@endif
        @if ($task->files_count)<li class="rounded bg-zinc-100 px-2 py-0.5 dark:bg-zinc-700">{{ $task->files_count }} {{ str('file')->plural($task->files_count) }}</li>@endif
        @if ((int) $task->minutes_logged > 0)<li class="rounded bg-zinc-100 px-2 py-0.5 dark:bg-zinc-700">{{ \App\Models\TimeEntry::format((int) $task->minutes_logged) }} logged</li>@endif
        @if ($task->reopen_count > 0 && ! $task->completed_at)<li class="rounded bg-amber-100 px-2 py-0.5 text-amber-950 dark:bg-amber-900 dark:text-amber-100" data-reopened>Reopened</li>@endif
        @foreach ($task->labels as $label)<li class="rounded border border-zinc-300 px-2 py-0.5 break-words dark:border-zinc-600">{{ $label->name }}</li>@endforeach
    </ul>
    @if ($writable && $moves)
        <details class="mt-2">
            <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-indigo-700 dark:text-indigo-300">Move<span class="sr-only"> “{{ $task->title }}”</span></summary>
            <div class="mt-1 grid gap-1">
                @foreach ($moves as [$label, $columnId, $beforeId])
                    <form method="POST" action="{{ route('tasks.move', [$workspace->slug, $task->id]) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="column_id" value="{{ $columnId }}">
                        <input type="hidden" name="before_id" value="{{ $beforeId }}">
                        <input type="hidden" name="revision" value="{{ $board->revision }}">
                        <button class="w-full min-h-11 rounded px-2 py-2 text-left text-sm break-words hover:bg-zinc-100 dark:hover:bg-zinc-700">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        </details>
    @endif
</li>
