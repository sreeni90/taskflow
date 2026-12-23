<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Hidden(['disk_path'])]
class Attachment extends Model
{
    protected $guarded = ['id'];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Set when the file belongs to a TaskFlow card; such files open only through the card. */
    public function taskFile(): HasOne
    {
        return $this->hasOne(TaskFile::class);
    }

    /** Workspace files that are not tied to a card. */
    public function scopeWorkspaceOnly(Builder $query): Builder
    {
        return $query->whereDoesntHave('taskFile');
    }
}
