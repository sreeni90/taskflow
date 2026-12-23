<?php

namespace App\Http\Controllers\TaskFlow;

use App\Actions\TaskFlow\RepeatTask;
use App\Http\Controllers\Controller;
use App\Models\TaskRepeat;
use App\Support\CurrentWorkspace;
use App\Support\TaskFlow\ProjectAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RepeatController extends Controller
{
    public function update(Request $request, CurrentWorkspace $current, ProjectAccess $access, RepeatTask $repeats, string $task): RedirectResponse
    {
        $task = $access->task((int) $task);
        $access->ensureWritable($task->board->project);
        $data = $request->validateWithBag('repeat', [
            'frequency' => ['required', Rule::in(['none', ...array_keys(TaskRepeat::FREQUENCIES)])],
            'every' => ['nullable', 'integer', 'min:1', 'max:'.TaskRepeat::MAX_EVERY],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'every.min' => 'Choose a number from 1 to '.TaskRepeat::MAX_EVERY.'.',
            'every.max' => 'Choose a number from 1 to '.TaskRepeat::MAX_EVERY.'.',
            'every.integer' => 'Choose a whole number from 1 to '.TaskRepeat::MAX_EVERY.'.',
        ], ['frequency' => 'repeat', 'ends_on' => 'last date']);

        try {
            $rule = $repeats->set($request->user(), $task, $data);
        } catch (ValidationException $e) {
            throw $e->errorBag('repeat');
        }

        return redirect()->to(route('tasks.show', [$current->workspace->slug, $task->id]).'#repeat')
            ->with('status', $rule ? $rule->describe().'.' : 'The card no longer repeats.')->setStatusCode(303);
    }
}
