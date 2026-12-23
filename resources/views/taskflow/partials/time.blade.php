<section class="card" id="time" aria-labelledby="time-heading">
    <h2 id="time-heading" class="mb-2 text-lg font-semibold">Time</h2>
    <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300"><strong data-time-total>{{ \App\Models\TimeEntry::format($timeTotal) }}</strong> logged on this card.
        <a class="link" href="{{ route('boards.time', [$workspace->slug, $board->id]) }}">Project time</a></p>
    @error('time', 'time')<p role="alert" class="mb-4 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror

    @if ($myTimer)
        <div role="status" class="mb-4 rounded-md border border-indigo-300 bg-indigo-50 p-3 text-sm text-indigo-950 dark:border-indigo-700 dark:bg-indigo-950 dark:text-indigo-100" data-timer-running>
            Your timer has run since <time datetime="{{ $myTimer->started_at->toIso8601String() }}">{{ $myTimer->started_at->setTimezone($timezone)->format('j M, H:i') }}</time>.
        </div>
        <form method="POST" action="{{ route('tasks.timer.stop', [$workspace->slug, $task->id]) }}" class="mb-4">
            @csrf @method('DELETE')
            <button class="btn-primary">Stop timer</button>
        </form>
    @elseif ($writable && ! $task->isArchived())
        <form method="POST" action="{{ route('tasks.timer.start', [$workspace->slug, $task->id]) }}" class="mb-4">
            @csrf
            @if ($otherTimer)
                <p class="mb-2 text-sm text-zinc-700 dark:text-zinc-300">Starting here stops your timer on <a class="link" href="{{ route('tasks.show', [$workspace->slug, $otherTimer->task_id]) }}">{{ $otherTimer->task?->title }}</a>.</p>
            @endif
            <button class="btn-secondary">Start timer</button>
        </form>
    @endif

    @if ($writable && ! $task->isArchived())
        <details class="mb-4" @if ($errors->time->any()) open @endif>
            <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-indigo-700 dark:text-indigo-300">Log time by hand</summary>
            <form method="POST" action="{{ route('tasks.time.store', [$workspace->slug, $task->id]) }}" class="mt-2">
                @csrf
                <x-field name="spent_on" type="date" label="Date" bag="time" :value="$today" max="{{ $today }}" required />
                <div class="grid grid-cols-2 gap-3">
                    <x-field name="hours" type="number" label="Hours" bag="time" value="0" min="0" max="24" inputmode="numeric" />
                    <x-field name="minutes" type="number" label="Minutes" bag="time" value="30" min="0" max="59" inputmode="numeric" />
                </div>
                <x-field name="note" label="Note (optional)" bag="time" maxlength="200" />
                <button class="btn-secondary">Log time</button>
            </form>
        </details>
    @endif

    @if ($timeEntries->isNotEmpty())
        <ul class="grid gap-2 text-sm">
            @foreach ($timeEntries as $entry)
                <li class="flex flex-wrap items-center gap-2" data-time-entry>
                    <span class="min-w-0 flex-1 break-words">
                        <strong>{{ \App\Models\TimeEntry::format($entry->minutes) }}</strong> · {{ $entry->user?->name ?? 'Former member' }} · {{ $entry->spent_on->format('j M Y') }}@if ($entry->started_at) · timer @endif
                        @if ($entry->note)<span class="block text-zinc-700 dark:text-zinc-300">{{ $entry->note }}</span>@endif
                    </span>
                    @if ($writable && ((int) $entry->user_id === (int) auth()->id() || $canManage))
                        <form method="POST" action="{{ route('time.destroy', [$workspace->slug, $entry->id]) }}">
                            @csrf @method('DELETE')
                            <button class="btn-secondary">Remove<span class="sr-only"> {{ \App\Models\TimeEntry::format($entry->minutes) }} from {{ $entry->spent_on->format('j M Y') }}</span></button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
