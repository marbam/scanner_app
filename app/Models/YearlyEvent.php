<?php

namespace App\Models;

use Database\Factories\YearlyEventFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A date that comes round every year (birthday, anniversary, renewal...).
 * Only the month and day of `date` matter for reminders; the year is kept
 * as entered.
 *
 * @property Carbon $date
 */
class YearlyEvent extends Model
{
    /** @use HasFactory<YearlyEventFactory> */
    use HasFactory;

    /** How far ahead the early reminder goes out, when `remind_before` is on. */
    public const DAYS_BEFORE = 28;

    protected $fillable = [
        'label',
        'date',
        'remind_before',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'remind_before' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<YearlyEvent>  $query
     * @return Builder<YearlyEvent>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Whether the event falls on this calendar day. A 29 February event
     * falls on 28 February in years that aren't leap years.
     */
    public function occursOn(Carbon $day): bool
    {
        return $this->occurrenceIn($day)->toDateString() === $day->toDateString();
    }

    /**
     * The next time the event comes round, on or after `$today`.
     */
    public function nextOccurrence(Carbon $today): Carbon
    {
        $occurrence = $this->occurrenceIn($today);

        return $occurrence->toDateString() < $today->toDateString()
            ? $this->occurrenceIn($today->copy()->addYearNoOverflow())
            : $occurrence;
    }

    /**
     * The event's day in `$reference`'s year, in `$reference`'s timezone.
     */
    private function occurrenceIn(Carbon $reference): Carbon
    {
        $year = $reference->year;
        $month = $this->date->month;
        $day = $this->date->day;

        if ($month === 2 && $day === 29 && ! Carbon::create($year)->isLeapYear()) {
            $day = 28;
        }

        return Carbon::create($year, $month, $day, 0, 0, 0, $reference->getTimezone());
    }
}
