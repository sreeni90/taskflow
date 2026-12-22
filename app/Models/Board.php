<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Board extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'done_column_id' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function columns(): HasMany
    {
        return $this->hasMany(BoardColumn::class)->orderBy('position')->orderBy('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function activeTasks(): HasMany
    {
        return $this->tasks()->whereNull('archived_at')->orderBy('position')->orderBy('id');
    }

    public function isDoneColumn(BoardColumn|int|null $column): bool
    {
        $id = $column instanceof BoardColumn ? $column->getKey() : $column;

        return $id !== null && (int) $id === (int) $this->done_column_id;
    }
}
