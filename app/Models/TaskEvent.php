<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a card's history. Written once per successful change. */
class TaskEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** Plain-language summary; values are escaped by Blade when shown. */
    public function summary(): string
    {
        $d = $this->details ?? [];

        return match ($this->event) {
            'created' => 'created the card in '.($d['to'] ?? 'a column'),
            'moved' => 'moved the card from '.($d['from'] ?? '?').' to '.($d['to'] ?? '?'),
            'reordered' => 'reordered the card in '.($d['to'] ?? 'its column'),
            'completed' => 'completed the card',
            'reopened' => 'reopened the card',
            'edited' => 'changed '.implode(', ', $d['fields'] ?? []),
            'assigned' => isset($d['to']) ? 'assigned the card to '.$d['to'] : 'removed the assignee',
            'commented' => 'commented',
            'check_added' => 'added the check “'.($d['label'] ?? '').'”',
            'checked' => 'ticked “'.($d['label'] ?? '').'”',
            'unchecked' => 'unticked “'.($d['label'] ?? '').'”',
            'check_removed' => 'removed the check “'.($d['label'] ?? '').'”',
            'archived' => 'archived the card',
            'restored' => 'restored the card to '.($d['to'] ?? 'the board'),
            'relocated' => 'moved the card from '.($d['from'] ?? '?').' to '.($d['to'] ?? '?').' while removing a column',
            'repeat_set' => 'set the repeat: '.($d['rule'] ?? ''),
            'repeat_removed' => 'stopped the card repeating',
            'repeat_next' => 'created the next occurrence, due '.($d['to'] ?? '?'),
            'repeat_ended' => 'completed the last occurrence; the repeat has ended',
            'repeated' => 'created the card from the repeat rule in '.($d['to'] ?? 'a column'),
            'file_added' => 'added the file “'.($d['file'] ?? '').'”',
            'file_removed' => 'removed the file “'.($d['file'] ?? '').'”',
            default => str_replace('_', ' ', $this->event),
        };
    }
}
