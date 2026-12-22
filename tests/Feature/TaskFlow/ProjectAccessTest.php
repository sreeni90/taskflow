<?php

namespace Tests\Feature\TaskFlow;

use App\Actions\Workspaces\RevokeMembership;
use App\Enums\Role;
use App\Models\Project;
use App\Models\TaskEvent;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/** A06-01: project membership restricts access on its own, on top of the workspace rules. */
class ProjectAccessTest extends TestCase
{
    use BuildsProjects, RefreshDatabase;

    public function test_a_manager_creates_a_project_with_three_columns_and_a_chosen_completion_column(): void
    {
        $workspace = Workspace::factory()->create();
        $designer = $this->memberOf($workspace);

        $this->actingAs($workspace->owner)->post(route('projects.store', $workspace->slug), [
            'name' => 'Site launch', 'timezone' => 'Asia/Kolkata', 'done_column' => 1, 'members' => [$designer->id],
        ])->assertStatus(303);

        $project = Project::query()->where('name', 'Site launch')->firstOrFail();
        $board = $project->board;
        $this->assertSame(['To do', 'Doing', 'Done'], $board->columns()->pluck('title')->all());
        $this->assertSame('Doing', $board->columns()->whereKey($board->done_column_id)->value('title'));
        $this->assertEqualsCanonicalizing([$workspace->owner_user_id, $designer->id], $project->members()->pluck('user_id')->all());
        $this->assertSame('Asia/Kolkata', $project->timezone);
    }

    public function test_members_cannot_create_projects_and_cannot_add_people_from_outside_the_workspace(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace);
        $outsider = $this->memberOf(Workspace::factory()->create());

