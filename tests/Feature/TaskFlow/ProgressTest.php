<?php

namespace Tests\Feature\TaskFlow;

use App\Actions\TaskFlow\ArchiveTask;
use App\Actions\TaskFlow\MoveTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/** A06-05: completed, overdue and reopened totals agree with the board. */
class ProgressTest extends TestCase
{
    use BuildsProjects, RefreshDatabase;

    public function test_totals_agree_with_the_cards_on_the_board(): void
    {
        Carbon::setTestNow('2027-02-10 12:00:00');
        $project = $this->project(timezone: 'Asia/Kolkata');
        $owner = $project->workspace->owner;
        $late = $this->card($project, 'Late');
        $late->forceFill(['due_on' => '2027-02-09'])->save();
        $today = $this->card($project, 'Due today', 'Doing');
        $today->forceFill(['due_on' => '2027-02-10'])->save();
        $doneLate = $this->card($project, 'Done late', 'Done');
        $doneLate->forceFill(['due_on' => '2027-01-01'])->save();
        $archived = $this->card($project, 'Archived late');
        $archived->forceFill(['due_on' => '2027-01-01'])->save();
        app(ArchiveTask::class)->archive($owner, $archived);

        // Complete, then reopen one card.
        $reopened = $this->card($project, 'Reopened');
        app(MoveTask::class)->handle($owner, $reopened, $this->col($project, 'Done')->id, null, $this->revision($project));
        app(MoveTask::class)->handle($owner, $reopened->fresh(), $this->col($project, 'Doing')->id, null, $this->revision($project));

        $ws = $project->workspace->slug;
        $page = $this->actingAs($owner)->get(route('boards.show', [$ws, $this->boardOf($project)->id]));
        $html = $page->getContent();
        $totals = $page->viewData('progress');

        $this->assertSame(['open' => 3, 'overdue' => 1, 'completed' => 1, 'reopened' => 1], $totals);
        $this->assertSame($totals['overdue'], substr_count($html, 'Overdue, was due'));
        $this->assertSame($totals['reopened'], substr_count($html, 'data-reopened'));
        $board = $this->boardOf($project);
        $this->assertSame($totals['completed'], $board->columns()->whereKey($board->done_column_id)->first()->activeTasks()->count());
        $this->assertSame($totals['open'] + $totals['completed'], substr_count($html, '<li id="task-'));
        $this->assertStringNotContainsString('Archived late', $html);

        $this->get(route('boards.progress', [$ws, $board->id]))->assertOk()->assertSee('data-total="open">3<', false)->assertSee('Unassigned');
        $this->get(route('projects.index', $ws))->assertSee('3 open · 1 overdue · 1 completed');
        Carbon::setTestNow();
    }
}
