<?php

use App\Livewire\Review\Index as Review;
use App\Livewire\Review\Month;
use App\Models\Book;
use App\Models\BookEntry;
use App\Models\SteamGame;
use App\Models\SteamGamePlay;
use App\Models\User;
use App\Models\WatchEntry;
use App\Models\WatchTitle;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    // 5 December 2026: month to date is 1–5 Dec, the last 30 days start 6 Nov.
    $this->travelTo(now()->setDate(2026, 12, 5)->setTime(12, 0));
});

test('guests are redirected and the page loads on the month to date', function () {
    $this->get(route('review.month'))->assertOk()->assertSee('Month in review')->assertSee('Month to date')->assertSee('Last 30 days');

    auth()->logout();
    $this->get(route('review.month'))->assertRedirect(route('login'));

    Livewire::test(Month::class)
        ->assertSet('period', 'mtd')
        ->assertSet('range', ['start' => '2026-12-01', 'end' => '2026-12-05', 'days' => 5])
        ->assertSee('1 Dec 2026 – 5 Dec 2026');
});

test('the period can be switched to the last 30 days, and bad values fall back', function () {
    Livewire::test(Month::class)
        ->call('setPeriod', '30')
        ->assertSet('range', ['start' => '2026-11-06', 'end' => '2026-12-05', 'days' => 30])
        ->call('setPeriod', 'ytd') // a Year in review period isn't valid here
        ->assertSet('period', '30');

    Livewire::withQueryParams(['period' => '365'])->test(Month::class)->assertSet('period', 'mtd');
    Livewire::withQueryParams(['period' => '30'])->test(Month::class)->assertSet('period', '30');
});

test('the month to date on the 1st is just that day', function () {
    $this->travelTo(now()->setDate(2026, 12, 1)->setTime(0, 30));

    Livewire::test(Month::class)->assertSet('range', ['start' => '2026-12-01', 'end' => '2026-12-01', 'days' => 1]);
});

test('the sections only count data in the chosen period', function () {
    $show = WatchTitle::factory()->tv()->create(['title' => 'Slow Horses']);
    $film = WatchTitle::factory()->create(['title' => 'Heat']);

    WatchEntry::factory()->for($show, 'title')->create(['watched_on' => '2026-12-02', 'location' => null]);
    WatchEntry::factory()->for($film, 'title')->create(['watched_on' => '2026-11-20']);
    WatchEntry::factory()->for($film, 'title')->create(['watched_on' => '2026-10-01']); // outside both

    $game = SteamGame::factory()->create(['name' => 'Hades']);
    SteamGamePlay::create(['steam_game_id' => $game->id, 'played_on' => '2026-12-03', 'minutes' => 50]);
    SteamGamePlay::create(['steam_game_id' => $game->id, 'played_on' => '2026-11-10', 'minutes' => 100]);

    BookEntry::factory()->create(['read_on' => '2026-11-30']);

    $month = Livewire::test(Month::class);

    expect($month->instance()->watching['shows']->pluck('title')->all())->toBe(['Slow Horses'])
        ->and($month->instance()->watching['films'])->toHaveCount(0)
        ->and($month->instance()->watching['coverage'])->toBe(['days' => 5, 'from' => '2026-12-01'])
        ->and($month->instance()->games['minutes'])->toBe(50)
        ->and($month->instance()->books['days'])->toBe(0);

    $month->assertSee('Data for 5 of 5 days');

    $thirty = Livewire::test(Month::class)->call('setPeriod', '30')->instance();

    expect($thirty->watching['films']->pluck('title')->all())->toBe(['Heat'])
        ->and($thirty->games['minutes'])->toBe(150)
        // The play log starts 10 Nov, so 26 days of data to 5 Dec.
        ->and($thirty->games['coverage'])->toBe(['days' => 26, 'from' => '2026-11-10'])
        ->and($thirty->books['days'])->toBe(1);
});

test('the year and month pages link to each other', function () {
    Livewire::test(Month::class)->assertSeeHtml(e(route('review')));
    Livewire::test(Review::class)->assertSeeHtml(e(route('review.month')))->assertSee('Year in review');
});

test('the chosen period button is highlighted, including numeric ones like 30 and 365', function () {
    // PHP turns array keys like '30' into ints, which once broke the
    // "is this the chosen period?" check in the view.
    $selected = function (string $html, string $key): bool {
        preg_match('/<button[^>]*wire:key="period-'.$key.'"[^>]*class="([^"]*)"/s', $html, $m);

        return str_contains($m[1] ?? '', 'bg-zinc-800');
    };

    $month = Livewire::test(Month::class)->call('setPeriod', '30');
    expect($selected($month->html(), '30'))->toBeTrue()
        ->and($selected($month->html(), 'mtd'))->toBeFalse();

    $year = Livewire::test(Review::class)->call('setPeriod', '365');
    expect($selected($year->html(), '365'))->toBeTrue()
        ->and($selected($year->html(), 'ytd'))->toBeFalse();
});

test('shows, films and books are listed with their small poster or cover images', function () {
    $show = WatchTitle::factory()->tv()->create(['title' => 'Slow Horses', 'poster_path' => '/slow-horses.jpg']);
    $film = WatchTitle::factory()->create(['title' => 'Heat', 'poster_path' => '/heat.jpg']);
    $noPoster = WatchTitle::factory()->create(['title' => 'Obscure Film', 'poster_path' => null]);
    $book = Book::factory()->create(['title' => 'Piranesi', 'cover_id' => 12345]);

    WatchEntry::factory()->for($show, 'title')->create(['watched_on' => '2026-12-02', 'location' => null]);
    WatchEntry::factory()->for($film, 'title')->create(['watched_on' => '2026-12-03']);
    WatchEntry::factory()->for($noPoster, 'title')->create(['watched_on' => '2026-12-04']);
    BookEntry::factory()->for($book)->create(['read_on' => '2026-12-04']);

    Livewire::test(Month::class)
        ->assertSeeHtml('https://image.tmdb.org/t/p/w92/slow-horses.jpg')
        ->assertSeeHtml('https://image.tmdb.org/t/p/w92/heat.jpg')
        ->assertSeeHtml('https://covers.openlibrary.org/b/id/12345-S.jpg')
        ->assertSeeHtml('loading="lazy"')
        ->assertSee('Obscure Film')
        ->assertSee('This product uses the TMDB API but is not endorsed or certified by TMDB.');
});
