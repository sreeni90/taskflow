<x-layouts.app :title="'Time on '.$project->name">
    @include('taskflow.partials.project-nav')

    <form method="GET" action="{{ route('boards.time', [$workspace->slug, $board->id]) }}" class="card mb-6" aria-label="Date range">
        <div class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            <x-field name="from" type="date" label="From" :value="$from->format('Y-m-d')" />
            <x-field name="to" type="date" label="To" :value="$to->format('Y-m-d')" />
            <div class="mb-4"><button class="btn-secondary">Show</button></div>
        </div>
        <p class="flex flex-wrap gap-2 text-sm">
            <a class="btn-secondary" href="{{ route('boards.time', [$workspace->slug, $board->id, 'from' => $prev[0], 'to' => $prev[1]]) }}">Previous week</a>
            <a class="btn-secondary" href="{{ route('boards.time', [$workspace->slug, $board->id]) }}">This week</a>
            <a class="btn-secondary" href="{{ route('boards.time', [$workspace->slug, $board->id, 'from' => $next[0], 'to' => $next[1]]) }}">Next week</a>
            <a class="btn-secondary" href="{{ route('boards.time.export', [$workspace->slug, $board->id, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}">Download CSV</a>
        </p>
    </form>

    <p class="mb-6 text-sm text-zinc-700 dark:text-zinc-300"><strong data-time-total>{{ \App\Models\TimeEntry::format($total) }}</strong> logged from {{ $from->format('j M Y') }} to {{ $to->format('j M Y') }} ({{ $project->timezone }}). Running timers count once they are stopped.</p>

    @if ($running->isNotEmpty())
        <section class="card mb-6" aria-labelledby="running-heading">
            <h2 id="running-heading" class="mb-3 text-lg font-semibold">Timers running now</h2>
            <ul class="grid gap-1 text-sm">
                @foreach ($running as $entry)
                    <li class="break-words">{{ $entry->user?->name ?? 'Former member' }} on <a class="link" href="{{ route('tasks.show', [$workspace->slug, $entry->task_id]) }}">{{ $entry->task?->title }}</a>, since <time datetime="{{ $entry->started_at->toIso8601String() }}">{{ $entry->started_at->setTimezone($project->timezone)->format('j M, H:i') }}</time></li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="grid gap-6 sm:grid-cols-2">
        <section class="card" aria-labelledby="time-by-person">
            <h2 id="time-by-person" class="mb-3 text-lg font-semibold">By person</h2>
            @if ($byPerson->isEmpty())
                <p class="text-sm text-zinc-600 dark:text-zinc-400">No time logged in this range.</p>
            @else
                <table class="w-full text-sm">
                    <thead><tr><th scope="col" class="py-1 text-left">Person</th><th scope="col" class="py-1 text-right">Time</th></tr></thead>
                    <tbody>
                        @foreach ($byPerson as $name => $minutes)
                            <tr class="border-t border-zinc-200 dark:border-zinc-700"><th scope="row" class="py-2 text-left font-normal break-words">{{ $name }}</th><td class="py-2 pl-3 text-right whitespace-nowrap">{{ \App\Models\TimeEntry::format((int) $minutes) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
        <section class="card" aria-labelledby="time-by-card">
            <h2 id="time-by-card" class="mb-3 text-lg font-semibold">By card</h2>
            @if ($byCard->isEmpty())
                <p class="text-sm text-zinc-600 dark:text-zinc-400">No time logged in this range.</p>
            @else
                <table class="w-full text-sm">
                    <thead><tr><th scope="col" class="py-1 text-left">Card</th><th scope="col" class="py-1 text-right">Time</th></tr></thead>
                    <tbody>
                        @foreach ($byCard as $row)
                            <tr class="border-t border-zinc-200 dark:border-zinc-700"><th scope="row" class="py-2 text-left font-normal break-words"><a class="link" href="{{ route('tasks.show', [$workspace->slug, $row['task']->id]) }}">{{ $row['task']->title }}</a></th><td class="py-2 pl-3 text-right whitespace-nowrap">{{ \App\Models\TimeEntry::format($row['minutes']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>

    @if ($entries->isNotEmpty())
        <section class="card mt-6" aria-labelledby="time-entries">
            <h2 id="time-entries" class="mb-3 text-lg font-semibold">Entries</h2>
            <ul class="grid gap-2 text-sm">
                @foreach ($entries as $entry)
                    <li class="break-words border-t border-zinc-200 pt-2 first:border-0 first:pt-0 dark:border-zinc-700">
                        <strong>{{ \App\Models\TimeEntry::format($entry->minutes) }}</strong> · {{ $entry->spent_on->format('j M Y') }} · {{ $entry->user?->name ?? 'Former member' }} · <a class="link" href="{{ route('tasks.show', [$workspace->slug, $entry->task_id]) }}">{{ $entry->task?->title }}</a>
                        @if ($entry->note)<span class="block text-zinc-700 dark:text-zinc-300">{{ $entry->note }}</span>@endif
                    </li>
                @endforeach
            </ul>
            @if ($entryCount > $entries->count())
                <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">Showing the latest {{ $entries->count() }} of {{ $entryCount }} entries. The CSV has all of them.</p>
            @endif
        </section>
    @endif
</x-layouts.app>
