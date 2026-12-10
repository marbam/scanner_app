<?php

use App\Jobs\SyncSteamWishlist;
use App\Models\WishlistGame;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.steam.key' => 'fake-steam-key',
        'services.steam.steam_id' => '76561198000000000',
    ]);
});

function fakeWishlist(array $items): array
{
    return ['response' => ['items' => $items]];
}

function fakeStoreItems(array $names): array
{
    return ['response' => ['store_items' => array_map(
        fn (int $appid, string $name) => ['appid' => $appid, 'id' => $appid, 'success' => 1, 'name' => $name],
        array_keys($names),
        $names,
    )]];
}

it('imports wishlist games with names from the store', function () {
    Http::fake([
        'api.steampowered.com/IWishlistService/*' => Http::response(fakeWishlist([
            ['appid' => 226120, 'priority' => 0, 'date_added' => 1_792_617_864],
            ['appid' => 320430, 'priority' => 94, 'date_added' => 1_739_728_176],
        ])),
        'api.steampowered.com/IStoreBrowseService/*' => Http::response(fakeStoreItems([
            226120 => 'Weird Worlds: Return to Infinite Space',
            320430 => 'Ascension: Deckbuilding Game',
        ])),
    ]);

    expect((new SyncSteamWishlist)->handle())->toBe(2);

    $game = WishlistGame::where('appid', 320430)->sole();
    expect($game->name)->toBe('Ascension: Deckbuilding Game')
        ->and($game->priority)->toBe(94)
        ->and($game->added_at?->timestamp)->toBe(1_739_728_176);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'IWishlistService')
        && $request['steamid'] === '76561198000000000');
});

it('removes games that left the wishlist and keeps deal data on the rest', function () {
    WishlistGame::factory()->onSale(price: 499, cut: 75)->create(['appid' => 226120, 'name' => 'Weird Worlds']);
    WishlistGame::factory()->create(['appid' => 999, 'name' => 'Bought it']);

    Http::fake([
        'api.steampowered.com/IWishlistService/*' => Http::response(fakeWishlist([
            ['appid' => 226120, 'priority' => 3, 'date_added' => 1_700_000_000],
        ])),
        'api.steampowered.com/IStoreBrowseService/*' => Http::response(fakeStoreItems([])),
    ]);

    (new SyncSteamWishlist)->handle();

    expect(WishlistGame::where('appid', 999)->exists())->toBeFalse();

    $kept = WishlistGame::where('appid', 226120)->sole();
    expect($kept->name)->toBe('Weird Worlds')
        ->and($kept->priority)->toBe(3)
        ->and($kept->price)->toBe(499)
        ->and($kept->cut)->toBe(75);

    // It already had a name, so the store wasn't asked for one.
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'IStoreBrowseService'));
});

it('uses a placeholder name when the store lookup fails, and retries it next time', function () {
    Http::fake([
        'api.steampowered.com/IWishlistService/*' => Http::response(fakeWishlist([['appid' => 42]])),
        'api.steampowered.com/IStoreBrowseService/*' => Http::sequence()
            ->push('', 500)
            ->push(fakeStoreItems([42 => 'The Answer'])),
    ]);

    (new SyncSteamWishlist)->handle();
    expect(WishlistGame::sole()->name)->toBe('Steam app 42');

    (new SyncSteamWishlist)->handle();
    expect(WishlistGame::sole()->name)->toBe('The Answer');
});

it('refuses to wipe the wishlist when Steam returns nothing', function () {
    WishlistGame::factory()->create(['appid' => 226120]);

    Http::fake(['api.steampowered.com/*' => Http::response(['response' => []])]);

    expect(fn () => (new SyncSteamWishlist)->handle())->toThrow(RuntimeException::class, 'Public');
    expect(WishlistGame::count())->toBe(1);
});
