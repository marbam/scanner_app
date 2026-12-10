<?php

namespace App\Livewire\Dashboard;

use App\Livewire\Watching\Today;
use App\Models\Alert;
use App\Models\DayHighlight;
use App\Models\FacebookPost;
use App\Models\PlanningApplication;
use App\Models\Tweet;
use App\Models\WishlistGame;
use App\Models\YearlyEvent;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Dashboard')]
class Index extends Component
{
    /** How many wishlist deals the dashboard card lists. */
    public const TOP_DEALS = 3;

    /**
     * Highlights from a week ago, a month ago, and this day in earlier years,
     * newest first. Dates are UK dates, the same as Your Day writes them.
     *
     * One item per day, with that day's highlights in the order they were
     * added. `when` says which of those days it is, for the view's label.
     *
     * @return list<array{when: 'week'|'month'|'years', years_ago: int, date: CarbonInterface, highlights: list<DayHighlight>}>
     */
    #[Computed]
    public function highlightMemories(): array
    {
        $today = Carbon::parse(Today::today());
        $weekAgo = $today->copy()->subWeek()->toDateString();
        $monthAgo = $today->copy()->subMonthNoOverflow()->toDateString();

        $highlights = DayHighlight::query()
            ->where(fn (Builder $query) => $query
                ->whereDate('date', $weekAgo)
                ->orWhereDate('date', $monthAgo)
                ->orWhere(fn (Builder $query) => $query
                    ->whereMonth('date', $today->month)
                    ->whereDay('date', $today->day)
                    ->whereDate('date', '<', $today->toDateString())))
            ->orderByDesc('date')
            ->orderBy('id')
            ->get();

        $memories = [];

        foreach ($highlights->groupBy(fn (DayHighlight $highlight) => $highlight->date->toDateString()) as $date => $dayHighlights) {
            $day = $dayHighlights->firstOrFail()->date;

            $memories[] = [
                'when' => match ((string) $date) {
                    $weekAgo => 'week',
                    $monthAgo => 'month',
                    default => 'years',
                },
                'years_ago' => $today->year - $day->year,
                'date' => $day,
                'highlights' => array_values($dayHighlights->all()),
            ];
        }

        return $memories;
    }

    /**
     * Active yearly events coming up within YearlyEvent::DAYS_BEFORE days
     * (today included), soonest first, using UK dates.
     *
     * @return list<array{event: YearlyEvent, on: Carbon, days_away: int}>
     */
    #[Computed]
    public function upcomingYearlyEvents(): array
    {
        $today = Carbon::today('Europe/London');

        $upcoming = [];

        foreach (YearlyEvent::active()->orderBy('label')->get() as $event) {
            $on = $event->nextOccurrence($today);
            $daysAway = (int) round($today->diffInDays($on));

            if ($daysAway <= YearlyEvent::DAYS_BEFORE) {
                $upcoming[] = ['event' => $event, 'on' => $on, 'days_away' => $daysAway];
            }
        }

        // usort is stable, so events on the same day stay in label order.
        usort($upcoming, fn (array $a, array $b) => $a['days_away'] <=> $b['days_away']);

        return $upcoming;
    }

    /**
     * @return array<int, array<int, FacebookPost>>
     */
    #[Computed]
    public function facebookMemoriesByYear(): array
    {
        $posts = FacebookPost::query()
            ->whereMonth('posted_at', now()->month)
            ->whereDay('posted_at', now()->day)
            ->orderByDesc('posted_at')
            ->get();

        $byYear = [];

        foreach ($posts as $post) {
            $byYear[$post->posted_at->year][] = $post;
        }

        krsort($byYear);

        return $byYear;
    }

    /**
     * @return array<int, array<int, Tweet>>
     */
    #[Computed]
    public function twitterMemoriesByYear(): array
    {
        $tweets = Tweet::query()
            ->whereMonth('posted_at', now()->month)
            ->whereDay('posted_at', now()->day)
            ->orderByDesc('posted_at')
            ->get();

        $byYear = [];

        foreach ($tweets as $tweet) {
            $byYear[$tweet->posted_at->year][] = $tweet;
        }

        krsort($byYear);

        return $byYear;
    }

    /**
     * @return Collection<int, PlanningApplication>
     */
    #[Computed]
    public function recentAdverts(): Collection
    {
        return PlanningApplication::query()
            ->where('created_at', '>=', now()->subDay())
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * A summary of wishlist deals rather than a list: in a big Steam sale
     * most of the wishlist can be on sale at once. Counts plus the top few
     * (all-time lows first, then the biggest cut); the deals page has the rest.
     *
     * @return array{wishlist: int, on_sale: int, lows: int, top: Collection<int, WishlistGame>}
     */
    #[Computed]
    public function wishlistDeals(): array
    {
        return [
            'wishlist' => WishlistGame::count(),
            'on_sale' => WishlistGame::onSale()->count(),
            'lows' => WishlistGame::atLow()->count(),
            'top' => WishlistGame::onSale()->bestDealsFirst()->limit(self::TOP_DEALS)->get(),
        ];
    }

    /**
     * @return Collection<int, Alert>
     */
    #[Computed]
    public function recentAlerts(): Collection
    {
        return Alert::query()
            ->with('interest')
            ->where('detected_at', '>=', now()->subDay())
            ->orderByDesc('detected_at')
            ->get();
    }
}