        $this->actingAs($member)->post(route('projects.store', $workspace->slug), ['name' => 'Mine', 'timezone' => 'UTC', 'done_column' => 2])->assertForbidden();
        $this->actingAs($workspace->owner)->post(route('projects.store', $workspace->slug), ['name' => 'Mine', 'timezone' => 'UTC', 'done_column' => 2, 'members' => [$outsider->id]])
            ->assertSessionHasErrorsIn('newProject', 'members');
        $this->assertSame(0, Project::query()->count());
    }

    public function test_a_workspace_member_who_is_not_on_the_project_cannot_see_or_change_it(): void
    {
        $project = $this->project();
        $task = $this->card($project, 'Logo');
        $board = $this->boardOf($project);
        $ws = $project->workspace->slug;
        $bystander = $this->memberOf($project->workspace, Role::Manager);
        $events = TaskEvent::query()->count();

        $this->actingAs($bystander);
        $this->get(route('projects.index', $ws))->assertOk()->assertDontSee('Site launch');
        $this->get(route('boards.show', [$ws, $board->id]))->assertNotFound();
        $this->get(route('boards.revision', [$ws, $board->id]))->assertNotFound();
        $this->get(route('boards.progress', [$ws, $board->id]))->assertNotFound();
        $this->get(route('tasks.show', [$ws, $task->id]))->assertNotFound();
        $this->get(route('projects.settings', [$ws, $project->id]))->assertNotFound();
        $this->put(route('tasks.update', [$ws, $task->id]), ['version' => 1, 'title' => 'Hacked', 'priority' => 'low'])->assertNotFound();
        $this->patch(route('tasks.move', [$ws, $task->id]), ['column_id' => $this->col($project, 'Done')->id, 'revision' => $board->revision])->assertNotFound();
        $this->post(route('tasks.comments.store', [$ws, $task->id]), ['body' => 'Hi'])->assertNotFound();
        $this->post(route('boards.tasks.store', [$ws, $board->id]), ['column_id' => $this->col($project, 'To do')->id, 'title' => 'Sneaky'])->assertNotFound();
        $this->post(route('projects.members.store', [$ws, $project->id]), ['user_id' => $bystander->id])->assertNotFound();

        $this->assertSame('Logo', $task->fresh()->title);
        $this->assertSame($events, TaskEvent::query()->count());
        $this->assertFalse($project->hasMember($bystander));
    }

    public function test_only_managers_on_the_project_change_its_setup(): void
    {
        $project = $this->project();
        $member = $this->teammate($project);
        $board = $this->boardOf($project);
        $ws = $project->workspace->slug;

        $this->actingAs($member);
        $this->get(route('projects.settings', [$ws, $project->id]))->assertOk()->assertSee('Only managers on this project');
        $this->post(route('boards.columns.store', [$ws, $board->id]), ['title' => 'Review'])->assertForbidden();
        $this->put(route('projects.update', [$ws, $project->id]), ['name' => 'Renamed'])->assertForbidden();
        $this->post(route('projects.labels.store', [$ws, $project->id]), ['name' => 'Bug'])->assertForbidden();
        $this->delete(route('projects.members.destroy', [$ws, $project->id, $project->workspace->owner_user_id]))->assertForbidden();
        $this->assertSame('Site launch', $project->fresh()->name);
        $this->assertSame(3, $board->columns()->count());
    }

    public function test_removing_someone_from_the_project_ends_their_access_and_unassigns_their_open_cards(): void
    {
        $project = $this->project();
        $designer = $this->teammate($project);
        $task = $this->card($project, 'Logo', 'Doing', ['assignee_id' => $designer->id]);
        $done = $this->card($project, 'Brief', 'Done', ['assignee_id' => $designer->id]);
        $ws = $project->workspace->slug;

        $this->actingAs($designer)->get(route('tasks.show', [$ws, $task->id]))->assertOk();

        $this->actingAs($project->workspace->owner)->delete(route('projects.members.destroy', [$ws, $project->id, $designer->id]))->assertStatus(303);

        $this->actingAs($designer)->get(route('tasks.show', [$ws, $task->id]))->assertNotFound();
        $this->assertNull($task->fresh()->assignee_id);
        $this->assertSame($designer->id, $done->fresh()->assignee_id, 'Completed work keeps its record of who did it.');
    }

    public function test_the_last_manager_cannot_leave_the_project(): void
    {
        $project = $this->project();
        $this->teammate($project);
        $owner = $project->workspace->owner;

        $this->actingAs($owner)->delete(route('projects.members.destroy', [$project->workspace->slug, $project->id, $owner->id]))
            ->assertSessionHasErrors('user_id');
        $this->assertTrue($project->hasMember($owner));
    }

    /** A06-T05 and S-T03: access revoked while the task panel is open. */
    public function test_revoking_access_with_the_task_panel_open_makes_the_next_comment_or_edit_fail(): void
    {
        $project = $this->project();
        $designer = $this->teammate($project);
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;

        $this->actingAs($designer)->get(route('tasks.show', [$ws, $task->id]))->assertOk();
        $membership = $project->workspace->memberships()->where('user_id', $designer->id)->firstOrFail();
        app(RevokeMembership::class)->handle($project->workspace->owner, $project->workspace, $membership->id);

        $this->actingAs($designer->fresh());
        $this->post(route('tasks.comments.store', [$ws, $task->id]), ['body' => 'Still here?'])->assertNotFound();
        $this->put(route('tasks.update', [$ws, $task->id]), ['version' => $task->version, 'title' => 'Changed', 'priority' => 'high'])->assertNotFound();
        $this->assertSame(0, $task->comments()->count());
        $this->assertSame('Logo', $task->fresh()->title);

        // A person removed from the workspace is no longer offered as an assignee either.
        $this->assertFalse($project->eligibleUsers()->whereKey($designer->id)->exists());
    }

    public function test_an_archived_project_is_read_only_until_restored(): void
    {
        $project = $this->project();
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;
        $board = $this->boardOf($project);
        $owner = $project->workspace->owner;

        $this->actingAs($owner)->put(route('projects.update', [$ws, $project->id]), ['archived' => 1])->assertStatus(303);
        $this->get(route('boards.show', [$ws, $board->id]))->assertOk()->assertSee('This project is archived');
        $this->patch(route('tasks.move', [$ws, $task->id]), ['column_id' => $this->col($project, 'Done')->id, 'revision' => $this->revision($project)])->assertForbidden();
        $this->post(route('tasks.comments.store', [$ws, $task->id]), ['body' => 'Hi'])->assertForbidden();

        $this->put(route('projects.update', [$ws, $project->id]), ['archived' => 0])->assertStatus(303);
        $this->post(route('tasks.comments.store', [$ws, $task->id]), ['body' => 'Hi'])->assertStatus(303);
    }
}
