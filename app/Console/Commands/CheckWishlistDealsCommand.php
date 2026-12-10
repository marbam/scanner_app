<?php

namespace App\Console\Commands;

use App\Jobs\CheckWishlistDeals;
use Illuminate\Console\Command;

class CheckWishlistDealsCommand extends Command
{
    protected $signature = 'app:check-wishlist-deals';

    protected $description = 'Check IsThereAnyDeal for deals on wishlist games, and push any new all-time lows';

    public function handle(): int
    {
        try {
            $result = (new CheckWishlistDeals)->handle();
        } catch (\Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Checked {$result['checked']} games: {$result['on_sale']} on sale, {$result['lows']} at an all-time low, {$result['notified']} newly notified.");

        return self::SUCCESS;
    }
}
