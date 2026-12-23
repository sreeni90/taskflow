<?php

namespace Tests\Feature\TaskFlow;

use App\Actions\TaskFlow\Discussion;
use App\Actions\TaskFlow\RepeatTask;
use App\Actions\TaskFlow\TaskFiles;
use App\Actions\TaskFlow\TrackTime;
use App\Models\Label;
use App\Models\Task;
use App\Support\Backup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/** S-T06, S-T08 and S-T09 for TaskFlow. */
class TaskFlowReleaseChecksTest extends TestCase
{
    use BuildsProjects, RefreshDatabase;

    /** S-T06: TaskFlow sends no email and has no timed feature; the board works without SMTP or cron. */
    public function test_the_board_works_without_mail_or_scheduler(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $project = $this->project();
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;

        $this->actingAs($project->workspace->owner)
            ->patch(route('tasks.move', [$ws, $task->id]), ['column_id' => $this->col($project, 'Done')->id, 'revision' => $this->revision($project)])
            ->assertStatus(303);
        $this->post(route('tasks.comments.store', [$ws, $task->id]), ['body' => 'Shipped'])->assertStatus(303);

        $this->assertNotNull($task->fresh()->completed_at);
        Mail::assertNothingSent();
    }

    /** S-T08: long names wrap and every control on the TaskFlow pages has a label. */
    public function test_pages_are_labelled_with_long_names(): void
    {
        $long = 'Restore the volunteer rota from last season’s backup onto the new hosting account before the spring planting weekend';
        $project = $this->project(name: 'Northern Hemisphere Community Gardening Cooperative launch');
        $task = $this->card($project, $long);
        Label::query()->create(['project_id' => $project->id, 'name' => 'Accessibility review, seed library']);
        app(Discussion::class)->addCheck($project->workspace->owner, $task, 'A checklist item with a long label that has to wrap on a phone');
        $ws = $project->workspace->slug;
        $board = $this->boardOf($project);
        $this->actingAs($project->workspace->owner);

        foreach ([
            route('projects.index', $ws), route('boards.show', [$ws, $board->id]), route('tasks.show', [$ws, $task->id]),
            route('projects.settings', [$ws, $project->id]), route('boards.progress', [$ws, $board->id]), route('boards.archived', [$ws, $board->id]),
        ] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('id="main"', $html, $url);
            preg_match_all('/<(input|select|textarea)\b([^>]*)>/', $html, $fields, PREG_SET_ORDER);
            foreach ($fields as [$tag, , $attributes]) {
                if (preg_match('/type="(hidden|checkbox|radio)"/', $attributes)) {
                    continue; // checkboxes and radios are wrapped in their label
                }
                $this->assertMatchesRegularExpression('/id="([^"]+)"/', $attributes, "$url: $tag has no id");
                preg_match('/id="([^"]+)"/', $attributes, $id);
                $this->assertStringContainsString('for="'.$id[1].'"', $html, "$url: #{$id[1]} has no label");
            }
        }
        $this->get(route('boards.show', [$ws, $board->id]))->assertSee('break-words', false)->assertSee($long);
    }

    /** S-T09: projects, cards, checks, comments and history survive a backup and restore. */
    public function test_taskflow_data_survives_backup_and_restore(): void
    {
        $default = config('database.default');
        if ($default === 'sqlite') {
            $file = $this->privateRoot.'/restore.sqlite';
            touch($file);
            config(['database.connections.restore_target' => array_merge(config('database.connections.sqlite'), ['database' => $file])]);
        } elseif ($database = getenv('RESTORE_TEST_DB_DATABASE')) {
            config(['database.connections.restore_target' => array_merge(config('database.connections.'.$default), ['database' => $database])]);
            Schema::connection('restore_target')->dropAllTables();
        } else {
            $this->markTestSkipped('Set RESTORE_TEST_DB_DATABASE to an empty database on the same server.');
        }

        $project = $this->project();
        $label = Label::query()->create(['project_id' => $project->id, 'name' => 'Design']);
        $task = $this->card($project, 'Logo');
        $task->labels()->attach($label->id);
        $discussion = app(Discussion::class);
        $owner = $project->workspace->owner;
        $discussion->setCheck($owner, $discussion->addCheck($owner, $task, 'Sketch'), true);
        $discussion->comment($owner, $task, 'Looks good');
        // 0.2.0 data: a repeat rule, a card file and logged time.
        app(RepeatTask::class)->set($owner, $task, ['frequency' => 'weekly', 'every' => 1]);
        app(TaskFiles::class)->add($owner, $task, UploadedFile::fake()->createWithContent('brief.txt', "Keep it round\n"));
        app(TrackTime::class)->log($owner, $task, now()->format('Y-m-d'), 75, 'Sketching');

        $zip = $this->privateRoot.'/taskflow-backup.zip';
        $result = Backup::create($zip, 'backup-pass-123');
        foreach (['projects', 'project_members', 'boards', 'board_columns', 'tasks', 'labels', 'task_labels', 'checklist_items', 'task_comments', 'task_events', 'task_repeats', 'task_files', 'attachments', 'time_entries'] as $table) {
            $this->assertGreaterThan(0, $result['manifest']['tables'][$table] ?? 0, "$table is in the backup");
        }

        try {
            $restored = Backup::restore($zip, 'backup-pass-123', 'restore_target');
            $this->assertSame($result['manifest']['tables'], $restored['counts']);

            config(['database.default' => 'restore_target']);
            $this->actingAs($owner)->get(route('tasks.show', [$project->workspace->slug, $task->id]))->assertOk()->assertSee('Looks good')->assertSee('Sketch')
                ->assertSee('Repeats every week.')->assertSee('brief.txt')->assertSee('1h 15m');
            $this->assertSame($this->col($project, 'Done')->id, Task::query()->first()->board->done_column_id);
        } finally {
            config(['database.default' => $default]);
            if ($default !== 'sqlite') {
                Schema::connection('restore_target')->dropAllTables();
            }
            DB::purge('restore_target');
        }
    }
}
