<?php

namespace App\Jobs;

use App\Models\WishlistGame;
use App\Notifications\WishlistDealsAtLow;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\Pushover\PushoverReceiver;
use RuntimeException;

/**
 * Checks every wishlist game's current price on IsThereAnyDeal (UK prices,
 * ITAD's normal store list) and stores the best deal on each game.
 *
 * Big Steam sales can put dozens of wishlist games on sale at once, so only
 * all-time lows are pushed, as one digest. Each low is notified once: a game
 * is pushed again only if it drops further, or leaves its low and comes back.
 */
class CheckWishlistDeals implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const BASE_URL = 'https://api.isthereanydeal.com';

    /** ITAD's shop ID for Steam, used to map Steam app IDs to ITAD game IDs. */
    public const STEAM_SHOP_ID = 61;

    /** IDs per lookup/prices request. */
    protected const BATCH_SIZE = 200;

    /** How long before asking ITAD again about a game it didn't recognise. */
    protected const LOOKUP_RETRY_DAYS = 30;

    /** ITAD flags: H = at historical low, N = new historical low. */
    protected const LOW_FLAGS = ['H', 'N'];

    /**
     * @return array{checked: int, on_sale: int, lows: int, notified: int}
     */
    public function handle(): array
    {
        $key = config('services.itad.key');

        if (! $key) {
            throw new RuntimeException('ITAD_API_KEY must be set in .env.');
        }

        $this->lookUpIds((string) $key);

        $games = WishlistGame::whereNotNull('itad_id')->get();
        $ids = array_values(array_unique($games->map(fn (WishlistGame $game) => (string) $game->itad_id)->all()));
        $prices = $this->fetchPrices((string) $key, $ids);

        $newLows = [];

        foreach ($games as $game) {
            if ($this->applyPrices($game, $prices[$game->itad_id] ?? null)) {
                $newLows[] = $game;
            }
        }

        if ($newLows !== []) {
            usort($newLows, fn (WishlistGame $a, WishlistGame $b) => [$b->cut, $a->price] <=> [$a->cut, $b->price]);

            Notification::route('pushover', PushoverReceiver::withUserKey((string) config('services.pushover.user_key'))
                ->withApplicationToken((string) config('services.pushover.token')))
                ->notify(new WishlistDealsAtLow($newLows));
        }

        return [
            'checked' => $games->count(),
            'on_sale' => WishlistGame::onSale()->count(),
            'lows' => WishlistGame::atLow()->count(),
            'notified' => count($newLows),
        ];
    }

    /**
     * Maps Steam app IDs to ITAD game IDs for games not looked up yet (or
     * that ITAD didn't know last time, after LOOKUP_RETRY_DAYS).
     */
    protected function lookUpIds(string $key): void
    {
        $pending = WishlistGame::query()
            ->whereNull('itad_id')
            ->where(fn ($query) => $query
                ->whereNull('itad_looked_up_at')
                ->orWhere('itad_looked_up_at', '<', now()->subDays(self::LOOKUP_RETRY_DAYS)))
            ->get();

        foreach ($pending->chunk(self::BATCH_SIZE) as $chunk) {
            $shopIds = array_values(array_map(fn (WishlistGame $game) => "app/{$game->appid}", $chunk->all()));

            $response = Http::timeout(30)
                ->withQueryParameters(['key' => $key])
                ->post(self::BASE_URL.'/lookup/id/shop/'.self::STEAM_SHOP_ID.'/v1', $shopIds);

            $response->throw();

            $ids = (array) $response->json();

            foreach ($chunk as $game) {
                $id = $ids["app/{$game->appid}"] ?? null;

                $game->itad_id = is_string($id) && $id !== '' ? $id : null;
                $game->itad_looked_up_at = now();
                $game->save();
            }
        }
    }

    /**
     * Current deals and historical low for each ITAD ID.
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    protected function fetchPrices(string $key, array $ids): array
    {
        $query = [
            'key' => $key,
            'country' => config('services.itad.country', 'GB'),
            'deals' => 'true',
        ];

        $prices = [];

        foreach (array_chunk($ids, self::BATCH_SIZE) as $chunk) {
            $response = Http::timeout(30)
                ->withQueryParameters($query)
                ->post(self::BASE_URL.'/games/prices/v3', $chunk);

            $response->throw();

            foreach ((array) $response->json() as $entry) {
                if (is_array($entry) && isset($entry['id'])) {
                    $prices[(string) $entry['id']] = $entry;
                }
            }
        }

        return $prices;
    }

    /**
     * Stores the best current deal on the game.
     *
     * @param  array<string, mixed>|null  $entry  ITAD's prices entry for the game
     * @return bool whether this is a new all-time low that hasn't been notified
     */
    protected function applyPrices(WishlistGame $game, ?array $entry): bool
    {
        $game->history_low = self::pence(data_get($entry, 'historyLow.all.amount'));
        $game->prices_checked_at = now();

        $excluded = self::excludedShops();

        $best = collect((array) data_get($entry, 'deals', []))
            ->filter(fn ($deal) => is_array($deal)
                && is_numeric(data_get($deal, 'price.amount'))
                && (int) ($deal['cut'] ?? 0) > 0
                && ! in_array((int) data_get($deal, 'shop.id'), $excluded, true))
            ->sortBy(fn (array $deal) => (float) data_get($deal, 'price.amount'))
            ->first();

        if ($best === null) {
            $game->fill([
                'price' => null,
                'regular_price' => null,
                'cut' => null,
                'shop_name' => null,
                'deal_url' => null,
                'deal_expires_at' => null,
                'on_sale_since' => null,
                'is_historical_low' => false,
                'notified_low_price' => null,
            ])->save();

            return false;
        }

        $price = (int) self::pence(data_get($best, 'price.amount'));
        $isLow = in_array($best['flag'] ?? null, self::LOW_FLAGS, true)
            || ($game->history_low !== null && $price <= $game->history_low);
        $expiry = $best['expiry'] ?? null;

        $game->fill([
            'price' => $price,
            'regular_price' => self::pence(data_get($best, 'regular.amount')),
            'cut' => min(100, max(0, (int) $best['cut'])),
            'shop_name' => data_get($best, 'shop.name'),
            'deal_url' => $best['url'] ?? null,
            // ITAD sends times with a +01:00 offset; Eloquent stores the wall
            // clock time as-is, so convert to UTC (the app timezone) first.
            'deal_expires_at' => is_string($expiry) && $expiry !== '' ? Carbon::parse($expiry)->utc() : null,
            'is_historical_low' => $isLow,
        ]);
        $game->on_sale_since ??= now();

        $isNewLow = $isLow && ($game->notified_low_price === null || $price < $game->notified_low_price);

        if ($isNewLow) {
            $game->notified_low_price = $price;
        } elseif (! $isLow) {
            $game->notified_low_price = null;
        }

        $game->save();

        return $isNewLow;
    }

    /**
     * ITAD shop IDs whose deals are ignored (filtered here rather than via
     * ITAD's `shops` allowlist, so shops ITAD adds later still count).
     *
     * @return list<int>
     */
    protected static function excludedShops(): array
    {
        $ids = array_filter(array_map('trim', explode(',', (string) config('services.itad.exclude_shops'))), 'is_numeric');

        return array_values(array_map('intval', $ids));
    }

    protected static function pence(mixed $amount): ?int
    {
        return is_numeric($amount) ? (int) round((float) $amount * 100) : null;
    }
}
