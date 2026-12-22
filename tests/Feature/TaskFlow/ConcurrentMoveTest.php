<?php

namespace Tests\Feature\TaskFlow;

use App\Actions\TaskFlow\MoveTask;
use App\Models\Task;
use App\Models\TaskEvent;
use App\Models\User;
use App\Support\TaskFlow\StaleBoard;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/**
 * A06-T01 under real concurrency, on MySQL or MariaDB: two processes move
 * different cards from the same board revision at the same moment. The board
 * row lock lets one commit; the other sees the new revision and writes nothing.
 */
class ConcurrentMoveTest extends TestCase
{
    use BuildsProjects;

    public function test_two_simultaneous_moves_from_the_same_revision_produce_one_winner(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) || ! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs MySQL or MariaDB and the pcntl extension.');
        }

        // Children see only committed rows, so this test commits its fixtures and cleans up after itself.
        Artisan::call('migrate:fresh');
        try {
            $this->race();
        } finally {
            Artisan::call('migrate:fresh');
        }
    }

    private function race(): void
    {
        $project = $this->project();
        $cards = [$this->card($project, 'A'), $this->card($project, 'B')];
        $people = [$project->workspace->owner, $this->teammate($project)];
        $done = $this->col($project, 'Done')->id;
        $board = $this->boardOf($project);
        $start = $board->revision;
        $events = TaskEvent::query()->count();
        $results = sys_get_temp_dir().'/taskflow-race-'.getmypid();
        @mkdir($results);

        // Hold the board row so both children queue on the same lock, then release them together.
        $holder = $this->freshConnection('race_holder');
        $holder->beginTransaction();
        $holder->select('SELECT id FROM boards WHERE id = ? FOR UPDATE', [$board->id]);

        $children = [];
        foreach ($cards as $i => $card) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                $this->runChild($i, $people[$i]->id, $card->id, $done, $start, $results);
            }
            $children[] = $pid;
        }

        usleep(500_000);
        $holder->commit();
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $outcomes = [];
        foreach (array_keys($cards) as $i) {
            $outcomes[] = trim((string) @file_get_contents("$results/$i"));
            @unlink("$results/$i");
        }
        @rmdir($results);
        sort($outcomes);

        $this->assertSame(['moved', 'stale'], $outcomes);
        $this->assertSame($start + 1, $board->fresh()->revision);
        $this->assertSame(1, Task::query()->where('column_id', $done)->count());
        $this->assertSame(1, Task::query()->where('column_id', $done)->whereNotNull('completed_at')->count());
        $this->assertSame($events + 2, TaskEvent::query()->count(), 'One "moved" and one "completed" line, for the winner only.');
    }

    private function runChild(int $index, int $userId, int $taskId, int $columnId, int $revision, string $results): never
    {
        // The child must not touch the parent's connection: use a new one, then exit without cleanup.
        $connection = $this->freshConnection('race_child_'.$index);
        DB::setDefaultConnection($connection->getName());

        try {
            app(MoveTask::class)->handle(User::query()->findOrFail($userId), Task::query()->findOrFail($taskId), $columnId, null, $revision);
            $outcome = 'moved';
        } catch (StaleBoard) {
            $outcome = 'stale';
        } catch (\Throwable $e) {
            $outcome = 'error: '.$e->getMessage();
        }

        file_put_contents("$results/$index", $outcome);
        posix_kill(posix_getpid(), SIGKILL);
        exit(1);
    }

    private function freshConnection(string $name): Connection
    {
        config(["database.connections.$name" => config('database.connections.'.config('database.default'))]);

        return DB::connection($name);
    }
}
