<?php

namespace Tests\Feature\TaskFlow;

use App\Actions\TaskFlow\MoveTask;
use App\Models\ActivityLog;
use App\Models\Task;
use App\Models\TaskEvent;
use App\Support\TaskFlow\StaleBoard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/** A06-03: drag and keyboard use one atomic move action. A06-T01, A06-T02, A06-T03, A06-T06. */
class MoveTest extends TestCase
{
    use BuildsProjects, RefreshDatabase;

    public function test_moving_within_a_column_renumbers_in_steps_of_ten_and_records_one_line(): void
    {
        $project = $this->project();
        [$a, $b, $c] = [$this->card($project, 'A'), $this->card($project, 'B'), $this->card($project, 'C')];
        $revision = $this->revision($project);
        $ws = $project->workspace->slug;

        $this->actingAs($project->workspace->owner)
            ->patch(route('tasks.move', [$ws, $c->id]), ['column_id' => $c->column_id, 'before_id' => $a->id, 'revision' => $revision])
            ->assertStatus(303);

        $this->assertSame(['C', 'A', 'B'], $this->order($project, 'To do'));
        $this->assertSame([10, 20, 30], $this->col($project, 'To do')->activeTasks()->pluck('position')->all());
        $this->assertSame($revision + 1, $this->revision($project));
        $this->assertSame(1, TaskEvent::query()->where('task_id', $c->id)->where('event', 'reordered')->count());
    }

    public function test_moving_into_the_completion_column_sets_completed_at_and_moving_out_clears_it(): void
    {
        $project = $this->project();
        $task = $this->card($project, 'Logo');
        $this->card($project, 'Other', 'Done');
        $ws = $project->workspace->slug;
        $this->actingAs($project->workspace->owner);

        $this->patch(route('tasks.move', [$ws, $task->id]), ['column_id' => $this->col($project, 'Done')->id, 'revision' => $this->revision($project)]);
        $task->refresh();
        $this->assertNotNull($task->completed_at);
        $this->assertSame(['Other', 'Logo'], $this->order($project, 'Done'));
        $this->assertSame([], $this->order($project, 'To do'));

        // A06-T03: reopen.
        $openBefore = $this->get(route('boards.show', [$ws, $task->board_id]))->viewData('progress')['open'];
        $this->patch(route('tasks.move', [$ws, $task->id]), ['column_id' => $this->col($project, 'Doing')->id, 'revision' => $this->revision($project)]);
        $task->refresh();
        $this->assertNull($task->completed_at);
        $this->assertSame(1, $task->reopen_count);
        $progress = $this->get(route('boards.show', [$ws, $task->board_id]))->viewData('progress');
        $this->assertSame($openBefore + 1, $progress['open']);
        $this->assertSame(1, $progress['reopened']);
        $this->assertSame(['moved', 'completed', 'moved', 'reopened'], TaskEvent::query()->where('task_id', $task->id)->whereNot('event', 'created')->pluck('event')->all());
    }

    /** A06-T01: two moves from the same starting revision. */
    public function test_a_second_move_from_the_same_revision_is_refused_with_409_and_a_retry(): void
    {
        $project = $this->project();
        [$a, $b] = [$this->card($project, 'A'), $this->card($project, 'B')];
        $start = $this->revision($project);
        $ws = $project->workspace->slug;
        $teammate = $this->teammate($project);

        $this->actingAs($project->workspace->owner)
            ->patch(route('tasks.move', [$ws, $a->id]), ['column_id' => $this->col($project, 'Doing')->id, 'revision' => $start])
            ->assertStatus(303);

        $events = TaskEvent::query()->count();
        $response = $this->actingAs($teammate)
            ->patch(route('tasks.move', [$ws, $b->id]), ['column_id' => $this->col($project, 'Done')->id, 'revision' => $start]);
        $response->assertStatus(409)->assertSee('Someone else changed this board')->assertSee('Try the move again')->assertSee('Refresh board');

        $this->patchJson(route('tasks.move', [$ws, $b->id]), ['column_id' => $this->col($project, 'Done')->id, 'revision' => $start])
            ->assertStatus(409)->assertJson(['revision' => $start + 1]);

        $this->assertSame(['B'], $this->order($project, 'To do'));
        $this->assertNull($b->fresh()->completed_at);
        $this->assertSame($events, TaskEvent::query()->count());
        $this->assertSame($start + 1, $this->revision($project));

        // The retry button carries the current revision and succeeds.
        $this->patch(route('tasks.move', [$ws, $b->id]), ['column_id' => $this->col($project, 'Done')->id, 'revision' => $start + 1])->assertStatus(303);
        $this->assertSame(['B'], $this->order($project, 'Done'));
    }

