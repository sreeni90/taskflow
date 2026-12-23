<?php

namespace Tests\Feature\TaskFlow;

use App\Actions\TaskFlow\MoveTask;
use App\Models\Project;
use App\Models\Task;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The handbook demo script, end to end. */
class DemoCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_script(): void
    {
        $workspace = Workspace::factory()->create(['slug' => 'acme']);
        $designer = $this->memberOf($workspace);

        $this->artisan('taskflow:demo', ['workspace' => 'acme'])->assertSuccessful();
        $this->artisan('taskflow:demo', ['workspace' => 'acme'])->assertFailed();

        $project = Project::query()->where('name', 'Site launch')->firstOrFail();
        $board = $project->board;
        $logo = Task::query()->where('title', 'Design the logo')->firstOrFail();
        $this->assertSame($designer->id, $logo->assignee_id);
        $this->assertSame(2, $logo->checklist()->whereNotNull('checked_at')->count());

        // Move it to Done with the keyboard menu, reopen it, then compare the board with the summary.
        $this->actingAs($designer);
        $done = $board->columns()->whereKey($board->done_column_id)->first();
        $this->patch(route('tasks.move', ['acme', $logo->id]), ['column_id' => $done->id, 'revision' => $board->fresh()->revision])->assertStatus(303);
        $this->assertNotNull($logo->fresh()->completed_at);
        app(MoveTask::class)->handle($designer, $logo->fresh(), $board->columns()->where('title', 'Doing')->value('id'), null, $board->fresh()->revision);

        $page = $this->get(route('boards.show', ['acme', $board->id]))->assertOk()->assertSee('Design the logo')->assertSee('2 of 3 checks');
        $this->assertSame(['open' => 4, 'overdue' => 1, 'completed' => 1, 'reopened' => 1], $page->viewData('progress'));

        // 0.2.0 demo content: a weekly card, a file and logged time.
        $page->assertSee('Weekly')->assertSee('2h 15m logged')->assertSee('1 file');
        $this->assertNotNull(Task::query()->where('title', 'Check the weekly backup')->firstOrFail()->repeat);
    }
}
