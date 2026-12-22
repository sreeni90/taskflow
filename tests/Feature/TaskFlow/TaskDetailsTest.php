<?php

namespace Tests\Feature\TaskFlow;

use App\Models\Label;
use App\Models\TaskEvent;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/** A06-02: assignees, labels and dates survive refresh. */
class TaskDetailsTest extends TestCase
{
    use BuildsProjects, RefreshDatabase;

    public function test_details_are_saved_and_shown_again_after_a_refresh(): void
    {
        $project = $this->project();
        $designer = $this->teammate($project);
        $label = Label::query()->create(['project_id' => $project->id, 'name' => 'Design']);
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;

        $this->actingAs($designer)->put(route('tasks.update', [$ws, $task->id]), [
            'version' => $task->version, 'title' => 'Logo, final', 'body' => "Two options.\nSVG please.", 'due_on' => '2027-01-15',
            'priority' => 'high', 'assignee_id' => $designer->id, 'labels' => [$label->id],
        ])->assertSessionHasNoErrors()->assertStatus(303);

        $task->refresh();
        $this->assertSame('Logo, final', $task->title);
        $this->assertSame('2027-01-15', $task->due_on->format('Y-m-d'));
        $this->assertSame($designer->id, $task->assignee_id);
        $this->assertSame([$label->id], $task->labels()->pluck('labels.id')->all());

        $page = $this->get(route('tasks.show', [$ws, $task->id]));
        $page->assertOk()->assertSee('value="2027-01-15"', false)->assertSee('Logo, final');
        $this->assertMatchesRegularExpression('/<option value="'.$designer->id.'"\s+selected/', $page->getContent());
        $this->assertMatchesRegularExpression('/value="'.$label->id.'"\s+checked/', $page->getContent());
        $this->get(route('boards.show', [$ws, $task->board_id]))->assertSee($designer->name)->assertSee('Due 15 Jan 2027')->assertSee('Design');

        $this->assertSame(['edited', 'assigned'], TaskEvent::query()->where('task_id', $task->id)->where('event', '!=', 'created')->pluck('event')->all());
    }

    public function test_only_active_project_members_can_be_assigned_and_only_project_labels_used(): void
    {
        $project = $this->project();
        $other = $this->project($project->workspace, name: 'Other');
        $outsiderInWorkspace = $this->memberOf($project->workspace);
        $foreign = $this->memberOf(Workspace::factory()->create());
        $foreignLabel = Label::query()->create(['project_id' => $other->id, 'name' => 'Theirs']);
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;
        $this->actingAs($project->workspace->owner);

        foreach ([$outsiderInWorkspace->id, $foreign->id] as $id) {
            $this->put(route('tasks.update', [$ws, $task->id]), ['version' => 1, 'title' => 'Logo', 'priority' => 'normal', 'assignee_id' => $id])
                ->assertSessionHasErrorsIn('details', 'assignee_id');
        }
        $this->put(route('tasks.update', [$ws, $task->id]), ['version' => 1, 'title' => 'Logo', 'priority' => 'normal', 'labels' => [$foreignLabel->id]])
            ->assertSessionHasErrorsIn('details', 'labels');
        $this->post(route('boards.tasks.store', [$ws, $task->board_id]), ['column_id' => $this->col($project, 'To do')->id, 'title' => 'New', 'assignee_id' => $outsiderInWorkspace->id])
            ->assertSessionHasErrorsIn('newTask', 'assignee_id');
        $this->post(route('boards.tasks.store', [$ws, $task->board_id]), ['column_id' => $this->col($other, 'To do')->id, 'title' => 'New'])
            ->assertSessionHasErrorsIn('newTask', 'column_id');

        $this->assertNull($task->fresh()->assignee_id);
        $this->assertSame(0, $task->labels()->count());
        $this->assertSame(1, $this->boardOf($project)->tasks()->count());
    }

    public function test_a_save_from_an_old_version_is_refused_and_writes_nothing(): void
    {
        $project = $this->project();
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;
        $mate = $this->teammate($project);

        $this->actingAs($mate)->put(route('tasks.update', [$ws, $task->id]), ['version' => 1, 'title' => 'Mine', 'priority' => 'normal'])->assertStatus(303);
        $this->actingAs($project->workspace->owner)->put(route('tasks.update', [$ws, $task->id]), ['version' => 1, 'title' => 'Theirs', 'priority' => 'urgent'])
            ->assertStatus(303)->assertSessionHas('conflict');

        $this->assertSame('Mine', $task->fresh()->title);
        $this->assertSame('normal', $task->fresh()->priority);
        $this->get(route('tasks.show', [$ws, $task->id]))->assertSee('Someone else saved this card');
    }

    public function test_saving_without_changes_records_nothing(): void
    {
        $project = $this->project();
        $task = $this->card($project, 'Logo');
        $this->actingAs($project->workspace->owner)->put(route('tasks.update', [$project->workspace->slug, $task->id]), ['version' => 1, 'title' => 'Logo', 'priority' => 'normal']);

        $this->assertSame(1, $task->fresh()->version);
        $this->assertSame(['created'], TaskEvent::query()->where('task_id', $task->id)->pluck('event')->all());
    }

    public function test_due_dates_are_dates_in_the_project_timezone(): void
    {
        // 23:30 on 14 Jan in UTC is already 15 Jan in Kolkata.
        Carbon::setTestNow('2027-01-14 23:30:00');
        $kolkata = $this->project(timezone: 'Asia/Kolkata');
        $utc = $this->project(name: 'UTC project');
        $late = $this->card($kolkata, 'Late', extra: []);
        $late->forceFill(['due_on' => '2027-01-14'])->save();
        $onTime = $this->card($utc, 'On time');
        $onTime->forceFill(['due_on' => '2027-01-14'])->save();

        $this->assertTrue($late->fresh()->isOverdue('Asia/Kolkata'));
        $this->assertFalse($onTime->fresh()->isOverdue('UTC'));
        $this->assertSame('2027-01-14', $late->fresh()->getRawOriginal('due_on'));
        Carbon::setTestNow();
    }
}
