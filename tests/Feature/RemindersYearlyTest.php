<?php

use App\Livewire\Reminders\Yearly;
use App\Models\User;
use App\Models\YearlyEvent;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

afterEach(function () {
    Carbon::setTestNow();
});

test('the page renders', function () {
    $this->get(route('reminders.yearly'))->assertOk()->assertSee('Yearly events');
});

test('guests are redirected to login', function () {
    auth()->logout();

    $this->get(route('reminders.yearly'))->assertRedirect(route('login'));
});

test('adds an event, with the early reminder on by default', function () {
    Livewire::test(Yearly::class)
        ->set('label', 'Wedding anniversary')
        ->set('date', '2015-07-04')
        ->call('addEvent')
        ->assertHasNoErrors();

    $event = YearlyEvent::where('label', 'Wedding anniversary')->first();

    expect($event)->not->toBeNull()
        ->and($event->date->toDateString())->toBe('2015-07-04')
        ->and($event->remind_before)->toBeTrue()
        ->and($event->is_active)->toBeTrue();
});

test('can add an event without the early reminder', function () {
    Livewire::test(Yearly::class)
        ->set('label', 'Car tax')
        ->set('date', '2026-11-01')
        ->set('remindBefore', false)
        ->call('addEvent')
        ->assertHasNoErrors();

    expect(YearlyEvent::sole()->remind_before)->toBeFalse();
});

test('requires a label and a valid date', function () {
    Livewire::test(Yearly::class)
        ->set('label', '')
        ->set('date', 'not a date')
        ->call('addEvent')
        ->assertHasErrors(['label', 'date']);

    expect(YearlyEvent::count())->toBe(0);
});

test('updates an event', function () {
    $event = YearlyEvent::factory()->create(['label' => 'Bday', 'date' => '1990-01-01', 'remind_before' => true]);

    Livewire::test(Yearly::class)
        ->set("edits.{$event->id}.label", 'Birthday')
        ->set("edits.{$event->id}.date", '1990-01-02')
        ->set("edits.{$event->id}.remind_before", false)
        ->call('updateEvent', $event->id)
        ->assertHasNoErrors();

    $event->refresh();

    expect($event->label)->toBe('Birthday')
        ->and($event->date->toDateString())->toBe('1990-01-02')
        ->and($event->remind_before)->toBeFalse();
});

test('toggling active flips the flag', function () {
    $event = YearlyEvent::factory()->create(['is_active' => true]);

    Livewire::test(Yearly::class)->call('toggleActive', $event->id);
    expect($event->fresh()->is_active)->toBeFalse();

    Livewire::test(Yearly::class)->call('toggleActive', $event->id);
    expect($event->fresh()->is_active)->toBeTrue();
});

test('deletes an event', function () {
    $event = YearlyEvent::factory()->create();

    Livewire::test(Yearly::class)->call('deleteEvent', $event->id);

    expect(YearlyEvent::count())->toBe(0);
});

test('lists active events soonest first, with how far off they are', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-07 12:00:00', 'Europe/London'));

    YearlyEvent::factory()->create(['label' => 'Later in the year', 'date' => '1980-06-01']);
    YearlyEvent::factory()->create(['label' => 'Next week', 'date' => '1980-12-14']);
    YearlyEvent::factory()->inactive()->create(['label' => 'Switched off', 'date' => '1980-12-08']);

    $component = Livewire::test(Yearly::class)->assertSee('in 7 days');

    expect($component->instance()->events->pluck('label')->all())
        ->toBe(['Next week', 'Later in the year', 'Switched off']);
});
