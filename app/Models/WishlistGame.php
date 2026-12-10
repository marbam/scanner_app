<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\WishlistGameFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A game on the owner's Steam wishlist, with its best current deal from
 * IsThereAnyDeal. Prices are in pence.
 *
 * @property int $id
 * @property int $appid
 * @property string $name
 * @property int|null $priority
 * @property CarbonInterface|null $added_at
 * @property string|null $itad_id
 * @property CarbonInterface|null $itad_looked_up_at
 * @property int|null $price
 * @property int|null $regular_price
 * @property int|null $cut
 * @property string|null $shop_name
 * @property string|null $deal_url
 * @property CarbonInterface|null $deal_expires_at
 * @property CarbonInterface|null $on_sale_since
 * @property bool $is_historical_low
 * @property int|null $history_low
 * @property int|null $notified_low_price
 * @property CarbonInterface|null $prices_checked_at
 */
class WishlistGame extends Model
{
    /** @use HasFactory<WishlistGameFactory> */
    use HasFactory;

    protected $fillable = [
        'appid',
        'name',
        'priority',
        'added_at',
        'itad_id',
        'itad_looked_up_at',
        'price',
        'regular_price',
        'cut',
        'shop_name',
        'deal_url',
        'deal_expires_at',
        'on_sale_since',
        'is_historical_low',
        'history_low',
        'notified_low_price',
        'prices_checked_at',
    ];

    protected function casts(): array
    {
        return [
            'appid' => 'integer',
            'priority' => 'integer',
            'added_at' => 'datetime',
            'itad_looked_up_at' => 'datetime',
            'price' => 'integer',
            'regular_price' => 'integer',
            'cut' => 'integer',
            'deal_expires_at' => 'datetime',
            'on_sale_since' => 'datetime',
            'is_historical_low' => 'boolean',
            'history_low' => 'integer',
            'notified_low_price' => 'integer',
            'prices_checked_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<WishlistGame>  $query
     */
    public function scopeOnSale(Builder $query): void
    {
        $query->whereNotNull('price')->where('cut', '>', 0);
    }

    /**
     * On sale at (or below) the lowest price ITAD has ever seen.
     *
     * @param  Builder<WishlistGame>  $query
     */
    public function scopeAtLow(Builder $query): void
    {
        $query->onSale()->where('is_historical_low', true);
    }

    /**
     * Best deals first: all-time lows, then the biggest cut, then cheapest.
     *
     * @param  Builder<WishlistGame>  $query
     */
    public function scopeBestDealsFirst(Builder $query): void
    {
        $query->orderByDesc('is_historical_low')->orderByDesc('cut')->orderBy('price')->orderBy('name');
    }

    public function isOnSale(): bool
    {
        return $this->price !== null && ($this->cut ?? 0) > 0;
    }

    public static function money(?int $pence): string
    {
        return $pence === null ? '–' : '£'.number_format($pence / 100, 2);
    }

    public function headerImageUrl(): string
    {
        return "https://cdn.akamai.steamstatic.com/steam/apps/{$this->appid}/header.jpg";
    }

    public function storeUrl(): string
    {
        return "https://store.steampowered.com/app/{$this->appid}/";
    }
}
