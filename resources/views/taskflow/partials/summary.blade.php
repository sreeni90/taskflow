<dl class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4" aria-label="Progress">
    <div class="card !p-3"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Open</dt><dd class="text-2xl font-semibold" data-total="open">{{ $progress['open'] }}</dd></div>
    <div class="card !p-3"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Overdue</dt><dd class="text-2xl font-semibold" data-total="overdue">{{ $progress['overdue'] }}</dd></div>
    <div class="card !p-3"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Completed</dt><dd class="text-2xl font-semibold" data-total="completed">{{ $progress['completed'] }}</dd></div>
    <div class="card !p-3"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Reopened</dt><dd class="text-2xl font-semibold" data-total="reopened">{{ $progress['reopened'] }}</dd></div>
</dl>
