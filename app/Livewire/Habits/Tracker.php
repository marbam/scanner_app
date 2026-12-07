<?php

namespace App\Livewire\Habits;

use App\Livewire\Watching\Today;
use App\Models\HabitActivity;
use App\Models\HabitEntry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Habit tracker')]
class Tracker extends Component
{
    private const WEEKS = 26;

    /**
     * One GitHub-style grid per active activity, shaded in that activity's
     * own color wherever it was completed, plus streak stats.
     *
     * Streaks are worked out over all history, not just the grid's window.
     * The current streak counts back from today, or from yesterday while
     * today hasn't been logged yet, so it doesn't drop to 0 every morning.
     *
     * @return array<int, array{name: string, color: string, weeks: array<int, array<int, array{date: string, filled: bool}>>, current_streak: int, best_streak: int, last_30: int}>
     */
    #[Computed]
    public function activityGrids(): array
    {
        $start = $this->start();
        $today = $this->today();

        $activities = HabitActivity::query()->active()->orderBy('sort_order')->orderBy('name')->get();

        /** @var \Illuminate\Support\Collection<int, array<string, int>> $completedDatesByActivity */
        $completedDatesByActivity = HabitEntry::query()
            ->where('completed', true)
            ->whereIn('habit_activity_id', $activities->modelKeys())
            ->whereDate('date', '<=', $today->toDateString())
            ->get()
            ->groupBy('habit_activity_id')
            ->map(fn (Collection $entries) => $entries
                ->map(fn (HabitEntry $entry) => Carbon::parse($entry->date)->toDateString())
                ->flip()
                ->all())
            ->toBase();

        return $activities->map(function (HabitActivity $activity) use ($start, $today, $completedDatesByActivity) {
            $completedDates = $completedDatesByActivity->get($activity->id, []);

            return [
                'name' => $activity->name,
                'color' => $activity->color,
                'weeks' => $this->buildWeeks($start, fn (string $dateKey) => isset($completedDates[$dateKey])),
                'current_streak' => self::currentStreak($completedDates, $today),
                'best_streak' => self::bestStreak($completedDates),
                'last_30' => self::countSince($completedDates, $today->copy()->subDays(29)),
            ];
        })->all();
    }

    /**
     * A combined GitHub-style grid across every activity, shaded green by
     * that day's total weighted score (lighter for a lower score, darker
     * for a higher one).
     *
     * @return array<int, array<int, array{date: string, intensity: int, score: float}>>
     */
    #[Computed]
    public function summaryGrid(): array
    {
        $start = $this->start();

        $activities = HabitActivity::query()->get()->keyBy('id');

        $scoresByDate = HabitEntry::query()
            ->where('completed', true)
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $this->today()->toDateString())
            ->get()
            ->groupBy(fn (HabitEntry $entry) => Carbon::parse($entry->date)->toDateString())
            ->map(fn (Collection $entries) => (float) $entries->sum(
                fn (HabitEntry $entry) => self::weightFor($activities, $entry->habit_activity_id)
            ));

        $maxScore = $scoresByDate->max() ?: 1.0;

        $weeks = [];
        $cursor = $start->clone();

        for ($week = 0; $week < self::WEEKS; $week++) {
            $days = [];

            for ($day = 0; $day < 7; $day++) {
                $dateKey = $cursor->toDateString();
                $score = $scoresByDate->get($dateKey, 0.0);

                $days[] = [
                    'date' => $dateKey,
                    'score' => $score,
                    'intensity' => $score === 0.0 ? 0 : max(1, (int) ceil(($score / $maxScore) * 4)),
                ];

                $cursor->addDay();
            }

            $weeks[] = $days;
        }

        return $weeks;
    }

    /**
     * Today's UK date (habits are logged against UK dates by Your Day).
     */
    private function today(): Carbon
    {
        return Carbon::parse(Today::today());
    }

    private function start(): Carbon
    {
        return $this->today()->startOfWeek(Carbon::MONDAY)->subWeeks(self::WEEKS - 1);
    }

    /**
     * @param  array<string, int>  $dates  completed dates as keys
     */
    private static function currentStreak(array $dates, Carbon $today): int
    {
        $day = isset($dates[$today->toDateString()]) ? $today->copy() : $today->copy()->subDay();
        $streak = 0;

        while (isset($dates[$day->toDateString()])) {
            $streak++;
            $day->subDay();
        }

        return $streak;
    }

    /**
     * @param  array<string, int>  $dates  completed dates as keys
     */
    private static function bestStreak(array $dates): int
    {
        $days = array_map('strval', array_keys($dates));
        sort($days);

        $best = 0;
        $run = 0;
        $previous = null;

        foreach ($days as $day) {
            $run = $previous !== null && Carbon::parse($previous)->addDay()->toDateString() === $day ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $day;
        }

        return $best;
    }

    /**
     * @param  array<string, int>  $dates  completed dates as keys
     */
    private static function countSince(array $dates, Carbon $from): int
    {
        $from = $from->toDateString();

        return count(array_filter(array_keys($dates), fn ($day) => (string) $day >= $from));
    }

    /**
     * @param  callable(string): bool  $filledFor
     * @return array<int, array<int, array{date: string, filled: bool}>>
     */
    private function buildWeeks(Carbon $start, callable $filledFor): array
    {
        $weeks = [];
        $cursor = $start->clone();

        for ($week = 0; $week < self::WEEKS; $week++) {
            $days = [];

            for ($day = 0; $day < 7; $day++) {
                $dateKey = $cursor->toDateString();

                $days[] = [
                    'date' => $dateKey,
                    'filled' => $filledFor($dateKey),
                ];

                $cursor->addDay();
            }

            $weeks[] = $days;
        }

        return $weeks;
    }

    /**
     * @param  Collection<int, HabitActivity>  $activities
     */
    private static function weightFor(Collection $activities, int $activityId): float
    {
        $activity = $activities->get($activityId);

        return $activity !== null ? (float) $activity->weight : 0.0;
    }
}
