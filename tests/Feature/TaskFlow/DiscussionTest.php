<?php

namespace Tests\Feature\TaskFlow;

use App\Models\ChecklistItem;
use App\Models\TaskEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/** A06-04: history lists each successful change once. */
class DiscussionTest extends TestCase
{
    use BuildsProjects, RefreshDatabase;

    public function test_comments_are_plain_text_and_shown_with_actor_and_local_time(): void
    {
        $project = $this->project();
        $designer = $this->teammate($project);
        $designer->forceFill(['timezone' => 'Asia/Kolkata'])->save();
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;

        $this->actingAs($designer)->post(route('tasks.comments.store', [$ws, $task->id]), ['body' => '<script>alert(1)</script> **bold**'])->assertStatus(303);

        $page = $this->get(route('tasks.show', [$ws, $task->id]));
        $page->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; **bold**', false)
            ->assertSee($designer->name)->assertSee('Times are shown in Asia/Kolkata');
        $this->assertSame(1, TaskEvent::query()->where('task_id', $task->id)->where('event', 'commented')->count());
    }

    public function test_checks_take_an_explicit_value_and_repeating_it_records_nothing(): void
    {
        $project = $this->project();
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;
        $this->actingAs($project->workspace->owner);

        $this->post(route('tasks.checks.store', [$ws, $task->id]), ['label' => 'Sketch'])->assertStatus(303);
        $this->post(route('tasks.checks.store', [$ws, $task->id]), ['label' => 'Colours'])->assertStatus(303);
        [$sketch, $colours] = ChecklistItem::query()->orderBy('position')->get()->all();
        $this->assertSame([10, 20], [$sketch->position, $colours->position]);

        $this->patch(route('checks.update', [$ws, $sketch->id]), ['checked' => 1])->assertStatus(303);
        $this->patch(route('checks.update', [$ws, $sketch->id]), ['checked' => 1])->assertStatus(303)->assertSessionHas('status', 'Already up to date.');
        $this->patch(route('checks.update', [$ws, $colours->id]), ['checked' => 1]);
        $this->patch(route('checks.update', [$ws, $colours->id]), ['checked' => 0]);
        $this->delete(route('checks.destroy', [$ws, $colours->id]))->assertStatus(303);

        $this->assertNotNull($sketch->fresh()->checked_at);
        $this->assertSame($project->workspace->owner_user_id, $sketch->fresh()->checked_by);
        $this->assertSame(
            ['created', 'check_added', 'check_added', 'checked', 'checked', 'unchecked', 'check_removed'],
            TaskEvent::query()->where('task_id', $task->id)->orderBy('id')->pluck('event')->all(),
        );
        $this->get(route('tasks.show', [$ws, $task->id]))->assertSee('ticked “Sketch”', false)->assertSee('removed the check “Colours”', false);
        $this->get(route('boards.show', [$ws, $task->board_id]))->assertSee('1 of 1 checks');
    }

    public function test_checks_of_a_project_you_are_not_on_are_not_found(): void
    {
        $project = $this->project();
        $task = $this->card($project, 'Logo');
        $this->actingAs($project->workspace->owner)->post(route('tasks.checks.store', [$project->workspace->slug, $task->id]), ['label' => 'Sketch']);
        $item = ChecklistItem::query()->firstOrFail();
        $bystander = $this->memberOf($project->workspace);

        $this->actingAs($bystander)->patch(route('checks.update', [$project->workspace->slug, $item->id]), ['checked' => 1])->assertNotFound();
        $this->delete(route('checks.destroy', [$project->workspace->slug, $item->id]))->assertNotFound();
        $this->assertNull($item->fresh()->checked_at);
    }

    public function test_failed_writes_leave_no_history(): void
    {
        $project = $this->project();
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;
        $this->actingAs($project->workspace->owner);

        $this->post(route('tasks.comments.store', [$ws, $task->id]), ['body' => ''])->assertSessionHasErrorsIn('comment', 'body');
        $this->post(route('tasks.checks.store', [$ws, $task->id]), ['label' => str_repeat('x', 201)])->assertSessionHasErrorsIn('check', 'label');
        $this->assertSame(['created'], TaskEvent::query()->where('task_id', $task->id)->pluck('event')->all());
    }
}
