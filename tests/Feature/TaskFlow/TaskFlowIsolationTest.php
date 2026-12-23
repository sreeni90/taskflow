<?php

namespace Tests\Feature\TaskFlow;

use App\Actions\TaskFlow\RepeatTask;
use App\Actions\TaskFlow\TaskFiles;
use App\Actions\TaskFlow\TrackTime;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\ChecklistItem;
use App\Models\TaskEvent;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/** S-T02 and S-T04 for the TaskFlow routes. */
class TaskFlowIsolationTest extends TestCase
{
    use BuildsProjects, RefreshDatabase;

    /** S-T02 */
    public function test_replayed_requests_against_another_workspace_return_404_and_change_nothing(): void
    {
        $mine = $this->project(Workspace::factory()->create(['slug' => 'acme']), name: 'Mine');
        $theirs = $this->project(Workspace::factory()->create(['slug' => 'acme-2']), name: 'Theirs');
        $task = $this->card($theirs, 'Their card');
        $this->actingAs($theirs->workspace->owner)->post(route('tasks.checks.store', [$theirs->workspace->slug, $task->id]), ['label' => 'Check']);
        $check = ChecklistItem::query()->firstOrFail();
        $owner = $theirs->workspace->owner;
        app(RepeatTask::class)->set($owner, $task, ['frequency' => 'weekly', 'every' => 1]);
        $file = app(TaskFiles::class)->add($owner, $task, UploadedFile::fake()->createWithContent('theirs.txt', "their notes\n"));
        $entry = app(TrackTime::class)->log($owner, $task, now()->format('Y-m-d'), 30, null);
        $board = $this->boardOf($theirs);
        $column = $this->col($theirs, 'Doing');
        $me = $mine->workspace->owner;

        $before = [
            'task' => $task->fresh()->only(['title', 'column_id', 'position', 'completed_at', 'archived_at', 'version']),
            'events' => TaskEvent::query()->count(),
            'logs' => ActivityLog::query()->where('workspace_id', $theirs->workspace_id)->count(),
            'revision' => $this->revision($theirs),
            'columns' => $board->columns()->pluck('title')->all(),
            'members' => $theirs->members()->count(),
            'check' => $check->fresh()->checked_at,
            'name' => $theirs->fresh()->name,
            'repeat' => $task->repeat()->first()?->only(['frequency', 'every', 'ends_on']),
            'files' => $task->files()->pluck('id')->all(),
            'time' => $task->timeEntries()->get(['id', 'minutes', 'started_at'])->toArray(),
        ];

        $this->actingAs($me);
        foreach ([$theirs->workspace->slug, $mine->workspace->slug] as $ws) {
            $this->get(route('boards.show', [$ws, $board->id]))->assertNotFound();
            $this->get(route('tasks.show', [$ws, $task->id]))->assertNotFound();
            $this->get(route('projects.settings', [$ws, $theirs->id]))->assertNotFound();
            $this->put(route('tasks.update', [$ws, $task->id]), ['version' => 1, 'title' => 'Hacked', 'priority' => 'urgent'])->assertNotFound();
            $this->patch(route('tasks.move', [$ws, $task->id]), ['column_id' => $column->id, 'revision' => $before['revision']])->assertNotFound();
            $this->post(route('tasks.archive', [$ws, $task->id]))->assertNotFound();
            $this->post(route('tasks.comments.store', [$ws, $task->id]), ['body' => 'Hacked'])->assertNotFound();
            $this->post(route('tasks.checks.store', [$ws, $task->id]), ['label' => 'Hacked'])->assertNotFound();
            $this->patch(route('checks.update', [$ws, $check->id]), ['checked' => 1])->assertNotFound();
            $this->delete(route('checks.destroy', [$ws, $check->id]))->assertNotFound();
            $this->post(route('boards.tasks.store', [$ws, $board->id]), ['column_id' => $column->id, 'title' => 'Hacked'])->assertNotFound();
            $this->post(route('boards.columns.store', [$ws, $board->id]), ['title' => 'Hacked'])->assertNotFound();
            $this->put(route('boards.columns.update', [$ws, $board->id, $column->id]), ['title' => 'Hacked'])->assertNotFound();
            $this->delete(route('boards.columns.destroy', [$ws, $board->id, $column->id]))->assertNotFound();
            $this->put(route('projects.update', [$ws, $theirs->id]), ['name' => 'Hacked'])->assertNotFound();
            $this->post(route('projects.members.store', [$ws, $theirs->id]), ['user_id' => $me->id])->assertNotFound();
            $this->put(route('tasks.repeat.update', [$ws, $task->id]), ['frequency' => 'none'])->assertNotFound();
            $this->post(route('tasks.files.store', [$ws, $task->id]), ['file' => UploadedFile::fake()->createWithContent('x.txt', "hacked notes\n")])->assertNotFound();
            $this->get(route('tasks.files.download', [$ws, $task->id, $file->id]))->assertNotFound();
            $this->delete(route('tasks.files.destroy', [$ws, $task->id, $file->id]))->assertNotFound();
            $this->get(route('files.download', [$ws, $file->attachment_id]))->assertNotFound();
            $this->post(route('tasks.timer.start', [$ws, $task->id]))->assertNotFound();
            $this->delete(route('tasks.timer.stop', [$ws, $task->id]))->assertNotFound();
            $this->post(route('tasks.time.store', [$ws, $task->id]), ['spent_on' => now()->format('Y-m-d'), 'hours' => 1])->assertNotFound();
            $this->delete(route('time.destroy', [$ws, $entry->id]))->assertNotFound();
            $this->get(route('boards.time', [$ws, $board->id]))->assertNotFound();
            $this->get(route('boards.time.export', [$ws, $board->id]))->assertNotFound();
        }

        // My own card cannot be moved onto their board.
        $mineTask = $this->card($mine, 'My card');
        $this->patch(route('tasks.move', [$mine->workspace->slug, $mineTask->id]), ['column_id' => $column->id, 'revision' => $this->revision($mine)])->assertSessionHasErrors('column_id');
        $this->assertSame($this->col($mine, 'To do')->id, $mineTask->fresh()->column_id);

        $this->assertSame($before, [
            'task' => $task->fresh()->only(['title', 'column_id', 'position', 'completed_at', 'archived_at', 'version']),
            'events' => TaskEvent::query()->count() - 1, // the "created" line of my own new card
            'logs' => ActivityLog::query()->where('workspace_id', $theirs->workspace_id)->count(),
            'revision' => $this->revision($theirs),
            'columns' => $board->columns()->pluck('title')->all(),
            'members' => $theirs->members()->count(),
            'check' => $check->fresh()->checked_at,
            'name' => $theirs->fresh()->name,
            'repeat' => $task->repeat()->first()?->only(['frequency', 'every', 'ends_on']),
            'files' => $task->files()->pluck('id')->all(),
            'time' => $task->timeEntries()->get(['id', 'minutes', 'started_at'])->toArray(),
        ]);
    }

