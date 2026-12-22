<x-layouts.app :title="'Progress of '.$project->name">
    @include('taskflow.partials.project-nav')
    @include('taskflow.partials.summary')
    <p class="mb-6 text-sm text-zinc-700 dark:text-zinc-300">Archived cards are left out. A reopened card counts as open. Overdue means open with a due date before today ({{ $today }}) in {{ $project->timezone }}. {{ $completedThisWeek }} {{ str('card')->plural($completedThisWeek) }} reached the completion column in the last seven days.</p>

    <div class="grid gap-6 sm:grid-cols-2">
        <section class="card" aria-labelledby="by-column">
            <h2 id="by-column" class="mb-3 text-lg font-semibold">By column</h2>
            <table class="w-full text-sm">
                <thead><tr><th scope="col" class="py-1 text-left">Column</th><th scope="col" class="py-1 text-right">Cards</th></tr></thead>
                <tbody>
                    @foreach ($columns as $column)
                        <tr class="border-t border-zinc-200 dark:border-zinc-700"><th scope="row" class="py-2 text-left font-normal break-words">{{ $column->title }}@if ($board->isDoneColumn($column)) (completion)@endif</th><td class="py-2 text-right">{{ $column->active_count }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </section>
        <section class="card" aria-labelledby="by-person">
            <h2 id="by-person" class="mb-3 text-lg font-semibold">Open cards by assignee</h2>
            @if ($byAssignee->isEmpty())
                <p class="text-sm text-zinc-600 dark:text-zinc-400">No open cards.</p>
            @else
                <table class="w-full text-sm">
                    <thead><tr><th scope="col" class="py-1 text-left">Person</th><th scope="col" class="py-1 text-right">Open</th><th scope="col" class="py-1 text-right">Overdue</th></tr></thead>
                    <tbody>
                        @foreach ($byAssignee as $name => $row)
                            <tr class="border-t border-zinc-200 dark:border-zinc-700"><th scope="row" class="py-2 text-left font-normal break-words">{{ $name }}</th><td class="py-2 text-right">{{ $row['open'] }}</td><td class="py-2 text-right">{{ $row['overdue'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-layouts.app>
