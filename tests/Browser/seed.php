<?php

// Demo data for the browser pass (tests/Browser/run.mjs): the built-in demo
// project plus a card with a long title and a long label. Run after
// `starter:install`: php tests/Browser/seed.php

use App\Actions\TaskFlow\CreateTask;
use App\Actions\TaskFlow\ManageLabels;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$owner = User::query()->where('email', 'owner@example.org')->firstOrFail();
$workspace = $owner->workspaces()->firstOrFail();
Artisan::call('taskflow:demo', ['workspace' => $workspace->slug]);

$project = $workspace->projects()->orderBy('id')->firstOrFail();
$board = $project->board;
app(ManageLabels::class)->add($owner, $project, 'Accessibility review, seed library');
app(CreateTask::class)->handle($owner, $board, [
    'column_id' => $board->columns()->orderBy('position')->value('id'),
    'title' => 'Restore the volunteer rota from last season’s backup onto the new hosting account before the spring planting weekend',
    'assignee_id' => $owner->id,
]);

echo "Seeded the demo project.\n";