    /** A06-T02: a target column from another project. */
    public function test_a_target_column_from_another_project_moves_nothing_and_writes_no_activity(): void
    {
        $project = $this->project();
        $other = $this->project($project->workspace, name: 'Other project');
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;
        $before = [
            'task' => $task->fresh()->only(['column_id', 'position', 'board_id', 'completed_at']),
            'events' => TaskEvent::query()->count(),
            'logs' => ActivityLog::query()->count(),
            'revisions' => [$this->revision($project), $this->revision($other)],
        ];

        $this->actingAs($project->workspace->owner)
            ->patch(route('tasks.move', [$ws, $task->id]), ['column_id' => $this->col($other, 'Done')->id, 'revision' => $this->revision($project)])
            ->assertStatus(303)->assertSessionHasErrors('column_id');
        $this->patchJson(route('tasks.move', [$ws, $task->id]), ['column_id' => $this->col($other, 'Done')->id, 'revision' => $this->revision($project)])
            ->assertStatus(422);

        $this->assertSame($before, [
            'task' => $task->fresh()->only(['column_id', 'position', 'board_id', 'completed_at']),
            'events' => TaskEvent::query()->count(),
            'logs' => ActivityLog::query()->count(),
            'revisions' => [$this->revision($project), $this->revision($other)],
        ]);
    }

    public function test_the_card_to_place_before_must_be_in_the_target_column(): void
    {
        $project = $this->project();
        $a = $this->card($project, 'A');
        $b = $this->card($project, 'B', 'Doing');

        $this->expectException(ValidationException::class);
        app(MoveTask::class)->handle($project->workspace->owner, $a, $this->col($project, 'Done')->id, $b->id, $this->revision($project));
    }

    public function test_a_move_to_the_same_place_changes_nothing(): void
    {
        $project = $this->project();
        $a = $this->card($project, 'A');
        $this->card($project, 'B');
        $revision = $this->revision($project);

        app(MoveTask::class)->handle($project->workspace->owner, $a, $a->column_id, Task::query()->where('title', 'B')->value('id'), $revision);
        $this->assertSame($revision, $this->revision($project));
        $this->assertSame(0, TaskEvent::query()->whereIn('event', ['moved', 'reordered'])->count());
    }

    public function test_a_stale_revision_throws_inside_the_action_before_any_write(): void
    {
        $project = $this->project();
        $a = $this->card($project, 'A');

        $this->expectException(StaleBoard::class);
        app(MoveTask::class)->handle($project->workspace->owner, $a, $this->col($project, 'Done')->id, null, $this->revision($project) - 1);
    }

    /** A06-T06: move a card using only the keyboard Move menu; the page order and the saved order agree. */
    public function test_keyboard_move_menu_forms_move_the_card_and_the_page_order_matches_the_saved_order(): void
    {
        $project = $this->project();
        foreach (['A', 'B', 'C'] as $t) {
            $this->card($project, $t);
        }
        $this->card($project, 'D', 'Doing');
        $ws = $project->workspace->slug;
        $board = $this->boardOf($project);
        $this->actingAs($project->workspace->owner);

        $html = $this->get(route('boards.show', [$ws, $board->id]))->getContent();
        $c = Task::query()->where('title', 'C')->firstOrFail();
        // Pick the "Move to top of Doing" form from card C's Move menu and send exactly its fields.
        $fields = $this->menuForm($html, $c->id, 'Move to top of Doing');
        $this->patch(route('tasks.move', [$ws, $c->id]), $fields)->assertStatus(303);

        $fields = $this->menuForm($this->get(route('boards.show', [$ws, $board->id]))->getContent(), Task::query()->where('title', 'A')->value('id'), 'Move down');
        $this->patch(route('tasks.move', [$ws, Task::query()->where('title', 'A')->value('id')]), $fields)->assertStatus(303);

        $this->assertSame(['B', 'A'], $this->order($project, 'To do'));
        $this->assertSame(['C', 'D'], $this->order($project, 'Doing'));

        $page = $this->get(route('boards.show', [$ws, $board->id]))->getContent();
        preg_match_all('/<li id="task-(\d+)"/', $page, $m);
        $saved = $board->columns()->get()->flatMap(fn ($col) => $col->activeTasks()->pluck('id'))->map(fn ($id) => (string) $id)->all();
        $this->assertSame($saved, $m[1]);
    }

    private function menuForm(string $html, int $taskId, string $label): array
    {
        $start = strpos($html, '<li id="task-'.$taskId.'"');
        $card = substr($html, $start, strpos($html, '</li>', strpos($html, '</details>', $start)) - $start);
        $forms = preg_split('/<form /', $card);
        foreach ($forms as $form) {
            if (str_contains($form, '>'.$label.'</button>')) {
                preg_match_all('/name="([^"]+)" value="([^"]*)"/', $form, $m, PREG_SET_ORDER);

                return collect($m)->mapWithKeys(fn ($pair) => [$pair[1] => $pair[2]])->except(['_token', '_method'])->all();
            }
        }
        $this->fail("No Move menu button '$label' on card $taskId.");
    }
}
