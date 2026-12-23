<?php

namespace App\Actions\TaskFlow;

use App\Actions\Files\StoreAttachment;
use App\Models\Task;
use App\Models\TaskFile;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\TaskFlow\TaskHistory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Files on a card. Uploads go through the starter's StoreAttachment, so they
 * get the same type check (by content, not by name), the executable-content
 * check, a random private name and no public URL. The link to the card keeps
 * the file off the workspace Files page: it opens only through the card, for
 * people on the project.
 */
class TaskFiles
{
    public const MAX_PER_CARD = 20;

    public function __construct(private StoreAttachment $store) {}

    public function add(User $actor, Task $task, UploadedFile $upload): TaskFile
    {
        $task->loadMissing('board.project.workspace');
        if ($task->isArchived()) {
            throw ValidationException::withMessages(['file' => 'Restore this card before adding files.']);
        }
        if ($task->files()->count() >= self::MAX_PER_CARD) {
            throw ValidationException::withMessages(['file' => 'A card holds up to '.self::MAX_PER_CARD.' files. Remove one first.']);
        }

        $attachment = $this->store->handle($actor, $task->board->project->workspace, $upload);

        try {
            return DB::transaction(function () use ($actor, $task, $attachment) {
                Task::query()->whereKey($task->getKey())->lockForUpdate()->firstOrFail();
                if ($task->files()->count() >= self::MAX_PER_CARD) {
                    throw ValidationException::withMessages(['file' => 'A card holds up to '.self::MAX_PER_CARD.' files. Remove one first.']);
                }
                $file = $task->files()->create(['attachment_id' => $attachment->getKey(), 'added_by' => $actor->getKey()]);
                TaskHistory::record($task, $actor, 'file_added', ['file' => $attachment->original_name]);

                return $file;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($attachment->disk_path);
            $attachment->delete();
            throw $e;
        }
    }

    public function remove(User $actor, TaskFile $file): void
    {
        $file->loadMissing('attachment', 'task.board.project.workspace');
        $attachment = $file->attachment;
        $path = $attachment->disk_path;
        $name = $attachment->original_name;

        DB::transaction(function () use ($actor, $file, $attachment, $name) {
            $file->delete();
            $attachment->delete();
            TaskHistory::record($file->task, $actor, 'file_removed', ['file' => $name]);
            ActivityLogger::record($file->task->board->project->workspace, $actor, 'file.deleted', null, ['name' => $name]);
        });

        Storage::disk('local')->delete($path);
    }
}
