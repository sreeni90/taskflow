<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A repeat rule. It sits on the open occurrence of a repeating card and moves
 * to the next occurrence when that card is completed.
 */
class TaskRepeat extends Model
{
    public const FREQUENCIES = ['daily' => 'day', 'weekly' => 'week', 'monthly' => 'month', 'yearly' => 'year'];

    public const MAX_EVERY = 99;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ends_on' => 'date:Y-m-d', 'every' => 'integer'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** "Repeats every 2 weeks, until 30 Jun 2027". */
    public function describe(): string
    {
        $unit = self::FREQUENCIES[$this->frequency] ?? 'week';
        $text = $this->every === 1 ? 'Repeats every '.$unit : 'Repeats every '.$this->every.' '.str($unit)->plural();

        return $this->ends_on ? $text.', until '.$this->ends_on->format('j M Y') : $text;
    }

    /** Short form for the board card: "Weekly", "Every 3 days". */
    public function short(): string
    {
        if ($this->every === 1) {
            return ucfirst($this->frequency === 'daily' ? 'daily' : $this->frequency);
        }

        return 'Every '.$this->every.' '.str(self::FREQUENCIES[$this->frequency] ?? 'week')->plural();
    }

    /**
     * The due date of the next occurrence. Steps are counted from the base
     * date, so a card due on 31 January becomes 28 February and then
     * 31 March, not 28 March. A late completion skips past dates up to today,
     * so finishing late does not leave a trail of overdue copies.
     */
    public function nextDue(CarbonImmutable $base, CarbonImmutable $today): CarbonImmutable
    {
        $base = $base->startOfDay();
        $today = $today->startOfDay();
        $step = 1;
        do {
            $n = $this->every * $step;
            $next = match ($this->frequency) {
                'daily' => $base->addDays($n),
                'weekly' => $base->addWeeks($n),
                'monthly' => $base->addMonthsNoOverflow($n),
                default => $base->addYearsNoOverflow($n),
            };
            $step++;
        } while ($next->lt($today) && $step < 100000);

        return $next;
    }
}
