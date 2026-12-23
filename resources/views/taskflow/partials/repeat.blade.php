<section class="card" id="repeat" aria-labelledby="repeat-heading">
    <h2 id="repeat-heading" class="mb-2 text-lg font-semibold">Repeat</h2>
    @if ($repeatedFrom)
        <p class="mb-2 text-sm text-zinc-700 dark:text-zinc-300">Created from <a class="link" href="{{ route('tasks.show', [$workspace->slug, $repeatedFrom->id]) }}">the previous occurrence</a>@if ($repeatedFrom->due_on), which was due {{ $repeatedFrom->due_on->format('j M Y') }}@endif.</p>
    @endif
    <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300" data-repeat-rule>
        @if ($repeat)
            <strong>{{ $repeat->describe() }}.</strong> When this card is completed, the next one appears in the first open column with the same details and an unticked checklist.
        @else
            This card does not repeat.
        @endif
    </p>
    @if ($writable && (! $task->isComplete() || $repeat) && ! $task->isArchived())
        @php
            $repeatErrors = $errors->repeat->any();
            $frequency = $repeatErrors ? old('frequency', $repeat?->frequency ?? 'none') : ($repeat?->frequency ?? 'none');
        @endphp
        <form method="POST" action="{{ route('tasks.repeat.update', [$workspace->slug, $task->id]) }}">
            @csrf @method('PUT')
            <div class="mb-4">
                <label for="field-frequency" class="block text-sm font-medium">Repeats</label>
                <select id="field-frequency" name="frequency" class="field-input" @error('frequency', 'repeat') aria-invalid="true" aria-describedby="field-frequency-error" @enderror>
                    <option value="none" @selected($frequency === 'none')>Does not repeat</option>
                    <option value="daily" @selected($frequency === 'daily')>Daily</option>
                    <option value="weekly" @selected($frequency === 'weekly')>Weekly</option>
                    <option value="monthly" @selected($frequency === 'monthly')>Monthly</option>
                    <option value="yearly" @selected($frequency === 'yearly')>Yearly</option>
                </select>
                @error('frequency', 'repeat')<p id="field-frequency-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
            </div>
            <x-field name="every" type="number" label="Every" bag="repeat" :value="$repeat?->every ?? 1" min="1" max="{{ \App\Models\TaskRepeat::MAX_EVERY }}" inputmode="numeric" help="For example 2 with Weekly means every other week." />
            <x-field name="ends_on" type="date" label="Last date (optional)" bag="repeat" :value="$repeat?->ends_on?->format('Y-m-d')" :help="'No new card is made after this date. The next due date counts from this card\'s due date, or from the day it is completed if it has none.'" />
            <button class="btn-secondary">Save repeat</button>
        </form>
    @endif
</section>
