<?php

namespace App\Http\Controllers\TaskFlow;

use App\Actions\TaskFlow\ManageColumns;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Support\CurrentWorkspace;
use App\Support\TaskFlow\ProjectAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ColumnController extends Controller
{
    public function store(Request $request, CurrentWorkspace $current, ProjectAccess $access, ManageColumns $columns, string $board): RedirectResponse
    {
        $board = $this->managed($access, $board);
        $data = $request->validateWithBag('columns', ['title' => ['required', 'string', 'max:80']]);
        try {
            $columns->add($request->user(), $board, trim($data['title']));
        } catch (ValidationException $e) {
            throw $e->errorBag('columns');
        }

        return $this->back($current, $board, 'Column added.');
    }

    public function update(Request $request, CurrentWorkspace $current, ProjectAccess $access, ManageColumns $columns, string $board, string $column): RedirectResponse
    {
        $board = $this->managed($access, $board);
        $column = $this->column($board, $column);
        if ($request->has('direction')) {
            $columns->shift($request->user(), $board, $column, $request->input('direction') === 'left' ? -1 : 1);

            return $this->back($current, $board, 'Column moved.');
        }
        $data = $request->validateWithBag('column'.$column->id, ['title' => ['required', 'string', 'max:80']]);
        $columns->rename($request->user(), $board, $column, trim($data['title']));

        return $this->back($current, $board, 'Column renamed.');
    }

    public function destroy(Request $request, CurrentWorkspace $current, ProjectAccess $access, ManageColumns $columns, string $board, string $column): RedirectResponse
    {
        $board = $this->managed($access, $board);
        $column = $this->column($board, $column);
        $data = $request->validateWithBag('column'.$column->id, ['relocate_to' => ['nullable', 'integer']]);

        try {
            $columns->remove($request->user(), $board, $column, isset($data['relocate_to']) ? (int) $data['relocate_to'] : null);
        } catch (ValidationException $e) {
            throw $e->errorBag('column'.$column->id);
        }

        return $this->back($current, $board, 'Column removed.');
    }

    private function managed(ProjectAccess $access, string $board): Board
    {
        $board = $access->board((int) $board);
        $access->ensureCanManage($board->project);
        $access->ensureWritable($board->project);

        return $board;
    }

    private function column(Board $board, string $column): BoardColumn
    {
        return $board->columns()->whereKey((int) $column)->firstOrFail();
    }

    private function back(CurrentWorkspace $current, Board $board, string $message): RedirectResponse
    {
        return redirect()->to(route('projects.settings', [$current->workspace->slug, $board->project_id]).'#columns')->with('status', $message)->setStatusCode(303);
    }
}
