<x-layouts.app :title="'Archived cards in '.$project->name">
    @include('taskflow.partials.project-nav')
    @if ($tasks->isEmpty())
        <p class="text-zinc-700 dark:text-zinc-300">No archived cards.</p>
    @else
        <ul class="grid gap-3">
            @foreach ($tasks as $task)
                <li class="card flex flex-wrap items-center gap-3 !p-3">
                    <span class="min-w-0 flex-1 break-words"><a class="link" href="{{ route('tasks.show', [$workspace->slug, $task->id]) }}">{{ $task->title }}</a>
                        <span class="block text-sm text-zinc-600 dark:text-zinc-400">Returns to {{ $task->column->title }}</span></span>
                    @if ($writable)
                        <form method="POST" action="{{ route('tasks.archive', [$workspace->slug, $task->id]) }}">
                            @csrf <input type="hidden" name="restore" value="1">
                            <button class="btn-secondary">Restore<span class="sr-only"> {{ $task->title }}</span></button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.app>
