<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A card. An active task belongs to exactly one column; it is complete while
 * it sits in the board's completion column. Written only by the actions.
 */
class Task extends Model
{
    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'due_on' => 'date:Y-m-d',
            'completed_at' => 'datetime',
            'archived_at' => 'datetime',
            'position' => 'integer',
            'version' => 'integer',
            'reopen_count' => 'integer',
        ];
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    public function column(): BelongsTo
    {
        return $this->belongsTo(BoardColumn::class, 'column_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'task_labels')->orderBy('name');
    }

    public function checklist(): HasMany
    {
        return $this->hasMany(ChecklistItem::class)->orderBy('position')->orderBy('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->orderBy('created_at')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TaskEvent::class)->orderBy('id');
    }

    public function repeat(): HasOne
    {
        return $this->hasOne(TaskRepeat::class);
    }

    /** The earlier occurrence this card was created from by a repeat rule. */
    public function repeatedFrom(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'repeated_from_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(TaskFile::class)->orderBy('id');
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isComplete(): bool
    {
        return $this->completed_at !== null;
    }

    /** Overdue while open and the due date is before today in the project's timezone. */
    public function isOverdue(string $timezone): bool
    {
        return $this->completed_at === null && $this->archived_at === null && $this->due_on !== null
            && $this->due_on->format('Y-m-d') < CarbonImmutable::now($timezone)->format('Y-m-d');
    }
}
