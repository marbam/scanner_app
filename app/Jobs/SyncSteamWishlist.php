<?php

namespace App\Jobs;

use App\Models\WishlistGame;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pulls the owner's Steam wishlist from the official Web API into
 * wishlist_games. Games that have left the wishlist (bought or removed) are
 * deleted. Only wishlist fields are written, so the ITAD deal data filled in
 * by CheckWishlistDeals survives a re-sync.
 *
 * GetWishlist only returns app IDs, so names come from the store's batch
 * IStoreBrowseService/GetItems, fetched only for games without one yet.
 */
class SyncSteamWishlist implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected const WISHLIST_URL = 'https://api.steampowered.com/IWishlistService/GetWishlist/v1/';

    protected const ITEMS_URL = 'https://api.steampowered.com/IStoreBrowseService/GetItems/v1/';

    protected const NAMES_PER_REQUEST = 100;

    /**
     * @return int number of games on the wishlist
     */
    public function handle(): int
    {
        $key = config('services.steam.key');
        $steamId = config('services.steam.steam_id');

        if (! $key || ! $steamId) {
            throw new RuntimeException('STEAM_API_KEY and STEAM_ID must both be set in .env.');
        }

        $response = Http::timeout(30)->get(self::WISHLIST_URL, ['key' => $key, 'steamid' => $steamId]);

        $response->throw();

        // A private wishlist comes back as 200 with an empty response object.
        // Throwing (rather than treating it as empty) stops a privacy change
        // from wiping every saved game and its deal history.
        $items = $response->json('response.items');

        if (! is_array($items)) {
            throw new RuntimeException('Steam returned no wishlist. Check that your profile\'s "Game details" privacy setting is Public and the wishlist isn\'t empty.');
        }

        $items = array_values(array_filter($items, fn ($item) => is_array($item) && isset($item['appid'])));
        $appids = array_map(fn (array $item) => (int) $item['appid'], $items);

        $existing = WishlistGame::pluck('name', 'appid');
        $needNames = array_values(array_filter(
            $appids,
            fn (int $appid) => ! $existing->has($appid) || $existing[$appid] === self::placeholderName($appid),
        ));
        $names = $this->fetchNames((string) $key, $needNames);

        $rows = [];

        foreach ($items as $item) {
            $appid = (int) $item['appid'];
            $added = (int) ($item['date_added'] ?? 0);

            $rows[] = [
                'appid' => $appid,
                'name' => $names[$appid] ?? $existing[$appid] ?? self::placeholderName($appid),
                'priority' => isset($item['priority']) ? (int) $item['priority'] : null,
                'added_at' => $added > 0 ? Carbon::createFromTimestamp($added)->toDateTimeString() : null,
                'is_historical_low' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::transaction(function () use ($rows, $appids) {
            foreach (array_chunk($rows, 500) as $chunk) {
                WishlistGame::upsert(
                    $chunk,
                    uniqueBy: ['appid'],
                    update: ['name', 'priority', 'added_at', 'updated_at'],
                );
            }

            WishlistGame::whereNotIn('appid', $appids)->delete();
        });

        return count($rows);
    }

    public static function placeholderName(int $appid): string
    {
        return "Steam app {$appid}";
    }

    /**
     * Store names by app ID. Names are only cosmetic, so a failed request is
     * skipped (the placeholder is retried on the next sync) rather than
     * failing the whole wishlist sync.
     *
     * @param  list<int>  $appids
     * @return array<int, string>
     */
    protected function fetchNames(string $key, array $appids): array
    {
        $names = [];

        foreach (array_chunk($appids, self::NAMES_PER_REQUEST) as $chunk) {
            $response = Http::timeout(30)->get(self::ITEMS_URL, [
                'key' => $key,
                'input_json' => json_encode([
                    'ids' => array_map(fn (int $appid) => ['appid' => $appid], $chunk),
                    'context' => ['language' => 'english', 'country_code' => 'GB'],
                ]),
            ]);

            if (! $response->successful()) {
                continue;
            }

            foreach ((array) $response->json('response.store_items', []) as $item) {
                if (isset($item['appid'], $item['name']) && $item['name'] !== '') {
                    $names[(int) $item['appid']] = (string) $item['name'];
                }
            }
        }

        return $names;
    }
}
