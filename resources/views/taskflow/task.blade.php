<x-layouts.app :title="$task->title">
    <p class="mb-4 text-sm">
        <a class="link" href="{{ route('boards.show', [$workspace->slug, $board->id]) }}#task-{{ $task->id }}">Back to {{ $project->name }}</a>
    </p>

    @if (session('conflict'))
        <div role="alert" class="mb-4 rounded-md border border-amber-400 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-600 dark:bg-amber-950 dark:text-amber-100">
            <p class="font-semibold">{{ session('conflict') }}</p>
            <p class="mt-1">The form now shows the latest saved version. Make your change again if it is still needed.</p>
        </div>
    @endif

    <dl class="mb-6 flex flex-wrap gap-x-6 gap-y-1 text-sm text-zinc-700 dark:text-zinc-300">
        <div><dt class="inline font-medium">Column:</dt> <dd class="inline">{{ $column->title }}</dd></div>
        <div><dt class="inline font-medium">Status:</dt> <dd class="inline">
            @if ($task->isArchived()) Archived @elseif ($task->isComplete()) Completed {{ $task->completed_at->setTimezone($timezone)->format('j M Y, H:i') }} @else Open @endif
        </dd></div>
        @if ($task->isOverdue($project->timezone))<div><dd class="font-semibold text-red-700 dark:text-red-300">Overdue</dd></div>@endif
    </dl>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="grid content-start gap-6">
        <section class="card" aria-labelledby="details-heading">
            <h2 id="details-heading" class="mb-4 text-lg font-semibold">Details</h2>
            <form method="POST" action="{{ route('tasks.update', [$workspace->slug, $task->id]) }}">
                @csrf @method('PUT')
                                <input type="hidden" name="version" value="{{ $task->version }}">
                <fieldset @disabled(! $writable)>
                    <x-field name="title" label="Title" :value="$task->title" bag="details" required maxlength="200" />
                    <div class="mb-4">
                        <label for="field-body" class="block text-sm font-medium">Description</label>
                        <textarea id="field-body" name="body" rows="5" class="field-input" maxlength="20000">{{ $errors->details->any() ? old('body', $task->body) : $task->body }}</textarea>
                    </div>
                    <x-field name="due_on" type="date" label="Due date" :value="$task->due_on?->format('Y-m-d')" bag="details" :help="'Dates follow the project timezone, '.$project->timezone.'.'" />
                    <div class="mb-4">
                        <label for="field-priority" class="block text-sm font-medium">Priority</label>
                        <select id="field-priority" name="priority" class="field-input">
                            @foreach (\App\Models\Task::PRIORITIES as $value => $label)
                                <option value="{{ $value }}" @selected(($errors->details->any() ? old('priority', $task->priority) : $task->priority) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="field-assignee_id" class="block text-sm font-medium">Assignee</label>
                        <select id="field-assignee_id" name="assignee_id" class="field-input" @error('assignee_id', 'details') aria-invalid="true" aria-describedby="field-assignee_id-error" @enderror>
                            <option value="">Nobody</option>
                            @foreach ($assignees as $person)
                                <option value="{{ $person->id }}" @selected((int) ($errors->details->any() ? old('assignee_id', $task->assignee_id) : $task->assignee_id) === $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                        @error('assignee_id', 'details')<p id="field-assignee_id-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </div>
                    <fieldset class="mb-4">
                        <legend class="text-sm font-medium">Labels</legend>
                        @forelse ($labels as $label)
                            <label class="mt-1 flex min-h-11 items-center gap-2 break-words">
                                <input type="checkbox" name="labels[]" value="{{ $label->id }}" @checked(in_array($label->id, $errors->details->any() ? old('labels', []) : $taskLabels))> {{ $label->name }}
                            </label>
                        @empty
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">This project has no labels yet. Managers add them in the project settings.</p>
                        @endforelse
                    </fieldset>
                    @if ($writable)<button class="btn-primary">Save card</button>@endif
                </fieldset>
            </form>
        </section>

        @include('taskflow.partials.repeat')
        @include('taskflow.partials.files')
        </div>

        <div class="grid content-start gap-6">
            @include('taskflow.partials.time')

            <section class="card" id="checklist" aria-labelledby="checklist-heading">
                <h2 id="checklist-heading" class="mb-4 text-lg font-semibold">Checklist</h2>
                @if ($checklist->isEmpty())
                    <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">No checks yet.</p>
                @else
                    <ol class="mb-4 grid gap-2">
                        @foreach ($checklist as $item)
                            <li class="flex flex-wrap items-center gap-2">
                                <span class="min-w-0 flex-1 break-words {{ $item->isChecked() ? 'line-through text-zinc-600 dark:text-zinc-400' : '' }}">
                                    <span class="sr-only">{{ $item->isChecked() ? 'Done:' : 'To do:' }}</span> {{ $item->label }}
                                </span>
                                @if ($writable)
                                    <form method="POST" action="{{ route('checks.update', [$workspace->slug, $item->id]) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="checked" value="{{ $item->isChecked() ? 0 : 1 }}">
                                        <button class="btn-secondary">{{ $item->isChecked() ? 'Untick' : 'Tick' }}<span class="sr-only"> “{{ $item->label }}”</span></button>
                                    </form>
                                    <form method="POST" action="{{ route('checks.destroy', [$workspace->slug, $item->id]) }}">
                                        @csrf @method('DELETE')
                                        <button class="btn-secondary">Remove<span class="sr-only"> “{{ $item->label }}”</span></button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
                @if ($writable)
                    <form method="POST" action="{{ route('tasks.checks.store', [$workspace->slug, $task->id]) }}">
                        @csrf
                        <x-field name="label" id="new-check" label="New check" bag="check" required maxlength="200" />
                        <button class="btn-secondary">Add check</button>
                    </form>
                @endif
            </section>

            <section class="card" id="history" aria-labelledby="history-heading">
                <h2 id="history-heading" class="mb-4 text-lg font-semibold">Discussion and history</h2>
                <ol class="mb-4 grid gap-3 text-sm">
                    @foreach ($timeline as $row)
                        <li class="{{ $row['comment'] !== null ? 'rounded-md border border-zinc-200 p-3 dark:border-zinc-700' : 'text-zinc-700 dark:text-zinc-300' }}" data-history="{{ $row['event'] }}">
                            <p class="break-words"><strong>{{ $row['actor'] ?? 'Someone' }}</strong>
                                @if ($row['comment'] === null) {{ $row['text'] }} @else wrote @endif
                                · <time datetime="{{ $row['at']->toIso8601String() }}">{{ $row['at']->setTimezone($timezone)->format('j M Y, H:i') }}</time>
                            </p>
                            @if ($row['comment'] !== null)<p class="mt-1 whitespace-pre-line break-words">{{ $row['comment'] }}</p>@endif
                        </li>
                    @endforeach
                </ol>
                <p class="mb-4 text-xs text-zinc-600 dark:text-zinc-400">Times are shown in {{ $timezone }}.</p>
                @if ($writable)
                    <form method="POST" action="{{ route('tasks.comments.store', [$workspace->slug, $task->id]) }}">
                        @csrf
                        <div class="mb-4">
                            <label for="field-comment" class="block text-sm font-medium">Comment</label>
                            <textarea id="field-comment" name="body" rows="3" class="field-input" maxlength="5000" required @error('body', 'comment') aria-invalid="true" aria-describedby="field-comment-error" @enderror>{{ $errors->comment->any() ? old('body') : '' }}</textarea>
                            @error('body', 'comment')<p id="field-comment-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                        </div>
                        <button class="btn-secondary">Add comment</button>
                    </form>
                @endif
            </section>

            @if ($writable)
                <form method="POST" action="{{ route('tasks.archive', [$workspace->slug, $task->id]) }}">
                    @csrf
                    @if ($task->isArchived())
                        <input type="hidden" name="restore" value="1">
                        <button class="btn-primary">Restore to the board</button>
                    @else
                        <button class="btn-secondary">Archive card</button>
                    @endif
                </form>
            @endif
        </div>
    </div>
</x-layouts.app>
