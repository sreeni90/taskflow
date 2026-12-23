<?php

namespace Tests\Feature\TaskFlow;

use App\Models\Task;
use App\Models\TaskRepeat;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/** 0.2.0: repeating cards make their next occurrence when completed. */
class RepeatTest extends TestCase
{
    use BuildsProjects, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function freeze(string $at): void
    {
        Carbon::setTestNow($at);
        CarbonImmutable::setTestNow($at);
    }

    private function moveToDone($project, Task $task, $actor = null): void
    {
        $this->actingAs($actor ?? $project->workspace->owner)->patch(route('tasks.move', [$project->workspace->slug, $task->id]), [
            'column_id' => $this->col($project, 'Done')->id,
            'revision' => $this->revision($project),
        ])->assertStatus(303);
    }

    public function test_completing_a_weekly_card_creates_the_next_one_with_the_same_details(): void
    {
        $this->freeze('2027-01-04 09:00:00');
        $project = $this->project();
        $teammate = $this->teammate($project);
        $ws = $project->workspace->slug;
        $owner = $project->workspace->owner;
        $this->actingAs($owner)->post(route('projects.labels.store', [$ws, $project->id]), ['name' => 'Ops']);
        $label = $project->labels()->firstOrFail();
        $task = $this->card($project, 'Water the seedlings', 'Doing', ['assignee_id' => $teammate->id, 'priority' => 'high']);
        $task->forceFill(['body' => 'Both trays', 'due_on' => '2027-01-04'])->save();
        $task->labels()->sync([$label->id]);
        $this->post(route('tasks.checks.store', [$ws, $task->id]), ['label' => 'Front tray']);
        $this->patch(route('checks.update', [$ws, $task->checklist()->first()->id]), ['checked' => 1]);

        $this->put(route('tasks.repeat.update', [$ws, $task->id]), ['frequency' => 'weekly', 'every' => 1])
            ->assertStatus(303)->assertSessionHas('status', 'Repeats every week.');
        $this->get(route('boards.show', [$ws, $task->board_id]))->assertSee('Weekly');

        $before = $this->revision($project);
        $this->moveToDone($project, $task);

        $next = Task::query()->where('repeated_from_id', $task->id)->sole();
        $this->assertSame('Water the seedlings', $next->title);
        $this->assertSame('Both trays', $next->body);
        $this->assertSame('high', $next->priority);
        $this->assertSame($teammate->id, $next->assignee_id);
        $this->assertSame('2027-01-11', $next->due_on->format('Y-m-d'));
        $this->assertSame('To do', $next->column->title, 'The next card lands in the first open column.');
        $this->assertNull($next->completed_at);
        $this->assertSame([$label->id], $next->labels()->pluck('labels.id')->all());
        $this->assertSame(['Front tray'], $next->checklist()->pluck('label')->all());
        $this->assertNull($next->checklist()->first()->checked_at, 'The checklist starts unticked.');
        $this->assertSame($next->id, TaskRepeat::query()->sole()->task_id, 'The rule moved to the new card.');
        $this->assertSame($before + 1, $this->revision($project), 'One structural change, one revision.');
        $this->assertNotNull($task->fresh()->completed_at);

        $this->get(route('tasks.show', [$ws, $task->id]))->assertSee('created the next occurrence, due 11 Jan 2027', false)->assertSee('This card does not repeat.');
        $this->get(route('tasks.show', [$ws, $next->id]))->assertSee('Repeats every week.')->assertSee('the previous occurrence');
    }

    public function test_reopening_and_completing_the_old_card_does_not_make_a_second_copy(): void
    {
        $project = $this->project();
        $task = $this->card($project, 'Invoice run');
        $task->repeat()->create(['frequency' => 'monthly', 'every' => 1]);

        $this->moveToDone($project, $task);
        $this->actingAs($project->workspace->owner)->patch(route('tasks.move', [$project->workspace->slug, $task->id]), [
            'column_id' => $this->col($project, 'Doing')->id, 'revision' => $this->revision($project),
        ])->assertStatus(303);
        $this->moveToDone($project, $task->fresh());

        $this->assertSame(2, Task::query()->count());
        $this->assertSame(1, TaskRepeat::query()->count());
    }

    public function test_the_next_due_date_counts_from_the_due_date_and_skips_past_dates(): void
    {
        $this->freeze('2027-03-20 12:00:00');
        $project = $this->project();
        $task = $this->card($project, 'Report');
        $task->forceFill(['due_on' => '2027-01-31'])->save();
        $task->repeat()->create(['frequency' => 'monthly', 'every' => 1]);

        $this->moveToDone($project, $task);

        // 31 Jan + 1 month = 28 Feb, + 2 months = 31 Mar (not 28 Mar); 28 Feb is past, so 31 Mar.
        $this->assertSame('2027-03-31', Task::query()->where('repeated_from_id', $task->id)->sole()->due_on->format('Y-m-d'));
    }

    public function test_month_end_dates_do_not_drift(): void
    {
        $rule = new TaskRepeat(['frequency' => 'monthly', 'every' => 1]);
        $base = CarbonImmutable::parse('2027-01-31');
        $this->assertSame('2027-02-28', $rule->nextDue($base, $base)->format('Y-m-d'));
        $this->assertSame('2027-03-31', $rule->nextDue($base, CarbonImmutable::parse('2027-03-01'))->format('Y-m-d'));
        $this->assertSame('2029-02-28', (new TaskRepeat(['frequency' => 'yearly', 'every' => 1]))->nextDue(CarbonImmutable::parse('2028-02-29'), CarbonImmutable::parse('2028-03-01'))->format('Y-m-d'));
        $this->assertSame('2027-02-14', (new TaskRepeat(['frequency' => 'weekly', 'every' => 2]))->nextDue(CarbonImmutable::parse('2027-01-31'), $base)->format('Y-m-d'));
        $this->assertSame('2027-02-03', (new TaskRepeat(['frequency' => 'daily', 'every' => 3]))->nextDue(CarbonImmutable::parse('2027-01-31'), $base)->format('Y-m-d'));
    }

