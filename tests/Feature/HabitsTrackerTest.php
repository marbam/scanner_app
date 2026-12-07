<?php

use App\Livewire\Habits\Tracker;
use App\Models\HabitActivity;
use App\Models\HabitEntry;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('shows a grid per active activity', function () {
    HabitActivity::factory()->create(['name' => 'Reading']);
    HabitActivity::factory()->archived()->create(['name' => 'Retired habit']);

    Livewire::test(Tracker::class)
        ->assertSee('Reading')
        ->assertDontSee('Retired habit');
});

test('marks a completed day filled in its own activity\'s grid', function () {
    $reading = HabitActivity::factory()->create(['name' => 'Reading', 'color' => '#22c55e', 'weight' => 1]);
    $running = HabitActivity::factory()->create(['name' => 'Running', 'color' => '#3b82f6', 'weight' => 3]);

    HabitEntry::factory()->for($reading, 'activity')->create(['date' => today(), 'completed' => true]);

    $grids = Livewire::test(Tracker::class)->instance()->activityGrids();

    $readingCell = collect($grids[0]['weeks'])->flatten(1)->firstWhere('date', today()->toDateString());
    $runningCell = collect($grids[1]['weeks'])->flatten(1)->firstWhere('date', today()->toDateString());

    expect($readingCell['filled'])->toBeTrue();
    expect($runningCell['filled'])->toBeFalse();
});

test('the overall grid shades today by the combined weighted score', function () {
    $reading = HabitActivity::factory()->create(['weight' => 1]);
    $running = HabitActivity::factory()->create(['weight' => 3]);

    HabitEntry::factory()->for($reading, 'activity')->create(['date' => today(), 'completed' => true]);
    HabitEntry::factory()->for($running, 'activity')->create(['date' => today(), 'completed' => true]);

    $summaryGrid = Livewire::test(Tracker::class)->instance()->summaryGrid();
    $todayCell = collect($summaryGrid)->flatten(1)->firstWhere('date', today()->toDateString());

    expect($todayCell['score'])->toBe(4.0);
    expect($todayCell['intensity'])->toBe(4);
});

test('a day with no entries is not shaded in the overall grid', function () {
    HabitActivity::factory()->create();

    $summaryGrid = Livewire::test(Tracker::class)->instance()->summaryGrid();
    $emptyDayCell = collect($summaryGrid)->flatten(1)->first();

    expect($emptyDayCell['intensity'])->toBe(0);
    expect($emptyDayCell['score'])->toBe(0.0);
});

test('streaks count back from today, or from yesterday while today is not logged yet', function () {
    $this->travelTo(now('Europe/London')->setDate(2026, 12, 7)->setTime(12, 0));
    $habit = HabitActivity::factory()->create(['name' => 'Alcohol free day']);

    // A 3-day run back in October, then 5 days running up to yesterday.
    foreach (['2026-10-01', '2026-10-02', '2026-10-03', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06'] as $date) {
        HabitEntry::factory()->for($habit, 'activity')->create(['date' => $date, 'completed' => true]);
    }
    // An unticked entry doesn't count.
    HabitEntry::factory()->for($habit, 'activity')->create(['date' => '2026-12-01', 'completed' => false]);

    $grid = Livewire::test(Tracker::class)->instance()->activityGrids()[0];

    expect($grid['current_streak'])->toBe(5)
        ->and($grid['best_streak'])->toBe(5)
        ->and($grid['last_30'])->toBe(5);

    HabitEntry::factory()->for($habit, 'activity')->create(['date' => '2026-12-07', 'completed' => true]);

    $grid = Livewire::test(Tracker::class)->instance()->activityGrids()[0];

    expect($grid['current_streak'])->toBe(6)
        ->and($grid['best_streak'])->toBe(6)
        ->and($grid['last_30'])->toBe(6);
});

test('a gap before yesterday ends the current streak, but the best one is kept', function () {
    $this->travelTo(now('Europe/London')->setDate(2026, 12, 7)->setTime(12, 0));
    $habit = HabitActivity::factory()->create();

    foreach (['2026-11-01', '2026-11-02', '2026-11-03', '2026-11-04', '2026-12-05'] as $date) {
        HabitEntry::factory()->for($habit, 'activity')->create(['date' => $date, 'completed' => true]);
    }

    Livewire::test(Tracker::class)
        ->assertSee('Current streak')
        ->assertSee('0 days')
        ->assertSee('4 days')
        ->assertSee('1/30');
});
