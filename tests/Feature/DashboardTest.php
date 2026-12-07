<?php

use App\Livewire\Dashboard\Index as Dashboard;
use App\Models\DayHighlight;
use App\Models\User;
use App\Models\YearlyEvent;
use Livewire\Livewire;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('the dashboard shows highlights from a week ago, a month ago and this day in past years', function () {
    $this->actingAs(User::factory()->create());
    $this->travelTo(now()->setDate(2026, 11, 15)->setTime(12, 0));

    DayHighlight::create(['date' => '2026-11-08', 'body' => 'Week-old highlight']);
    DayHighlight::create(['date' => '2026-10-15', 'body' => 'Month-old highlight']);
    DayHighlight::create(['date' => '2025-11-15', 'body' => 'Year-old highlight']);
    DayHighlight::create(['date' => '2026-11-15', 'body' => 'Today highlight']);
    DayHighlight::create(['date' => '2026-11-10', 'body' => 'Unrelated highlight']);

    Livewire::test(Dashboard::class)
        ->assertSeeInOrder(['Your highlights', 'A week ago', 'Week-old highlight', 'A month ago', 'Month-old highlight', '1 year ago', 'Year-old highlight'])
        ->assertDontSee('Today highlight')
        ->assertDontSee('Unrelated highlight');
});

test('the highlights card says when there is nothing to show', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(Dashboard::class)
        ->assertSee('No highlights from a week ago, a month ago or this day in past years yet.');
});

test('several highlights from one day share one card', function () {
    $this->actingAs(User::factory()->create());
    $this->travelTo(now()->setDate(2026, 11, 15)->setTime(12, 0));

    DayHighlight::create(['date' => '2026-11-08', 'body' => 'Morning swim']);
    DayHighlight::create(['date' => '2026-11-08', 'body' => 'Dinner with friends']);

    $memories = Livewire::test(Dashboard::class)
        ->assertSeeInOrder(['A week ago', 'Morning swim', 'Dinner with friends'])
        ->get('highlightMemories');

    expect($memories)->toHaveCount(1)
        ->and($memories[0]['highlights'])->toHaveCount(2);
});

test('the dashboard lists active yearly events in the next 28 days, soonest first', function () {
    $this->actingAs(User::factory()->create());
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));

    YearlyEvent::factory()->create(['label' => 'In four weeks', 'date' => '1980-01-04']);
    YearlyEvent::factory()->create(['label' => 'Today event', 'date' => '1990-12-07']);
    YearlyEvent::factory()->create(['label' => 'Too far off', 'date' => '1980-01-05']);
    YearlyEvent::factory()->create(['label' => 'Already passed', 'date' => '1980-12-06']);
    YearlyEvent::factory()->inactive()->create(['label' => 'Switched off', 'date' => '1980-12-10']);

    $component = Livewire::test(Dashboard::class)
        ->assertSeeInOrder(['Today event', 'In four weeks'])
        ->assertSee('In 28 days')
        ->assertDontSee('Too far off')
        ->assertDontSee('Already passed')
        ->assertDontSee('Switched off');

    expect(array_column($component->instance()->upcomingYearlyEvents, 'days_away'))->toBe([0, 28]);
});

test('the coming up card says when there is nothing to show', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(Dashboard::class)->assertSee('No yearly events in the next 28 days.');
});