    /** S-T04: hidden fields cannot set protected values. */
    public function test_extra_fields_cannot_change_protected_values(): void
    {
        $project = $this->project();
        $other = $this->project($project->workspace, name: 'Other');
        $member = $this->teammate($project);
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;

        $this->actingAs($member)->put(route('tasks.update', [$ws, $task->id]), [
            'version' => 1, 'title' => 'Logo', 'priority' => 'normal',
            'board_id' => $this->boardOf($other)->id, 'column_id' => $this->col($project, 'Done')->id, 'completed_at' => now(),
            'workspace_id' => 999, 'archived_at' => now(), 'reopen_count' => 9, 'created_by' => $member->id, 'position' => 1,
        ])->assertStatus(303);
        $this->post(route('boards.tasks.store', [$ws, $task->board_id]), ['column_id' => $this->col($project, 'To do')->id, 'title' => 'New', 'completed_at' => now(), 'workspace_id' => 999, 'version' => 50]);
        $this->post(route('projects.store', $ws), ['name' => 'Mine', 'timezone' => 'UTC', 'done_column' => 2])->assertForbidden();
        $this->put(route('projects.update', [$ws, $project->id]), ['name' => 'Renamed', 'workspace_id' => 999])->assertForbidden();

        $task->refresh();
        $this->assertSame([$this->boardOf($project)->id, $this->col($project, 'To do')->id, null, null, 0, $project->workspace_id],
            [$task->board_id, $task->column_id, $task->completed_at, $task->archived_at, $task->reopen_count, $task->workspace_id]);
        $new = $this->boardOf($project)->tasks()->where('title', 'New')->firstOrFail();
        $this->assertSame([null, 1, $project->workspace_id], [$new->completed_at, $new->version, $new->workspace_id]);
        $this->assertSame(Role::Member->value, $project->workspace->memberships()->where('user_id', $member->id)->value('role'));
    }
}
