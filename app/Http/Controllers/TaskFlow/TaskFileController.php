<?php

namespace App\Http\Controllers\TaskFlow;

use App\Actions\TaskFlow\TaskFiles;
use App\Http\Controllers\Controller;
use App\Models\TaskFile;
use App\Support\CurrentWorkspace;
use App\Support\TaskFlow\ProjectAccess;
use App\Support\TaskFlow\UploadLimit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Files on a card. Every request goes through the card, so project access is
 * checked each time; there is no other way to reach a card file.
 */
class TaskFileController extends Controller
{
    public function store(Request $request, CurrentWorkspace $current, ProjectAccess $access, TaskFiles $files, string $task): RedirectResponse
    {
        $task = $access->task((int) $task);
        $access->ensureWritable($task->board->project);
        $request->validateWithBag('file', [
            'file' => ['required', 'file', 'max:'.UploadLimit::kilobytes(), 'extensions:'.implode(',', array_keys(config('starter.uploads.allowed')))],
        ], [
            'file.max' => 'Choose a file of '.UploadLimit::label().' or less.',
            'file.uploaded' => 'The file did not arrive. It may be larger than this server accepts ('.UploadLimit::label().').',
        ]);

        try {
            $added = $files->add($request->user(), $task, $request->file('file'));
        } catch (ValidationException $e) {
            throw $e->errorBag('file');
        }

        return redirect()->to(route('tasks.show', [$current->workspace->slug, $task->id]).'#files')
            ->with('status', 'Added “'.$added->attachment->original_name.'”.')->setStatusCode(303);
    }

    public function download(ProjectAccess $access, string $task, string $file): StreamedResponse
    {
        $task = $access->task((int) $task);
        $record = $this->fileOf($task, $file);
        $attachment = $record->attachment;
        abort_unless($attachment->state === 'clean' && Storage::disk('local')->exists($attachment->disk_path), 404);

        return Storage::disk('local')->download($attachment->disk_path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function destroy(Request $request, CurrentWorkspace $current, ProjectAccess $access, TaskFiles $files, string $task, string $file): RedirectResponse
    {
        $task = $access->task((int) $task);
        $project = $task->board->project;
        $access->ensureWritable($project);
        $record = $this->fileOf($task, $file);
        if ((int) $record->added_by !== (int) $request->user()->getKey() && ! $access->canManage($project)) {
            throw new AccessDeniedHttpException('Only the person who added this file or a manager on the project can remove it.');
        }
        $name = $record->attachment->original_name;
        $files->remove($request->user(), $record);

        return redirect()->to(route('tasks.show', [$current->workspace->slug, $task->id]).'#files')
            ->with('status', 'Removed “'.$name.'”.')->setStatusCode(303);
    }

    private function fileOf($task, string $file): TaskFile
    {
        return $task->files()->whereKey((int) $file)->with('attachment')->firstOrFail();
    }
}
