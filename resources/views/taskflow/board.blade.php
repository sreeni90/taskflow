<x-layouts.app :title="$project->name">
    @include('taskflow.partials.project-nav')

    @if ($conflict)
        <div role="alert" class="mb-4 rounded-md border border-amber-400 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-600 dark:bg-amber-950 dark:text-amber-100" id="conflict">
            <p class="font-semibold">{{ $conflict['message'] }}</p>
            <p class="mt-1">The board below shows the latest order. Check it, then try again.</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <form method="POST" action="{{ route('tasks.move', [$workspace->slug, $conflict['task']->id]) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="column_id" value="{{ $conflict['column_id'] }}">
                    <input type="hidden" name="before_id" value="{{ $conflict['before_id'] }}">
                    <input type="hidden" name="revision" value="{{ $conflict['revision'] }}">
                    <button class="btn-primary">Try the move again</button>
                </form>
                <a class="btn-secondary" href="{{ route('boards.show', [$workspace->slug, $board->id]) }}">Refresh board</a>
            </div>
        </div>
    @endif

    <div id="board-changed" role="status" hidden class="mb-4 rounded-md border border-indigo-300 bg-indigo-50 p-3 text-sm text-indigo-950 dark:border-indigo-700 dark:bg-indigo-950 dark:text-indigo-100">
        Someone changed this board. <a class="link" href="{{ route('boards.show', [$workspace->slug, $board->id]) }}">Refresh to see the latest</a>.
    </div>

    @include('taskflow.partials.summary')

    @if ($writable)
        <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400" id="move-help">Drag a card onto a column, or open a card's Move menu to move it with the keyboard.</p>
        {{-- Drag and drop fills and sends this form: the same move action as the Move menu. --}}
        <form method="POST" id="drag-move-form" hidden>
            @csrf @method('PATCH')
            <input type="hidden" name="column_id">
            <input type="hidden" name="before_id">
            <input type="hidden" name="revision" value="{{ $board->revision }}">
        </form>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" id="board"
        data-revision="{{ $board->revision }}"
        data-revision-url="{{ route('boards.revision', [$workspace->slug, $board->id]) }}"
        data-poll-seconds="{{ $pollSeconds }}"
        @if ($writable) data-draggable="1" @endif>
        @foreach ($columns as $column)
            @php($isDone = $board->isDoneColumn($column))
            <section class="rounded-lg border border-zinc-200 bg-zinc-100 p-3 dark:border-zinc-700 dark:bg-zinc-800/60" aria-labelledby="column-{{ $column->id }}-title" data-column-id="{{ $column->id }}">
                <h2 id="column-{{ $column->id }}-title" class="mb-3 flex flex-wrap items-baseline gap-2 font-semibold break-words">
                    <span>{{ $column->title }}</span>
                    <span class="text-sm font-normal text-zinc-600 dark:text-zinc-400">{{ $column->activeTasks->count() }} {{ str('card')->plural($column->activeTasks->count()) }}</span>
                    @if ($isDone)<span class="rounded bg-green-100 px-2 py-0.5 text-xs font-medium text-green-900 dark:bg-green-900 dark:text-green-100">Completion column</span>@endif
                </h2>
                <ol class="drop-target grid min-h-16 gap-3 rounded-md" data-column-id="{{ $column->id }}" aria-label="Cards in {{ $column->title }}">
                    @foreach ($column->activeTasks as $i => $task)
                        @include('taskflow.partials.card', ['list' => $column->activeTasks, 'index' => $i])
                    @endforeach
                </ol>
                @if ($writable)
                    <form method="POST" action="{{ route('boards.tasks.store', [$workspace->slug, $board->id]) }}" class="mt-3">
                        @csrf
                        <input type="hidden" name="column_id" value="{{ $column->id }}">
                        <label for="new-card-{{ $column->id }}" class="block text-sm font-medium">New card in {{ $column->title }}</label>
                        <div class="flex gap-2">
                            <input id="new-card-{{ $column->id }}" name="title" class="field-input" maxlength="200" required
                                @if ($errors->newTask->has('title') && (int) old('column_id') === $column->id) aria-invalid="true" aria-describedby="new-card-{{ $column->id }}-error" value="{{ old('title') }}" @endif>
                            <button class="btn-secondary mt-1">Add</button>
                        </div>
                        @if ((int) old('column_id') === $column->id)
                            @error('title', 'newTask')<p id="new-card-{{ $column->id }}-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                        @endif
                    </form>
                @endif
            </section>
        @endforeach
    </div>
</x-layouts.app>
