<nav aria-label="Project" class="mb-4 flex flex-wrap gap-2 text-sm">
    <a class="btn-secondary" href="{{ route('boards.show', [$workspace->slug, $board->id]) }}" @if (request()->routeIs('boards.show')) aria-current="page" @endif>Board</a>
    <a class="btn-secondary" href="{{ route('boards.progress', [$workspace->slug, $board->id]) }}" @if (request()->routeIs('boards.progress')) aria-current="page" @endif>Progress</a>
    <a class="btn-secondary" href="{{ route('boards.time', [$workspace->slug, $board->id]) }}" @if (request()->routeIs('boards.time')) aria-current="page" @endif>Time</a>
    <a class="btn-secondary" href="{{ route('boards.archived', [$workspace->slug, $board->id]) }}" @if (request()->routeIs('boards.archived')) aria-current="page" @endif>Archived cards</a>
    <a class="btn-secondary" href="{{ route('projects.settings', [$workspace->slug, $project->id]) }}" @if (request()->routeIs('projects.settings')) aria-current="page" @endif>Project settings</a>
</nav>
@if ($project->isArchived())
    <div role="status" class="mb-4 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
        This project is archived, so its board is read-only. A manager can restore it in the project settings.
    </div>
@endif
