<?php

use App\Jobs\CheckComedyFestivalLineup;
use App\Models\Interest;
use App\Notifications\NewFestivalGigsAdded;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/**
 * Mimics the Squarespace summary-block card markup on wellscomfest.com,
 * including the multi-line <a> tag and HTML entities in titles.
 *
 * @param  array<string, string>  $gigs  href => title
 */
function lineupPage(array $gigs): string
{
    $cards = '';

    foreach ($gigs as $href => $title) {
        $cards .= <<<HTML
            <div class="summary-title">
              <a

                  href="{$href}"

              class="summary-title-link">
                {$title}
              </a>
            </div>
            HTML;
    }

    return "<html><body><div class=\"summary-item-list\">{$cards}</div></body></html>";
}

beforeEach(function () {
    config([
        'services.pushover.user_key' => str_repeat('u', 30),
        'services.pushover.token' => 'fake-app-token',
    ]);

    $this->interest = Interest::factory()->create([
        'name' => 'Wells Comedy Festival 2027 line-up',
        'provider' => 'wells_comedy_lineup',
        'provider_params' => ['url' => 'https://www.wellscomfest.com/whats-on-by-day'],
        'status' => 'watching',
    ]);

    $this->initialGigs = [
        '/whats-on/spencer-jones-2027' => 'Spencer Jones: Dogs',
        '/whats-on/harry-hill-sat-2027' => 'Harry Hill: Work-in-Progress',
        '/whats-on/harry-hill-sun-2027' => 'Harry Hill: Work-in-Progress',
    ];
});

it('parses gig cards keyed by link, decoding entities in titles', function () {
    $gigs = CheckComedyFestivalLineup::parseGigs(lineupPage([
        '/whats-on/helen-bauer-2027' => 'Helen Bauer: Working &amp; God Willing Progressing',
        '/whats-on/david-odoherty-2027' => 'David O&rsquo;Doherty: At This Stage',
    ]));

    expect($gigs)->toBe([
        '/whats-on/helen-bauer-2027' => 'Helen Bauer: Working & God Willing Progressing',
        '/whats-on/david-odoherty-2027' => 'David O’Doherty: At This Stage',
    ]);
});

it('records a baseline on the first run without notifying', function () {
    Http::fake(['www.wellscomfest.com/*' => Http::response(lineupPage($this->initialGigs))]);
    Notification::fake();

    (new CheckComedyFestivalLineup($this->interest))->handle();

    Notification::assertNothingSent();
    expect($this->interest->fresh()->status)->toBe('watching');

    $check = $this->interest->checks()->latest('id')->first();
    expect($check->outcome)->toBe('baseline')
        ->and($check->response_body['gigs'])->toHaveCount(3);
});

it('notifies with the names of newly added gigs and keeps watching', function () {
    Http::fakeSequence('www.wellscomfest.com/*')
        ->push(lineupPage($this->initialGigs))
        ->push(lineupPage($this->initialGigs + [
            '/whats-on/sara-pascoe-sat-2027' => 'Sara Pascoe: Jazz',
            '/whats-on/paul-foot-2027' => 'Paul Foot: The Future',
        ]));
    Notification::fake();

    (new CheckComedyFestivalLineup($this->interest))->handle();
    (new CheckComedyFestivalLineup($this->interest->fresh()))->handle();

    Notification::assertSentOnDemand(
        NewFestivalGigsAdded::class,
        fn (NewFestivalGigsAdded $n) => $n->titles === ['Sara Pascoe: Jazz', 'Paul Foot: The Future'],
    );

    expect($this->interest->fresh()->status)->toBe('watching');
    $this->assertDatabaseHas('interest_checks', ['interest_id' => $this->interest->id, 'outcome' => 'new_gigs']);
    $this->assertDatabaseHas('alerts', ['interest_id' => $this->interest->id]);
});

it('does not notify when the line-up is unchanged or a gig is removed', function () {
    Http::fakeSequence('www.wellscomfest.com/*')
        ->push(lineupPage($this->initialGigs))
        ->push(lineupPage($this->initialGigs))
        ->push(lineupPage(array_slice($this->initialGigs, 0, 2, true)));
    Notification::fake();

    foreach (range(1, 3) as $i) {
        (new CheckComedyFestivalLineup($this->interest->fresh()))->handle();
    }

    Notification::assertNothingSent();
    expect($this->interest->checks()->where('outcome', 'checked_no_change')->count())->toBe(2);
});

it('compares against the latest line-up, so each new gig notifies only once', function () {
    $withNew = $this->initialGigs + ['/whats-on/paul-foot-2027' => 'Paul Foot: The Future'];

    Http::fakeSequence('www.wellscomfest.com/*')
        ->push(lineupPage($this->initialGigs))
        ->push(lineupPage($withNew))
        ->push(lineupPage($withNew));
    Notification::fake();

    foreach (range(1, 3) as $i) {
        (new CheckComedyFestivalLineup($this->interest->fresh()))->handle();
    }

    Notification::assertSentOnDemandTimes(NewFestivalGigsAdded::class, 1);
});

it('flags an error and keeps the old baseline when no cards are found', function () {
    Http::fakeSequence('www.wellscomfest.com/*')
        ->push(lineupPage($this->initialGigs))
        ->push('<html>Something went wrong</html>')
        ->push(lineupPage($this->initialGigs));
    Notification::fake();

    (new CheckComedyFestivalLineup($this->interest->fresh()))->handle();
    (new CheckComedyFestivalLineup($this->interest->fresh()))->handle();

    expect($this->interest->fresh()->status)->toBe('error');

    (new CheckComedyFestivalLineup($this->interest->fresh()))->handle();

    // Cards coming back afterwards aren't mistaken for a whole new line-up.
    Notification::assertNothingSent();
    expect($this->interest->fresh()->status)->toBe('watching');
});

it('marks the interest as errored when the request fails', function () {
    Http::fake(['www.wellscomfest.com/*' => Http::response('', 500)]);
    Notification::fake();

    (new CheckComedyFestivalLineup($this->interest))->handle();

    expect($this->interest->fresh()->status)->toBe('error');
    $this->assertDatabaseHas('interest_checks', ['interest_id' => $this->interest->id, 'outcome' => 'error']);
});
