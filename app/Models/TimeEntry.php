<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Time spent on a card. A finished entry has minutes; a running timer has
 * started_at and no minutes yet. Written only by TrackTime.
 */
class TimeEntry extends Model
{
    /** One entry can hold at most a day. */
    public const MAX_MINUTES = 24 * 60;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'spent_on' => 'date:Y-m-d',
            'minutes' => 'integer',
            'started_at' => 'datetime',
            'stopped_at' => 'datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeFinished(Builder $query): Builder
    {
        return $query->whereNotNull('minutes');
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereNull('minutes')->whereNotNull('started_at');
    }

    public function isRunning(): bool
    {
        return $this->minutes === null && $this->started_at !== null;
    }

    /** 0 → "0m", 90 → "1h 30m", 120 → "2h". */
    public static function format(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return match (true) {
            $h === 0 => $m.'m',
            $m === 0 => $h.'h',
            default => $h.'h '.$m.'m',
        };
    }
}
