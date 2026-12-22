<?php

namespace App\Actions\TaskFlow;

use App\Models\ChecklistItem;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Support\TaskFlow\TaskHistory;
use Illuminate\Support\Facades\DB;

/**
 * Comments and checklist items. Comments are plain text (escaped when shown).
 * A check is set to an explicit value, never toggled, so a repeated or late
 * request cannot flip it back; setting the value it already has records
 * nothing.
 */
class Discussion
{
    public function comment(User $actor, Task $task, string $body): TaskComment
    {
        return DB::transaction(function () use ($actor, $task, $body) {
            $comment = $task->comments()->create(['author_id' => $actor->getKey(), 'body' => $body]);
            TaskHistory::record($task, $actor, 'commented');

            return $comment;
        });
    }

    public function addCheck(User $actor, Task $task, string $label): ChecklistItem
    {
        return DB::transaction(function () use ($actor, $task, $label) {
            Task::query()->whereKey($task->getKey())->lockForUpdate()->first();
            $position = (int) $task->checklist()->max('position') + 10;
            $item = $task->checklist()->create(['label' => $label, 'position' => $position]);
            TaskHistory::record($task, $actor, 'check_added', ['label' => $label]);

            return $item;
        });
    }

    public function setCheck(User $actor, ChecklistItem $item, bool $checked): bool
    {
        return DB::transaction(function () use ($actor, $item, $checked) {
            $item = ChecklistItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
            if ($item->isChecked() === $checked) {
                return false;
            }
            $item->forceFill([
                'checked_at' => $checked ? now() : null,
                'checked_by' => $checked ? $actor->getKey() : null,
            ])->save();
            TaskHistory::record($item->task, $actor, $checked ? 'checked' : 'unchecked', ['label' => $item->label]);

            return true;
        });
    }

    public function removeCheck(User $actor, ChecklistItem $item): void
    {
        DB::transaction(function () use ($actor, $item) {
            $item = ChecklistItem::query()->whereKey($item->getKey())->lockForUpdate()->first();
            if (! $item) {
                return;
            }
            $item->delete();
            TaskHistory::record($item->task, $actor, 'check_removed', ['label' => $item->label]);
        });
    }
}
