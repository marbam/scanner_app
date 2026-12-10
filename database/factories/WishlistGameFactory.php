<?php

namespace Database\Factories;

use App\Models\WishlistGame;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WishlistGame>
 */
class WishlistGameFactory extends Factory
{
    protected $model = WishlistGame::class;

    public function definition(): array
    {
        return [
            'appid' => fake()->unique()->numberBetween(10, 3_000_000),
            'name' => fake()->unique()->words(3, true),
            'priority' => fake()->numberBetween(0, 100),
            'added_at' => now()->subDays(fake()->numberBetween(1, 500)),
            'itad_id' => fake()->uuid(),
            'itad_looked_up_at' => now()->subDay(),
            'is_historical_low' => false,
        ];
    }

    /**
     * Currently on sale at the given price (pence) and discount.
     */
    public function onSale(int $price = 999, int $cut = 50, bool $low = false): static
    {
        return $this->state(fn () => [
            'price' => $price,
            'regular_price' => (int) round($price * 100 / max(1, 100 - $cut)),
            'cut' => $cut,
            'shop_name' => 'Steam',
            'deal_url' => 'https://example.test/deal',
            'deal_expires_at' => now()->addDays(3),
            'on_sale_since' => now()->subDay(),
            'is_historical_low' => $low,
            'history_low' => $price,
            'prices_checked_at' => now(),
        ]);
    }
}