    public function test_a_card_without_a_due_date_counts_from_the_completion_day_in_the_project_timezone(): void
    {
        // 20:00 UTC on 4 Jan is already 5 Jan in Kolkata.
        $this->freeze('2027-01-04 20:00:00');
        $project = $this->project(timezone: 'Asia/Kolkata');
        $task = $this->card($project, 'Standup notes');
        $task->repeat()->create(['frequency' => 'daily', 'every' => 1]);

        $this->moveToDone($project, $task);

        $this->assertSame('2027-01-06', Task::query()->where('repeated_from_id', $task->id)->sole()->due_on->format('Y-m-d'));
    }

    public function test_the_repeat_ends_after_its_last_date(): void
    {
        $this->freeze('2027-01-04 09:00:00');
        $project = $this->project();
        $task = $this->card($project, 'Sprint review');
        $task->forceFill(['due_on' => '2027-01-04'])->save();
        $task->repeat()->create(['frequency' => 'weekly', 'every' => 1, 'ends_on' => '2027-01-10']);

        $this->moveToDone($project, $task);

        $this->assertSame(1, Task::query()->count());
        $this->assertSame(0, TaskRepeat::query()->count());
        $this->get(route('tasks.show', [$project->workspace->slug, $task->id]))->assertSee('the repeat has ended');
    }

    public function test_the_assignee_is_dropped_when_they_left_the_project(): void
    {
        $project = $this->project();
        $teammate = $this->teammate($project);
        $task = $this->card($project, 'Backup check', 'To do', ['assignee_id' => $teammate->id]);
        $task->repeat()->create(['frequency' => 'weekly', 'every' => 1]);
        $project->members()->where('user_id', $teammate->id)->delete();

        $this->moveToDone($project, $task);

        $this->assertNull(Task::query()->where('repeated_from_id', $task->id)->sole()->assignee_id);
    }

    public function test_relocating_cards_into_the_completion_column_also_repeats(): void
    {
        $project = $this->project();
        $board = $this->boardOf($project);
        $ws = $project->workspace->slug;
        $task = $this->card($project, 'Clean the shed', 'Doing');
        $task->repeat()->create(['frequency' => 'weekly', 'every' => 1]);

        $this->actingAs($project->workspace->owner)->delete(route('boards.columns.destroy', [$ws, $board->id, $this->col($project, 'Doing')->id]), [
            'relocate_to' => $this->col($project, 'Done')->id,
        ])->assertStatus(303);

        $next = Task::query()->where('repeated_from_id', $task->id)->sole();
        $this->assertSame('To do', $next->column->title);
    }

    public function test_rule_validation_and_removal(): void
    {
        $this->freeze('2027-01-04 09:00:00');
        $project = $this->project();
        $ws = $project->workspace->slug;
        $task = $this->card($project, 'Plan');
        $this->actingAs($project->workspace->owner);

        $this->put(route('tasks.repeat.update', [$ws, $task->id]), ['frequency' => 'hourly'])->assertSessionHasErrors('frequency', null, 'repeat');
        $this->put(route('tasks.repeat.update', [$ws, $task->id]), ['frequency' => 'daily', 'every' => 0])->assertSessionHasErrors('every', null, 'repeat');
        $this->put(route('tasks.repeat.update', [$ws, $task->id]), ['frequency' => 'daily', 'every' => 2, 'ends_on' => '2027-01-01'])->assertSessionHasErrors('ends_on', null, 'repeat');
        $this->assertSame(0, TaskRepeat::query()->count());

        $this->put(route('tasks.repeat.update', [$ws, $task->id]), ['frequency' => 'daily', 'every' => 2, 'ends_on' => '2027-06-30'])
            ->assertSessionHas('status', 'Repeats every 2 days, until 30 Jun 2027.');
        $this->put(route('tasks.repeat.update', [$ws, $task->id]), ['frequency' => 'daily', 'every' => 2, 'ends_on' => '2027-06-30']);
        $this->put(route('tasks.repeat.update', [$ws, $task->id]), ['frequency' => 'none'])->assertSessionHas('status', 'The card no longer repeats.');
        $this->assertSame(0, TaskRepeat::query()->count());
        $this->assertSame(['created', 'repeat_set', 'repeat_removed'], $task->events()->pluck('event')->all(), 'Saving the same rule twice records it once.');

        $done = $this->card($project, 'Finished', 'Done');
        $this->put(route('tasks.repeat.update', [$ws, $done->id]), ['frequency' => 'weekly', 'every' => 1])->assertSessionHasErrors('frequency', null, 'repeat');
    }

    public function test_people_off_the_project_cannot_set_a_rule_and_archived_projects_are_read_only(): void
    {
        $project = $this->project();
        $ws = $project->workspace->slug;
        $task = $this->card($project, 'Plan');
        $outsider = $this->memberOf($project->workspace);

        $this->actingAs($outsider)->put(route('tasks.repeat.update', [$ws, $task->id]), ['frequency' => 'weekly', 'every' => 1])->assertNotFound();

        $project->forceFill(['archived_at' => now()])->save();
        $this->actingAs($project->workspace->owner)->put(route('tasks.repeat.update', [$ws, $task->id]), ['frequency' => 'weekly', 'every' => 1])->assertForbidden();
        $this->assertSame(0, TaskRepeat::query()->count());
    }
}
