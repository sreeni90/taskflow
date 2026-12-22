<x-layouts.app title="Projects">
    @if ($projects->isEmpty())
        <p class="mb-6 text-zinc-700 dark:text-zinc-300">
            You are not on any project yet.
            @unless ($canCreate) A manager can add you to one. @endunless
        </p>
    @else
        <ul class="mb-8 grid gap-4 sm:grid-cols-2" aria-label="Your projects">
            @foreach ($projects as $project)
                @php($p = $progress[$project->id])
                <li class="card">
                    <h2 class="text-lg font-semibold break-words">
                        <a class="link" href="{{ route('boards.show', [$workspace->slug, $project->board->id]) }}">{{ $project->name }}</a>
                        @if ($project->isArchived())<span class="ml-2 rounded bg-zinc-200 px-2 py-0.5 text-xs font-medium text-zinc-800 dark:bg-zinc-700 dark:text-zinc-100">Archived</span>@endif
                    </h2>
                    @if ($p)
                        <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">{{ $p['open'] }} open · {{ $p['overdue'] }} overdue · {{ $p['completed'] }} completed</p>
                    @endif
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Timezone {{ $project->timezone }}</p>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($canCreate)
        <section class="card max-w-2xl" aria-labelledby="new-project-heading">
            <h2 id="new-project-heading" class="mb-4 text-lg font-semibold">New project</h2>
            <form method="POST" action="{{ route('projects.store', $workspace->slug) }}">
                @csrf
                <x-field name="name" id="new-project-name" label="Project name" bag="newProject" required maxlength="120" />
                <x-timezone-select name="timezone" id="new-project-timezone" label="Timezone for due dates" :value="$workspace->timezone ?? 'UTC'" />
                <fieldset class="mb-4">
                    <legend class="text-sm font-medium">Which starting column marks a card complete?</legend>
                    @foreach (\App\Actions\TaskFlow\CreateProject::DEFAULT_COLUMNS as $i => $title)
                        <label class="mt-2 flex min-h-11 items-center gap-2">
                            <input type="radio" name="done_column" value="{{ $i }}" @checked((int) old('done_column', 2) === $i)> {{ $title }}
                        </label>
                    @endforeach
                </fieldset>
                @if ($people->count() > 1)
                    <fieldset class="mb-4">
                        <legend class="text-sm font-medium">Who else is on this project?</legend>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">You are added automatically. Only project members can open the board.</p>
                        @foreach ($people->where('id', '!=', auth()->id()) as $person)
                            <label class="mt-2 flex min-h-11 items-center gap-2 break-words">
                                <input type="checkbox" name="members[]" value="{{ $person->id }}" @checked(in_array($person->id, old('members', [])))> {{ $person->name }}
                            </label>
                        @endforeach
                    </fieldset>
                @endif
                @error('members', 'newProject')<p class="mb-4 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                <button class="btn-primary">Create project</button>
            </form>
        </section>
    @endif
</x-layouts.app>
