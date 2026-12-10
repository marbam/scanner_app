<?php

use App\Jobs\CheckWishlistDeals;
use App\Models\WishlistGame;
use App\Notifications\WishlistDealsAtLow;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config([
        'services.itad.key' => 'fake-itad-key',
        'services.itad.country' => 'GB',
        'services.itad.exclude_shops' => '16,27,28,29',
        'services.pushover.user_key' => str_repeat('u', 30),
        'services.pushover.token' => 'fake-app-token',
    ]);

    Notification::fake();
});

/**
 * One ITAD /games/prices/v3 entry.
 *
 * @param  list<array{shop: string, shop_id?: int, price: float, regular: float, cut: int, flag?: string|null, expiry?: string|null}>  $deals
 */
function itadPrices(string $id, array $deals, ?float $historyLow = null): array
{
    return [
        'id' => $id,
        'historyLow' => ['all' => $historyLow === null ? null : ['amount' => $historyLow, 'amountInt' => (int) round($historyLow * 100), 'currency' => 'GBP']],
        'deals' => array_map(fn (array $deal) => [
            'shop' => ['id' => $deal['shop_id'] ?? 61, 'name' => $deal['shop']],
            'price' => ['amount' => $deal['price'], 'amountInt' => (int) round($deal['price'] * 100), 'currency' => 'GBP'],
            'regular' => ['amount' => $deal['regular'], 'amountInt' => (int) round($deal['regular'] * 100), 'currency' => 'GBP'],
            'cut' => $deal['cut'],
            'flag' => $deal['flag'] ?? null,
            'expiry' => $deal['expiry'] ?? null,
            'url' => 'https://itad.link/'.$deal['shop'],
        ], $deals),
    ];
}

function fakeItad(array $prices, array $lookup = []): void
{
    Http::fake([
        'api.isthereanydeal.com/lookup/*' => Http::response($lookup),
        'api.isthereanydeal.com/games/prices/*' => Http::response($prices),
    ]);
}

it('looks up ITAD ids for new wishlist games by Steam app id', function () {
    $known = WishlistGame::factory()->create(['appid' => 10, 'itad_id' => null, 'itad_looked_up_at' => null]);
    $unknown = WishlistGame::factory()->create(['appid' => 20, 'itad_id' => null, 'itad_looked_up_at' => null]);

    fakeItad([], ['app/10' => 'itad-10', 'app/20' => null]);

    (new CheckWishlistDeals)->handle();

    expect($known->fresh()->itad_id)->toBe('itad-10')
        ->and($unknown->fresh()->itad_id)->toBeNull()
        ->and($unknown->fresh()->itad_looked_up_at)->not->toBeNull();

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/lookup/id/shop/61/v1')
        && str_contains($request->url(), 'key=fake-itad-key')
        && $request->data() === ['app/10', 'app/20']);
});

it('does not look up a game ITAD did not know until the retry period has passed', function () {
    WishlistGame::factory()->create(['itad_id' => null, 'itad_looked_up_at' => now()->subDays(5)]);

    fakeItad([]);

    (new CheckWishlistDeals)->handle();

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/lookup/'));
});

it('stores the cheapest deal across shops with UK prices in pence', function () {
    $game = WishlistGame::factory()->create(['itad_id' => 'itad-1']);

    fakeItad([itadPrices('itad-1', [
        ['shop' => 'Steam', 'price' => 7.49, 'regular' => 14.99, 'cut' => 50],
        ['shop' => 'GOG', 'price' => 5.99, 'regular' => 14.99, 'cut' => 60, 'expiry' => '2026-12-14T19:00:00+01:00'],
    ], historyLow: 3.74)]);

    $result = (new CheckWishlistDeals)->handle();

    $game->refresh();
    expect($game->price)->toBe(599)
        ->and($game->regular_price)->toBe(1499)
        ->and($game->cut)->toBe(60)
        ->and($game->shop_name)->toBe('GOG')
        ->and($game->deal_url)->toBe('https://itad.link/GOG')
        ->and($game->getRawOriginal('deal_expires_at'))->toBe('2026-12-14 18:00:00')
        ->and($game->history_low)->toBe(374)
        ->and($game->is_historical_low)->toBeFalse()
        ->and($game->on_sale_since)->not->toBeNull()
        ->and($result)->toMatchArray(['checked' => 1, 'on_sale' => 1, 'lows' => 0, 'notified' => 0]);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/games/prices/v3')
        && str_contains($request->url(), 'country=GB')
        && str_contains($request->url(), 'deals=true')
        && $request->data() === ['itad-1']);

    Notification::assertNothingSent();
});

it('clears the deal when a game is no longer on sale', function () {
    $game = WishlistGame::factory()->onSale(price: 499, cut: 75, low: true)->create(['itad_id' => 'itad-1', 'notified_low_price' => 499]);

    fakeItad([itadPrices('itad-1', [], historyLow: 4.99)]);

    (new CheckWishlistDeals)->handle();

    $game->refresh();
    expect($game->price)->toBeNull()
        ->and($game->cut)->toBeNull()
        ->and($game->is_historical_low)->toBeFalse()
        ->and($game->on_sale_since)->toBeNull()
        ->and($game->notified_low_price)->toBeNull()
        ->and($game->history_low)->toBe(499);
});

