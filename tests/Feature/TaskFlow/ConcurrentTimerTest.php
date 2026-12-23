<?php

namespace Tests\Feature\TaskFlow;

use App\Actions\TaskFlow\TrackTime;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/**
 * One running timer per person, under real concurrency on MySQL or MariaDB:
 * two tabs start timers on two cards at the same moment. The user row lock
 * makes them run one after the other, so exactly one timer is left running.
 */
class ConcurrentTimerTest extends TestCase
{
    use BuildsProjects;

    public function test_two_simultaneous_starts_leave_one_running_timer(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) || ! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs MySQL or MariaDB and the pcntl extension.');
        }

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
        $person = $this->teammate($project);
        $results = sys_get_temp_dir().'/taskflow-timer-race-'.getmypid();
        @mkdir($results);

        $holder = $this->freshConnection('timer_holder');
        $holder->beginTransaction();
        $holder->select('SELECT id FROM users WHERE id = ? FOR UPDATE', [$person->id]);

        $children = [];
        foreach ($cards as $i => $card) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                $this->runChild($i, $person->id, $card->id, $results);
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

        $this->assertSame(['started', 'started'], $outcomes);
        $this->assertSame(1, TimeEntry::query()->running()->where('user_id', $person->id)->count());
        $this->assertSame(2, TimeEntry::query()->where('user_id', $person->id)->count(), 'The first timer was stopped, not lost.');
    }

    private function runChild(int $index, int $userId, int $taskId, string $results): never
    {
        $connection = $this->freshConnection('timer_child_'.$index);
        DB::setDefaultConnection($connection->getName());

        try {
            app(TrackTime::class)->start(User::query()->findOrFail($userId), Task::query()->findOrFail($taskId));
            $outcome = 'started';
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
