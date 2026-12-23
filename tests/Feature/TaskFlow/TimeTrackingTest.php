<?php

namespace Tests\Feature\TaskFlow;

use App\Actions\TaskFlow\TrackTime;
use App\Actions\Workspaces\RevokeMembership;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/** 0.2.0: timers and hand-logged time on cards, with a project report. */
class TimeTrackingTest extends TestCase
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

    public function test_a_timer_counts_whole_minutes_and_shows_on_the_card(): void
    {
        $this->freeze('2027-01-04 09:00:00');
        $project = $this->project();
        $designer = $this->teammate($project);
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;

        $this->actingAs($designer)->post(route('tasks.timer.start', [$ws, $task->id]))->assertStatus(303)->assertSessionHas('status', 'Timer started.');
        $this->get(route('tasks.show', [$ws, $task->id]))->assertSee('Stop timer')->assertSee('Your timer has run since');

        $this->freeze('2027-01-04 10:29:10');
        $this->delete(route('tasks.timer.stop', [$ws, $task->id]))->assertStatus(303)->assertSessionHas('status', 'Timer stopped: 1h 30m logged.');

        $entry = TimeEntry::query()->sole();
        $this->assertSame(90, $entry->minutes);
        $this->assertSame('2027-01-04', $entry->spent_on->format('Y-m-d'));
        $this->get(route('tasks.show', [$ws, $task->id]))->assertSee('Start timer')->assertSee('1h 30m');
        $this->get(route('boards.show', [$ws, $task->board_id]))->assertSee('1h 30m logged');

        $this->delete(route('tasks.timer.stop', [$ws, $task->id]))->assertSessionHas('status', 'No timer was running on this card.');
        $this->assertSame(1, TimeEntry::query()->count());
    }

    public function test_starting_a_second_timer_stops_the_first_and_starting_twice_keeps_one(): void
    {
        $this->freeze('2027-01-04 09:00:00');
        $project = $this->project();
        $ws = $project->workspace->slug;
        $one = $this->card($project, 'One');
        $two = $this->card($project, 'Two');
        $this->actingAs($project->workspace->owner);

        $this->post(route('tasks.timer.start', [$ws, $one->id]));
        $this->post(route('tasks.timer.start', [$ws, $one->id]));
        $this->assertSame(1, TimeEntry::query()->count());

        $this->freeze('2027-01-04 09:20:00');
        $this->get(route('tasks.show', [$ws, $two->id]))->assertSee('Starting here stops your timer on');
        $this->post(route('tasks.timer.start', [$ws, $two->id]))
            ->assertSessionHas('status', 'Timer started. Your timer on “One” was stopped at 20m.');

        $this->assertSame(1, TimeEntry::query()->running()->count());
        $this->assertSame($two->id, TimeEntry::query()->running()->sole()->task_id);
        $this->assertSame(20, TimeEntry::query()->where('task_id', $one->id)->sole()->minutes);
    }

    public function test_a_forgotten_timer_is_capped_at_a_day(): void
    {
        $this->freeze('2027-01-04 09:00:00');
        $project = $this->project();
        $task = $this->card($project, 'One');
        $owner = $project->workspace->owner;
        app(TrackTime::class)->start($owner, $task);

        $this->freeze('2027-01-07 09:00:00');
        $this->assertSame(TimeEntry::MAX_MINUTES, app(TrackTime::class)->stop($owner, $task)->minutes);
    }

    public function test_logging_by_hand_validates_the_amount_and_the_date(): void
    {
        $this->freeze('2027-01-04 09:00:00');
        $project = $this->project(timezone: 'Asia/Kolkata');
        $ws = $project->workspace->slug;
        $task = $this->card($project, 'Copy');
        $this->actingAs($project->workspace->owner);

        $this->post(route('tasks.time.store', [$ws, $task->id]), ['spent_on' => '2027-01-03', 'hours' => 2, 'minutes' => 15, 'note' => ' Draft one '])
            ->assertStatus(303)->assertSessionHas('status', 'Logged 2h 15m.');
        $this->post(route('tasks.time.store', [$ws, $task->id]), ['spent_on' => '2027-01-03', 'hours' => 0, 'minutes' => 0])->assertSessionHasErrors('hours', null, 'time');
        $this->post(route('tasks.time.store', [$ws, $task->id]), ['spent_on' => '2027-01-03', 'hours' => 24, 'minutes' => 30])->assertSessionHasErrors('hours', null, 'time');
        $this->post(route('tasks.time.store', [$ws, $task->id]), ['spent_on' => '2027-01-05', 'hours' => 1])->assertSessionHasErrors('spent_on', null, 'time');
        $this->post(route('tasks.time.store', [$ws, $task->id]), ['spent_on' => 'yesterday', 'hours' => 1])->assertSessionHasErrors('spent_on', null, 'time');

        $entry = TimeEntry::query()->sole();
        $this->assertSame(135, $entry->minutes);
        $this->assertSame('Draft one', $entry->note);
        $this->assertNull($entry->started_at);
    }

    public function test_only_the_author_or_a_project_manager_removes_an_entry(): void
    {
        $project = $this->project();
        $ws = $project->workspace->slug;
        $task = $this->card($project, 'Copy');
        $writer = $this->teammate($project);
        $other = $this->teammate($project);
        $entry = app(TrackTime::class)->log($writer, $task, now()->format('Y-m-d'), 30, null);

        $this->actingAs($other)->delete(route('time.destroy', [$ws, $entry->id]))->assertForbidden();
        $this->actingAs($writer)->delete(route('time.destroy', [$ws, $entry->id]))->assertStatus(303);
        $this->assertSame(0, TimeEntry::query()->count());

        $entry = app(TrackTime::class)->log($writer, $task, now()->format('Y-m-d'), 30, null);
        $this->actingAs($project->workspace->owner)->delete(route('time.destroy', [$ws, $entry->id]))->assertStatus(303);
        $this->assertSame(0, TimeEntry::query()->count());
    }

    public function test_people_off_the_project_see_nothing_and_leaving_stops_a_timer(): void
    {
        $project = $this->project();
        $ws = $project->workspace->slug;
        $task = $this->card($project, 'Copy');
        $writer = $this->teammate($project);
        $outsider = $this->memberOf($project->workspace);
        $entry = app(TrackTime::class)->log($writer, $task, now()->format('Y-m-d'), 45, null);

        $this->actingAs($outsider)->post(route('tasks.timer.start', [$ws, $task->id]))->assertNotFound();
        $this->post(route('tasks.time.store', [$ws, $task->id]), ['spent_on' => now()->format('Y-m-d'), 'hours' => 1])->assertNotFound();
        $this->delete(route('time.destroy', [$ws, $entry->id]))->assertNotFound();
        $this->get(route('boards.time', [$ws, $task->board_id]))->assertNotFound();
        $this->get(route('boards.time.export', [$ws, $task->board_id]))->assertNotFound();

        app(TrackTime::class)->start($writer, $task);
        $this->actingAs($project->workspace->owner)->delete(route('projects.members.destroy', [$ws, $project->id, $writer->id]))->assertStatus(303);
        $this->assertSame(0, TimeEntry::query()->running()->count(), 'Leaving the project stops the timer.');
    }

    public function test_removing_someone_from_the_workspace_stops_their_timer(): void
    {
        $project = $this->project();
        $task = $this->card($project, 'Copy');
        $writer = $this->teammate($project);
        app(TrackTime::class)->start($writer, $task);
        $membership = $project->workspace->memberships()->where('user_id', $writer->id)->sole();

        app(RevokeMembership::class)->handle($project->workspace->owner, $project->workspace, $membership->id);

        $this->assertSame(0, TimeEntry::query()->running()->count());
    }

    public function test_the_report_totals_a_week_by_person_and_card_and_exports_csv(): void
    {
        $this->freeze('2027-01-06 09:00:00'); // a Wednesday
        $project = $this->project();
        $ws = $project->workspace->slug;
        $owner = $project->workspace->owner;
        $writer = $this->teammate($project);
        $logo = $this->card($project, 'Logo');
        $copy = $this->card($project, '=HYPERLINK("x")');
        $time = app(TrackTime::class);
        $time->log($owner, $logo, '2027-01-04', 60, 'Sketches');
        $time->log($writer, $logo, '2027-01-05', 30, null);
        $time->log($writer, $copy, '2027-01-06', 45, null);
        $time->log($writer, $copy, '2027-01-03', 120, 'Last week'); // the Sunday before
        $time->start($owner, $copy);

        $page = $this->actingAs($owner)->get(route('boards.time', [$ws, $logo->board_id]));
        $page->assertOk()->assertSee('2h 15m')->assertSee('1h 15m')->assertSee('Timers running now')->assertDontSee('Last week')
            ->assertSee('4 Jan 2027')->assertSee('10 Jan 2027');

        $this->get(route('boards.time', [$ws, $logo->board_id, 'from' => '2027-01-03', 'to' => '2027-01-03']))->assertSee('Last week')->assertSee('2h');
        $this->get(route('boards.time', [$ws, $logo->board_id, 'from' => 'soon']))->assertSessionHasErrors('from');

        $csv = $this->get(route('boards.time.export', [$ws, $logo->board_id]));
        $csv->assertOk();
        $lines = array_values(array_filter(explode("\n", $csv->streamedContent())));
        $this->assertSame('date,person,card,minutes,hours,note', $lines[0]);
        $this->assertCount(4, $lines);
        $this->assertSame(['2027-01-04', $owner->name, 'Logo', '60', '1.00', 'Sketches'], str_getcsv($lines[1], ',', '"', ''));
        $this->assertStringContainsString("'=HYPERLINK", $lines[3], 'Formulas are neutralized.');
    }
}
