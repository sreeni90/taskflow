<?php

namespace Tests\Feature\TaskFlow;

use App\Actions\TaskFlow\TaskFiles;
use App\Enums\Role;
use App\Models\Attachment;
use App\Models\TaskFile;
use App\Support\TaskFlow\UploadLimit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/** 0.2.0: private files on cards, open only to people on the project. */
class TaskFilesTest extends TestCase
{
    use BuildsProjects, RefreshDatabase;

    public function test_a_project_member_adds_downloads_and_removes_a_card_file(): void
    {
        $project = $this->project();
        $designer = $this->teammate($project);
        $task = $this->card($project, 'Logo');
        $ws = $project->workspace->slug;

        $this->actingAs($designer)->post(route('tasks.files.store', [$ws, $task->id]), [
            'file' => UploadedFile::fake()->createWithContent('brief.txt', "Use the green\n"),
        ])->assertStatus(303)->assertSessionHas('status', 'Added “brief.txt”.');

        $file = TaskFile::query()->with('attachment')->sole();
        $this->assertSame('clean', $file->attachment->state);
        $this->assertStringStartsWith('workspaces/'.$project->workspace_id.'/', $file->attachment->disk_path);
        Storage::disk('local')->assertExists($file->attachment->disk_path);

        $page = $this->get(route('tasks.show', [$ws, $task->id]));
        $page->assertOk()->assertSee('brief.txt')->assertSee('added the file “brief.txt”', false);
        $this->get(route('boards.show', [$ws, $task->board_id]))->assertSee('1 file');

        $download = $this->get(route('tasks.files.download', [$ws, $task->id, $file->id]));
        $download->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));
        $this->assertSame("Use the green\n", $download->streamedContent());

        $path = $file->attachment->disk_path;
        $this->delete(route('tasks.files.destroy', [$ws, $task->id, $file->id]))->assertStatus(303);
        $this->assertSame(0, TaskFile::query()->count());
        $this->assertSame(0, Attachment::query()->count());
        Storage::disk('local')->assertMissing($path);
        $this->get(route('tasks.show', [$ws, $task->id]))->assertSee('removed the file “brief.txt”', false);
    }

    public function test_workspace_members_off_the_project_cannot_reach_card_files_by_any_route(): void
    {
        $project = $this->project();
        $task = $this->card($project, 'Contract');
        $ws = $project->workspace->slug;
        $file = app(TaskFiles::class)->add($project->workspace->owner, $task, UploadedFile::fake()->createWithContent('terms.txt', 'secret terms'));
        $outsider = $this->memberOf($project->workspace, Role::Manager);

        $this->actingAs($outsider)->get(route('tasks.files.download', [$ws, $task->id, $file->id]))->assertNotFound();
        $this->delete(route('tasks.files.destroy', [$ws, $task->id, $file->id]))->assertNotFound();
        $this->post(route('tasks.files.store', [$ws, $task->id]), ['file' => UploadedFile::fake()->createWithContent('x.txt', 'x')])->assertNotFound();

        // The workspace Files page and its download route leave card files out.
        $this->get(route('files.index', $ws))->assertOk()->assertDontSee('terms.txt');
        $this->get(route('files.download', [$ws, $file->attachment_id]))->assertNotFound();
        $this->delete(route('files.destroy', [$ws, $file->attachment_id]))->assertNotFound();
        $this->assertSame(1, TaskFile::query()->count());
    }

    public function test_a_file_id_from_another_card_is_not_found(): void
    {
        $project = $this->project();
        $ws = $project->workspace->slug;
        $one = $this->card($project, 'One');
        $two = $this->card($project, 'Two');
        $file = app(TaskFiles::class)->add($project->workspace->owner, $one, UploadedFile::fake()->createWithContent('a.txt', "plain notes\n"));

        $this->actingAs($project->workspace->owner)->get(route('tasks.files.download', [$ws, $two->id, $file->id]))->assertNotFound();
    }

    public function test_only_the_uploader_or_a_project_manager_removes_a_file(): void
    {
        $project = $this->project();
        $ws = $project->workspace->slug;
        $task = $this->card($project, 'Logo');
        $uploader = $this->teammate($project);
        $other = $this->teammate($project);
        $file = app(TaskFiles::class)->add($uploader, $task, UploadedFile::fake()->createWithContent('a.txt', "plain notes\n"));

        $this->actingAs($other)->delete(route('tasks.files.destroy', [$ws, $task->id, $file->id]))->assertForbidden();
        $this->actingAs($project->workspace->owner)->delete(route('tasks.files.destroy', [$ws, $task->id, $file->id]))->assertStatus(303);
        $this->assertSame(0, TaskFile::query()->count());
    }

    public function test_unsafe_and_oversized_files_are_rejected_and_nothing_is_kept(): void
    {
        $project = $this->project();
        $ws = $project->workspace->slug;
        $task = $this->card($project, 'Logo');
        $this->actingAs($project->workspace->owner);

        foreach ([
            UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'),
            UploadedFile::fake()->createWithContent('fake.png', '<?php system($_GET["c"]); ?>'),
            UploadedFile::fake()->createWithContent('notes.txt', '<script>alert(1)</script>'),
            UploadedFile::fake()->create('huge.pdf', UploadLimit::kilobytes() + 10, 'application/pdf'),
        ] as $bad) {
            $this->post(route('tasks.files.store', [$ws, $task->id]), ['file' => $bad])->assertSessionHasErrors('file', null, 'file');
        }
        $this->assertSame(0, TaskFile::query()->count());
        $this->assertSame(0, Attachment::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('workspaces'));
    }

    public function test_archived_cards_take_no_new_files_and_a_card_holds_a_limited_number(): void
    {
        $project = $this->project();
        $owner = $project->workspace->owner;
        $task = $this->card($project, 'Photos');

        for ($i = 0; $i < TaskFiles::MAX_PER_CARD; $i++) {
            app(TaskFiles::class)->add($owner, $task, UploadedFile::fake()->createWithContent("n$i.txt", "n$i"));
        }
        try {
            app(TaskFiles::class)->add($owner, $task, UploadedFile::fake()->createWithContent('extra.txt', 'x'));
            $this->fail('The card took one file too many.');
        } catch (ValidationException) {
        }
        $this->assertSame(TaskFiles::MAX_PER_CARD, Attachment::query()->count());

        $archived = $this->card($project, 'Old');
        $archived->forceFill(['archived_at' => now()])->save();
        $this->expectException(ValidationException::class);
        app(TaskFiles::class)->add($owner, $archived, UploadedFile::fake()->createWithContent('late.txt', 'x'));
    }

    public function test_the_upload_limit_follows_the_lowest_of_the_app_and_php_settings(): void
    {
        $this->assertSame(2 * 1024 * 1024, UploadLimit::bytes('2M'));
        $this->assertSame(512 * 1024, UploadLimit::bytes('512k'));
        $this->assertSame(0, UploadLimit::bytes('0'));
        config(['starter.uploads.max_kilobytes' => 1]);
        $this->assertSame(1, UploadLimit::kilobytes());
        $this->assertSame('1 KB', UploadLimit::label());
    }
}
