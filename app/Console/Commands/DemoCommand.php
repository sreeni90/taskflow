<?php

namespace App\Console\Commands;

use App\Actions\TaskFlow\CreateProject;
use App\Actions\TaskFlow\CreateTask;
use App\Actions\TaskFlow\Discussion;
use App\Actions\TaskFlow\ManageLabels;
use App\Actions\TaskFlow\RepeatTask;
use App\Actions\TaskFlow\TaskFiles;
use App\Actions\TaskFlow\TrackTime;
use App\Actions\TaskFlow\UpdateTask;
use App\Models\Membership;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;

/**
 * Adds the handbook's demo project to a workspace: a site launch with To do,
 * Doing and Done, a few cards with labels, checks and a due date, and every
 * active workspace member on the project, a weekly repeating card, a file
 * and some logged time. All data is synthetic.
 */
class DemoCommand extends Command
{
    protected $signature = 'taskflow:demo {workspace : Workspace slug} {--timezone= : Project timezone (default: the workspace timezone)}';

    protected $description = 'Add a synthetic demo project to a workspace';

    public function handle(CreateProject $projects, CreateTask $tasks, UpdateTask $update, Discussion $discussion, ManageLabels $labels): int
    {
        $workspace = Workspace::query()->where('slug', $this->argument('workspace'))->first();
        if (! $workspace) {
            $this->error('No workspace with that slug.');

            return self::FAILURE;
        }
        if ($workspace->projects()->where('name', 'Site launch')->exists()) {
            $this->error('This workspace already has the demo project.');

            return self::FAILURE;
        }

        $owner = $workspace->owner;
        $members = Membership::query()->active()->where('workspace_id', $workspace->getKey())->pluck('user_id')->all();
        $timezone = $this->option('timezone') ?: ($workspace->timezone ?: 'UTC');
        $project = $projects->handle($owner, $workspace, ['name' => 'Site launch', 'timezone' => $timezone, 'done_column' => 2, 'members' => $members]);
        $board = $project->board;
        [$todo, $doing, $done] = $board->columns()->get()->all();
        $design = $labels->add($owner, $project, 'Design');
        $content = $labels->add($owner, $project, 'Content');
        $designer = collect($members)->first(fn ($id) => (int) $id !== (int) $owner->getKey()) ?? $owner->getKey();

        $logo = $tasks->handle($owner, $board, ['column_id' => $doing->id, 'title' => 'Design the logo', 'assignee_id' => $designer]);
        $update->handle($owner, $logo, $logo->version, [
            'title' => 'Design the logo', 'body' => 'Two options on a white and a dark background, exported as SVG.',
            'priority' => 'high', 'due_on' => CarbonImmutable::now($timezone)->addDays(3)->format('Y-m-d'),
            'assignee_id' => $designer, 'labels' => [$design->id],
        ]);
        $sketch = $discussion->addCheck($owner, $logo, 'Sketch three directions');
        $colours = $discussion->addCheck($owner, $logo, 'Pick the colours');
        $discussion->addCheck($owner, $logo, 'Export the final files');
        $discussion->setCheck($owner, $sketch, true);
        $discussion->setCheck($owner, $colours, true);
        $discussion->comment($owner, $logo, "The second direction tested best. Let's keep the rounded letters.");

        $post = $tasks->handle($owner, $board, ['column_id' => $todo->id, 'title' => 'Write the launch announcement']);
        $update->handle($owner, $post, $post->version, [
            'title' => 'Write the launch announcement', 'priority' => 'normal', 'labels' => [$content->id],
            'due_on' => CarbonImmutable::now($timezone)->subDay()->format('Y-m-d'),
        ]);
        $tasks->handle($owner, $board, ['column_id' => $todo->id, 'title' => 'Check every page on a phone, a tablet and a wide screen before the announcement goes out', 'priority' => 'low']);
        $tasks->handle($owner, $board, ['column_id' => $done->id, 'title' => 'Register the domain']);

        $backup = $tasks->handle($owner, $board, ['column_id' => $todo->id, 'title' => 'Check the weekly backup']);
        $update->handle($owner, $backup, $backup->version, [
            'title' => 'Check the weekly backup', 'priority' => 'normal',
            'due_on' => CarbonImmutable::now($timezone)->next(CarbonImmutable::FRIDAY)->format('Y-m-d'),
        ]);
        app(RepeatTask::class)->set($owner, $backup->fresh(), ['frequency' => 'weekly', 'every' => 1]);

        $time = app(TrackTime::class);
        $today = CarbonImmutable::now($timezone);
        $time->log($owner->newQuery()->findOrFail($designer), $logo, $today->subDay()->format('Y-m-d'), 90, 'Three sketch directions');
        $time->log($owner, $logo, $today->format('Y-m-d'), 45, 'Colour review');

        $brief = tempnam(sys_get_temp_dir(), 'demo-');
        file_put_contents($brief, "Logo brief (demo)\n\nRounded letters, two colours, works at 16 px.\n");
        try {
            app(TaskFiles::class)->add($owner, $logo->fresh(), new UploadedFile($brief, 'logo-brief.txt', 'text/plain', null, true));
        } finally {
            @unlink($brief);
        }

        $this->info('Added the "Site launch" project with '.$board->tasks()->count().' cards.');

        return self::SUCCESS;
    }
}
