<?php

namespace App\Http\Controllers\TaskFlow;

use App\Actions\TaskFlow\Discussion;
use App\Http\Controllers\Controller;
use App\Models\ChecklistItem;
use App\Support\CurrentWorkspace;
use App\Support\TaskFlow\ProjectAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DiscussionController extends Controller
{
    public function comment(Request $request, CurrentWorkspace $current, ProjectAccess $access, Discussion $discussion, string $task): RedirectResponse
    {
        $task = $access->task((int) $task);
        $access->ensureWritable($task->board->project);
        $data = $request->validateWithBag('comment', ['body' => ['required', 'string', 'max:5000']], [], ['body' => 'comment']);
        $discussion->comment($request->user(), $task, trim($data['body']));

        return $this->back($current, $task->id, 'Comment added.', '#history');
    }

    public function addCheck(Request $request, CurrentWorkspace $current, ProjectAccess $access, Discussion $discussion, string $task): RedirectResponse
    {
        $task = $access->task((int) $task);
        $access->ensureWritable($task->board->project);
        $data = $request->validateWithBag('check', ['label' => ['required', 'string', 'max:200']], [], ['label' => 'check']);
        $discussion->addCheck($request->user(), $task, trim($data['label']));

        return $this->back($current, $task->id, 'Check added.', '#checklist');
    }

    /** Sets an explicit value. Repeating the same request changes nothing. */
    public function setCheck(Request $request, CurrentWorkspace $current, ProjectAccess $access, Discussion $discussion, string $check): RedirectResponse
    {
        $item = $this->item($access, $check);
        $access->ensureWritable($item->task->board->project);
        $data = $request->validate(['checked' => ['required', 'boolean']]);
        $changed = $discussion->setCheck($request->user(), $item, (bool) $data['checked']);

        return $this->back($current, $item->task_id, $changed ? ($data['checked'] ? 'Ticked.' : 'Unticked.') : 'Already up to date.', '#checklist');
    }

    public function removeCheck(Request $request, CurrentWorkspace $current, ProjectAccess $access, Discussion $discussion, string $check): RedirectResponse
    {
        $item = $this->item($access, $check);
        $access->ensureWritable($item->task->board->project);
        $discussion->removeCheck($request->user(), $item);

        return $this->back($current, $item->task_id, 'Check removed.', '#checklist');
    }

    /** A checklist item is reached through its card, so the project rules apply. */
    private function item(ProjectAccess $access, string $id): ChecklistItem
    {
        $item = ChecklistItem::query()->whereKey((int) $id)->first() ?? throw new NotFoundHttpException;
        $access->task((int) $item->task_id);

        return $item;
    }

    private function back(CurrentWorkspace $current, int $taskId, string $message, string $anchor): RedirectResponse
    {
        return redirect()->to(route('tasks.show', [$current->workspace->slug, $taskId]).$anchor)->with('status', $message)->setStatusCode(303);
    }
}