it('sends one digest of new all-time lows, best deals first', function () {
    WishlistGame::factory()->create(['itad_id' => 'a', 'name' => 'Small cut low']);
    WishlistGame::factory()->create(['itad_id' => 'b', 'name' => 'Big cut low']);
    WishlistGame::factory()->create(['itad_id' => 'c', 'name' => 'Just on sale']);

    fakeItad([
        itadPrices('a', [['shop' => 'Steam', 'price' => 8.00, 'regular' => 10.00, 'cut' => 20, 'flag' => 'H']], historyLow: 8.00),
        itadPrices('b', [['shop' => 'Steam', 'price' => 2.50, 'regular' => 10.00, 'cut' => 75, 'flag' => 'N']], historyLow: 2.50),
        itadPrices('c', [['shop' => 'Steam', 'price' => 5.00, 'regular' => 10.00, 'cut' => 50]], historyLow: 3.00),
    ]);

    $result = (new CheckWishlistDeals)->handle();

    expect($result['lows'])->toBe(2)->and($result['notified'])->toBe(2);

    Notification::assertSentOnDemandTimes(WishlistDealsAtLow::class, 1);
    Notification::assertSentOnDemand(WishlistDealsAtLow::class, function (WishlistDealsAtLow $notification) {
        $message = $notification->toPushover(null);

        return array_map(fn (WishlistGame $game) => $game->name, $notification->games) === ['Big cut low', 'Small cut low']
            && $message->title === 'Wishlist: 2 all-time lows'
            && str_contains($message->content, 'Big cut low: £2.50 (-75%, Steam)');
    });
});

it('treats a price at or below the recorded low as a low even without an ITAD flag', function () {
    $game = WishlistGame::factory()->create(['itad_id' => 'a']);

    fakeItad([itadPrices('a', [['shop' => 'GOG', 'price' => 3.00, 'regular' => 12.00, 'cut' => 75]], historyLow: 3.00)]);

    (new CheckWishlistDeals)->handle();

    expect($game->fresh()->is_historical_low)->toBeTrue();
});

it('notifies each low once, again only if it drops further or comes back after leaving its low', function () {
    $game = WishlistGame::factory()->create(['itad_id' => 'a', 'name' => 'Hades']);
    $low = fn (float $price) => [itadPrices('a', [['shop' => 'Steam', 'price' => $price, 'regular' => 20.00, 'cut' => (int) round(100 - $price * 5), 'flag' => 'H']], historyLow: $price)];

    // One prices response per daily run, in order.
    Http::fake(['api.isthereanydeal.com/games/prices/*' => Http::sequence()
        ->push($low(10.00))                              // first seen at a low
        ->push($low(10.00))                              // same low next day
        ->push($low(8.00))                               // drops further
        ->push([itadPrices('a', [], historyLow: 8.00)])  // sale ends
        ->push($low(8.00)),                              // back at the same low
    ]);

    $notified = array_map(fn () => (new CheckWishlistDeals)->handle()['notified'], range(1, 5));

    expect($notified)->toBe([1, 0, 1, 0, 1]);

    Notification::assertSentOnDemandTimes(WishlistDealsAtLow::class, 3);
    expect($game->fresh()->notified_low_price)->toBe(800);
});

it('caps a long digest and says how many more there are', function () {
    $games = WishlistGame::factory()->count(WishlistDealsAtLow::MAX_LINES + 4)->onSale(price: 500, cut: 50, low: true)->make()->all();

    $message = (new WishlistDealsAtLow($games))->toPushover(null);

    expect(substr_count($message->content, "\n"))->toBe(WishlistDealsAtLow::MAX_LINES)
        ->and($message->content)->toEndWith('+ 4 more');
});

it('ignores deals from excluded shops, picking the best remaining one', function () {
    $game = WishlistGame::factory()->create(['itad_id' => 'a']);

    fakeItad([itadPrices('a', [
        ['shop' => 'Epic Game Store', 'shop_id' => 16, 'price' => 2.00, 'regular' => 10.00, 'cut' => 80],
        ['shop' => 'GamesPlanet US', 'shop_id' => 29, 'price' => 3.00, 'regular' => 10.00, 'cut' => 70],
        ['shop' => 'Steam', 'shop_id' => 61, 'price' => 5.00, 'regular' => 10.00, 'cut' => 50],
    ], historyLow: 2.00)]);

    (new CheckWishlistDeals)->handle();

    $game->refresh();
    expect($game->shop_name)->toBe('Steam')
        ->and($game->price)->toBe(500)
        ->and($game->is_historical_low)->toBeFalse();
});

it('treats a game only on sale at excluded shops as not on sale', function () {
    $game = WishlistGame::factory()->create(['itad_id' => 'a']);

    fakeItad([itadPrices('a', [
        ['shop' => 'GamesPlanet FR', 'shop_id' => 28, 'price' => 4.00, 'regular' => 10.00, 'cut' => 60, 'flag' => 'H'],
    ], historyLow: 4.00)]);

    expect((new CheckWishlistDeals)->handle()['notified'])->toBe(0);
    expect($game->fresh()->isOnSale())->toBeFalse();
});

it('fails clearly without an API key', function () {
    config(['services.itad.key' => null]);

    expect(fn () => (new CheckWishlistDeals)->handle())->toThrow(RuntimeException::class, 'ITAD_API_KEY');
});
