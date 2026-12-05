<?php

namespace App\Livewire\Review;

use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/**
 * Month in review: the Year in review page over the month to date (1st of
 * this month to today) or the last 30 days, including today. UK dates.
 */
#[Title('Month in review')]
class Month extends Index
{
    #[Url]
    public string $period = 'mtd';

    public static function periods(): array
    {
        return ['mtd' => 'Month to date', '30' => 'Last 30 days'];
    }

    public function heading(): string
    {
        return __('Month in review');
    }

    protected function periodStart(Carbon $end): Carbon
    {
        return $this->period === '30' ? $end->copy()->subDays(29) : $end->copy()->startOfMonth();
    }
}
