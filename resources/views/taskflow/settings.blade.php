<x-layouts.app :title="'Settings for '.$project->name">
    @include('taskflow.partials.project-nav')

    @unless ($canManage)
        <p class="mb-6 text-zinc-700 dark:text-zinc-300">Only managers on this project can change these settings. You can see who is on the project and how the board is set up.</p>
    @endunless

    <div class="grid gap-6">
        <section class="card" aria-labelledby="general-heading">
            <h2 id="general-heading" class="mb-4 text-lg font-semibold">Project</h2>
            <form method="POST" action="{{ route('projects.update', [$workspace->slug, $project->id]) }}">
                @csrf @method('PUT')
                <fieldset @disabled(! $canManage || $project->isArchived())>
                    <x-field name="name" id="project-name" label="Project name" :value="$project->name" bag="project" required maxlength="120" />
                    <x-timezone-select name="timezone" id="project-timezone" label="Timezone for due dates" :value="$project->timezone" />
                    <div class="mb-4">
                        <label for="done-column" class="block text-sm font-medium">Completion column</label>
                        <select id="done-column" name="done_column_id" class="field-input" aria-describedby="done-column-help">
                            @foreach ($columns as $column)
                                <option value="{{ $column->id }}" @selected($board->isDoneColumn($column))>{{ $column->title }}</option>
                            @endforeach
                        </select>
                        <p id="done-column-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Cards in this column count as completed. Changing it completes the cards already there and reopens the others.</p>
                    </div>
                    @if ($canManage && ! $project->isArchived())<button class="btn-primary">Save project</button>@endif
                </fieldset>
            </form>
        </section>

        <section class="card" id="columns" aria-labelledby="columns-heading">
            <h2 id="columns-heading" class="mb-4 text-lg font-semibold">Columns</h2>
            <ol class="mb-4 grid gap-4">
                @foreach ($columns as $i => $column)
                    @php($bag = 'column'.$column->id)
                    <li class="rounded-md border border-zinc-200 p-3 dark:border-zinc-700">
                        <p class="mb-2 font-medium break-words">{{ $column->title }}
                            <span class="font-normal text-sm text-zinc-600 dark:text-zinc-400">· {{ $column->active_count }} active {{ str('card')->plural($column->active_count) }}@if ($board->isDoneColumn($column)) · completion column @endif</span>
                        </p>
                        @if ($canManage && ! $project->isArchived())
                            <form method="POST" action="{{ route('boards.columns.update', [$workspace->slug, $board->id, $column->id]) }}" class="mb-2">
                                @csrf @method('PUT')
                                <x-field name="title" id="column-title-{{ $column->id }}" label="Rename column" :value="$column->title" :bag="$bag" required maxlength="80" />
                                <button class="btn-secondary">Rename</button>
                            </form>
                            <div class="flex flex-wrap gap-2">
                                @if ($i > 0)
                                    <form method="POST" action="{{ route('boards.columns.update', [$workspace->slug, $board->id, $column->id]) }}">
                                        @csrf @method('PUT')<input type="hidden" name="direction" value="left">
                                        <button class="btn-secondary">Move left<span class="sr-only"> {{ $column->title }}</span></button>
                                    </form>
                                @endif
                                @if ($i < $columns->count() - 1)
                                    <form method="POST" action="{{ route('boards.columns.update', [$workspace->slug, $board->id, $column->id]) }}">
                                        @csrf @method('PUT')<input type="hidden" name="direction" value="right">
                                        <button class="btn-secondary">Move right<span class="sr-only"> {{ $column->title }}</span></button>
                                    </form>
                                @endif
                            </div>
                            @unless ($board->isDoneColumn($column) || $columns->count() <= 1)
                                <form method="POST" action="{{ route('boards.columns.destroy', [$workspace->slug, $board->id, $column->id]) }}" class="mt-3">
                                    @csrf @method('DELETE')
                                    @if ($column->active_count > 0)
                                        <div class="mb-2">
                                            <label for="relocate-{{ $column->id }}" class="block text-sm font-medium">Move its {{ $column->active_count }} {{ str('card')->plural($column->active_count) }} to</label>
                                            <select id="relocate-{{ $column->id }}" name="relocate_to" class="field-input" @if ($errors->getBag($bag)->has('relocate_to')) aria-invalid="true" aria-describedby="relocate-{{ $column->id }}-error" @endif>
                                                <option value="">Choose a column</option>
                                                @foreach ($columns->where('id', '!=', $column->id) as $other)
                                                    <option value="{{ $other->id }}">{{ $other->title }}</option>
                                                @endforeach
                                            </select>
                                            @if ($errors->getBag($bag)->has('relocate_to'))<p id="relocate-{{ $column->id }}-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $errors->getBag($bag)->first('relocate_to') }}</p>@endif
                                        </div>
                                    @endif
                                    @if ($errors->getBag($bag)->has('column'))<p class="mb-2 text-sm text-red-700 dark:text-red-300">{{ $errors->getBag($bag)->first('column') }}</p>@endif
                                    <button class="btn-danger">{{ $column->active_count > 0 ? 'Move cards and remove column' : 'Remove column' }}<span class="sr-only"> {{ $column->title }}</span></button>
                                </form>
                            @endunless
                        @endif
                    </li>
                @endforeach
            </ol>
            @if ($canManage && ! $project->isArchived())
                <form method="POST" action="{{ route('boards.columns.store', [$workspace->slug, $board->id]) }}">
                    @csrf
                    <x-field name="title" id="new-column-title" label="New column" bag="columns" required maxlength="80" />
                    <button class="btn-secondary">Add column</button>
                </form>
            @endif
        </section>

        <section class="card" id="members" aria-labelledby="members-heading">
            <h2 id="members-heading" class="mb-4 text-lg font-semibold">People on this project</h2>
            <ul class="mb-4 grid gap-2">
                @foreach ($members as $member)
                    <li class="flex flex-wrap items-center gap-2">
                        <span class="min-w-0 flex-1 break-words">{{ $member->user->name }} <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $member->user->email }}</span></span>
                        @if ($canManage && ! $project->isArchived() && $members->count() > 1)
                            <form method="POST" action="{{ route('projects.members.destroy', [$workspace->slug, $project->id, $member->user_id]) }}">
                                @csrf @method('DELETE')
                                <button class="btn-secondary">Remove<span class="sr-only"> {{ $member->user->name }}</span></button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($canManage && ! $project->isArchived() && $candidates->isNotEmpty())
                <form method="POST" action="{{ route('projects.members.store', [$workspace->slug, $project->id]) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <div class="min-w-0 flex-1">
                        <label for="add-member" class="block text-sm font-medium">Add a workspace member</label>
                        <select id="add-member" name="user_id" class="field-input">
                            @foreach ($candidates as $person)
                                <option value="{{ $person->id }}">{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="btn-secondary">Add</button>
                </form>
            @endif
            @error('user_id')<p class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
        </section>

        <section class="card" id="labels" aria-labelledby="labels-heading">
            <h2 id="labels-heading" class="mb-4 text-lg font-semibold">Labels</h2>
            @if ($labels->isEmpty())
                <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">No labels yet.</p>
            @else
                <ul class="mb-4 flex flex-wrap gap-2">
                    @foreach ($labels as $label)
                        <li class="flex items-center gap-1 rounded border border-zinc-300 pl-2 dark:border-zinc-600">
                            <span class="break-words">{{ $label->name }}</span>
                            @if ($canManage && ! $project->isArchived())
                                <form method="POST" action="{{ route('projects.labels.destroy', [$workspace->slug, $project->id, $label->id]) }}">
                                    @csrf @method('DELETE')
                                    <button class="min-h-11 px-2 text-sm">Remove<span class="sr-only"> label {{ $label->name }}</span></button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($canManage && ! $project->isArchived())
                <form method="POST" action="{{ route('projects.labels.store', [$workspace->slug, $project->id]) }}">
                    @csrf
                    <x-field name="name" id="new-label" label="New label" bag="labels" required maxlength="40" />
                    <button class="btn-secondary">Add label</button>
                </form>
            @endif
        </section>

        @if ($canManage)
            <section class="card" aria-labelledby="archive-heading">
                <h2 id="archive-heading" class="mb-2 text-lg font-semibold">{{ $project->isArchived() ? 'Restore project' : 'Archive project' }}</h2>
                <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">{{ $project->isArchived() ? 'Restoring makes the board editable again.' : 'Archiving keeps every card but makes the board read-only.' }}</p>
                <form method="POST" action="{{ route('projects.update', [$workspace->slug, $project->id]) }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="archived" value="{{ $project->isArchived() ? 0 : 1 }}">
                    <button class="{{ $project->isArchived() ? 'btn-primary' : 'btn-secondary' }}">{{ $project->isArchived() ? 'Restore project' : 'Archive project' }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
