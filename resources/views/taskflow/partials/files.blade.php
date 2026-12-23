<section class="card" id="files" aria-labelledby="files-heading">
    <h2 id="files-heading" class="mb-4 text-lg font-semibold">Files</h2>
    @if ($files->isEmpty())
        <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">No files on this card.</p>
    @else
        <ul class="mb-4 grid gap-2 text-sm">
            @foreach ($files as $file)
                <li class="flex flex-wrap items-center gap-2" data-file>
                    <span class="min-w-0 flex-1 break-words">
                        <a class="link" href="{{ route('tasks.files.download', [$workspace->slug, $task->id, $file->id]) }}">{{ $file->attachment->original_name }}</a>
                        <span class="block text-xs text-zinc-600 dark:text-zinc-400">{{ number_format($file->attachment->size / 1024, 1) }} KB · {{ $file->adder?->name ?? 'Someone' }} · <time datetime="{{ $file->created_at->toIso8601String() }}">{{ $file->created_at->setTimezone($timezone)->format('j M Y') }}</time></span>
                    </span>
                    @if ($writable && ((int) $file->added_by === (int) auth()->id() || $canManage))
                        <form method="POST" action="{{ route('tasks.files.destroy', [$workspace->slug, $task->id, $file->id]) }}">
                            @csrf @method('DELETE')
                            <button class="btn-secondary">Remove<span class="sr-only"> “{{ $file->attachment->original_name }}”</span></button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    @if ($writable && ! $task->isArchived())
        <form method="POST" action="{{ route('tasks.files.store', [$workspace->slug, $task->id]) }}" enctype="multipart/form-data">
            @csrf
            <div class="mb-4">
                <label for="field-file" class="block text-sm font-medium">Add a file</label>
                <input id="field-file" name="file" type="file" required class="field-input" accept="{{ collect($extensions)->map(fn ($e) => '.'.$e)->implode(',') }}"
                    aria-describedby="field-file-help @error('file', 'file') field-file-error @enderror" @error('file', 'file') aria-invalid="true" @enderror>
                <p id="field-file-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ strtoupper(implode(', ', $extensions)) }}, up to {{ $uploadLimit }}. Only people on this project can open card files.</p>
                @error('file', 'file')<p id="field-file-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
            </div>
            <button class="btn-secondary">Upload</button>
        </form>
    @endif
</section>
