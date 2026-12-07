<?php

use App\Jobs\SendYearlyEventReminders;
use App\Models\YearlyEvent;
use App\Notifications\YearlyEventDue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config([
        'services.pushover.user_key' => str_repeat('u', 30),
        'services.pushover.token' => 'fake-app-token',
    ]);

    Notification::fake();
});

afterEach(function () {
    Carbon::setTestNow();
});

test('notifies on the day, whatever year the date was entered with', function () {
    Carbon::setTestNow(Carbon::parse('2026-03-14 09:00:00', 'Europe/London'));
    YearlyEvent::factory()->create(['label' => 'Mum\'s birthday', 'date' => '1960-03-14']);

    (new SendYearlyEventReminders)->handle();

    Notification::assertSentOnDemand(YearlyEventDue::class, fn (YearlyEventDue $n) => $n->daysAway === 0
        && $n->event->label === 'Mum\'s birthday'
        && $n->on->toDateString() === '2026-03-14');
    Notification::assertSentOnDemandTimes(YearlyEventDue::class, 1);
});

test('sends the early reminder 28 days before', function () {
    Carbon::setTestNow(Carbon::parse('2026-02-14 09:00:00', 'Europe/London'));
    YearlyEvent::factory()->create(['date' => '1960-03-14']);

    (new SendYearlyEventReminders)->handle();

    Notification::assertSentOnDemand(YearlyEventDue::class, fn (YearlyEventDue $n) => $n->daysAway === 28
        && $n->on->toDateString() === '2026-03-14');
});

test('skips the early reminder when it is turned off, but still notifies on the day', function () {
    Carbon::setTestNow(Carbon::parse('2026-02-14 09:00:00', 'Europe/London'));
    $event = YearlyEvent::factory()->create(['date' => '1960-03-14', 'remind_before' => false]);

    (new SendYearlyEventReminders)->handle();

    Notification::assertNothingSent();

    Carbon::setTestNow(Carbon::parse('2026-03-14 09:00:00', 'Europe/London'));
    (new SendYearlyEventReminders)->handle();

    Notification::assertSentOnDemand(YearlyEventDue::class, fn (YearlyEventDue $n) => $n->event->is($event));
});

test('sends nothing on other days', function () {
    Carbon::setTestNow(Carbon::parse('2026-03-13 09:00:00', 'Europe/London'));
    YearlyEvent::factory()->create(['date' => '1960-03-14']);

    (new SendYearlyEventReminders)->handle();

    Notification::assertNothingSent();
});

test('skips inactive events', function () {
    Carbon::setTestNow(Carbon::parse('2026-03-14 09:00:00', 'Europe/London'));
    YearlyEvent::factory()->inactive()->create(['date' => '1960-03-14']);

    (new SendYearlyEventReminders)->handle();

    Notification::assertNothingSent();
});

test('a 29 February event falls on 28 February in non-leap years', function () {
    Carbon::setTestNow(Carbon::parse('2026-02-28 09:00:00', 'Europe/London'));
    YearlyEvent::factory()->create(['date' => '2000-02-29']);

    (new SendYearlyEventReminders)->handle();

    Notification::assertSentOnDemand(YearlyEventDue::class, fn (YearlyEventDue $n) => $n->daysAway === 0);
});

test('a 29 February event falls on 29 February in leap years', function () {
    Carbon::setTestNow(Carbon::parse('2028-02-28 09:00:00', 'Europe/London'));
    YearlyEvent::factory()->create(['date' => '2000-02-29', 'remind_before' => false]);

    (new SendYearlyEventReminders)->handle();
    Notification::assertNothingSent();

    Carbon::setTestNow(Carbon::parse('2028-02-29 09:00:00', 'Europe/London'));
    (new SendYearlyEventReminders)->handle();
    Notification::assertSentOnDemand(YearlyEventDue::class);
});

test('uses the UK date, not UTC, just after midnight in summer time', function () {
    // 00:30 BST on 14 June is still 13 June in UTC.
    Carbon::setTestNow(Carbon::parse('2026-06-14 00:30:00', 'Europe/London'));
    YearlyEvent::factory()->create(['date' => '1990-06-14']);

    (new SendYearlyEventReminders)->handle();

    Notification::assertSentOnDemand(YearlyEventDue::class, fn (YearlyEventDue $n) => $n->daysAway === 0);
});

test('next occurrence rolls over to next year once the day has passed', function () {
    $event = YearlyEvent::factory()->make(['date' => '1960-03-14']);

    expect($event->nextOccurrence(Carbon::parse('2026-03-14'))->toDateString())->toBe('2026-03-14')
        ->and($event->nextOccurrence(Carbon::parse('2026-03-15'))->toDateString())->toBe('2027-03-14');
});
