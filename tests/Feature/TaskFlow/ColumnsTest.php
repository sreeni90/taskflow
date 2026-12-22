<?php

namespace Tests\Feature\TaskFlow;

use App\Actions\TaskFlow\ArchiveTask;
use App\Models\BoardColumn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/** Column upkeep. A06-T04: a nonempty column is removed only with a relocation. */
class ColumnsTest extends TestCase
{
    use BuildsProjects, RefreshDatabase;

    public function test_removing_a_column_with_active_cards_asks_for_a_relocation_and_keeps_the_cards(): void
    {
        $project = $this->project();
        $this->card($project, 'Already doing', 'Doing');
        $a = $this->card($project, 'A', 'To do');
        $b = $this->card($project, 'B', 'To do');
        $board = $this->boardOf($project);
        $todo = $this->col($project, 'To do');
        $ws = $project->workspace->slug;
        $this->actingAs($project->workspace->owner);

        $this->from(route('projects.settings', [$ws, $project->id]))
            ->delete(route('boards.columns.destroy', [$ws, $board->id, $todo->id]))
            ->assertSessionHasErrorsIn('column'.$todo->id, 'relocate_to');
        $this->from(route('projects.settings', [$ws, $project->id]))->followingRedirects()
            ->delete(route('boards.columns.destroy', [$ws, $board->id, $todo->id]))
            ->assertSee('Move its 2 cards to')->assertSee('This column still holds 2 cards. Choose where to move them first.');
        $this->assertTrue(BoardColumn::query()->whereKey($todo->id)->exists());
        $this->assertSame(['A', 'B'], $this->order($project, 'To do'));

        $this->delete(route('boards.columns.destroy', [$ws, $board->id, $todo->id]), ['relocate_to' => $this->col($project, 'Doing')->id])->assertStatus(303);
        $this->assertFalse(BoardColumn::query()->whereKey($todo->id)->exists());
        $this->assertSame(['Already doing', 'A', 'B'], $this->order($project, 'Doing'));
        $this->assertSame(['Doing', 'Done'], $board->columns()->pluck('title')->all());
        $this->assertSame([10, 20], $board->columns()->pluck('position')->all());
    }

    public function test_the_completion_column_and_the_last_column_cannot_be_removed(): void
    {
        $project = $this->project();
        $board = $this->boardOf($project);
        $ws = $project->workspace->slug;
        $this->actingAs($project->workspace->owner);

        $done = $this->col($project, 'Done');
        $this->delete(route('boards.columns.destroy', [$ws, $board->id, $done->id]))->assertSessionHasErrorsIn('column'.$done->id, 'column');
        $this->assertTrue(BoardColumn::query()->whereKey($done->id)->exists());
    }

    public function test_relocation_targets_must_be_on_the_same_board(): void
    {
        $project = $this->project();
        $other = $this->project($project->workspace, name: 'Other');
        $this->card($project, 'A');
        $todo = $this->col($project, 'To do');
        $this->actingAs($project->workspace->owner)
            ->delete(route('boards.columns.destroy', [$project->workspace->slug, $todo->board_id, $todo->id]), ['relocate_to' => $this->col($other, 'Doing')->id])
            ->assertSessionHasErrorsIn('column'.$todo->id, 'relocate_to');
        $this->assertSame(['A'], $this->order($project, 'To do'));
    }

    public function test_archived_cards_move_with_a_removed_column_and_restore_to_a_valid_column(): void
    {
        $project = $this->project();
        $task = $this->card($project, 'Old idea');
        app(ArchiveTask::class)->archive($project->workspace->owner, $task);
        $todo = $this->col($project, 'To do');
        $ws = $project->workspace->slug;
        $this->actingAs($project->workspace->owner);

        $this->delete(route('boards.columns.destroy', [$ws, $todo->board_id, $todo->id]))->assertStatus(303);
        $this->assertSame($this->col($project, 'Doing')->id, $task->fresh()->column_id);

        $this->post(route('tasks.archive', [$ws, $task->id]), ['restore' => 1])->assertStatus(303);
        $this->assertSame(['Old idea'], $this->order($project, 'Doing'));
        $this->assertNull($task->fresh()->archived_at);
    }

    public function test_columns_can_be_added_renamed_and_reordered_and_each_change_raises_the_revision(): void
    {
        $project = $this->project();
        $board = $this->boardOf($project);
        $ws = $project->workspace->slug;
        $this->actingAs($project->workspace->owner);
        $start = $this->revision($project);

        $this->post(route('boards.columns.store', [$ws, $board->id]), ['title' => 'Review'])->assertStatus(303);
        $review = $this->col($project, 'Review');
        $this->put(route('boards.columns.update', [$ws, $board->id, $review->id]), ['direction' => 'left'])->assertStatus(303);
        $this->put(route('boards.columns.update', [$ws, $board->id, $review->id]), ['title' => 'In review'])->assertStatus(303);

        $this->assertSame(['To do', 'Doing', 'In review', 'Done'], $board->columns()->pluck('title')->all());
        $this->assertSame($start + 3, $this->revision($project));
    }

    public function test_changing_the_completion_column_completes_and_reopens_cards_to_match(): void
    {
        $project = $this->project();
        $doing = $this->card($project, 'Doing card', 'Doing');
        $done = $this->card($project, 'Done card', 'Done');
        $this->assertNotNull($done->completed_at);

        $this->actingAs($project->workspace->owner)->put(route('projects.update', [$project->workspace->slug, $project->id]), [
            'name' => $project->name, 'timezone' => 'UTC', 'done_column_id' => $this->col($project, 'Doing')->id,
        ])->assertStatus(303);

        $this->assertNotNull($doing->fresh()->completed_at);
        $this->assertNull($done->fresh()->completed_at);
        $this->assertSame(1, $done->fresh()->reopen_count);
    }
}
