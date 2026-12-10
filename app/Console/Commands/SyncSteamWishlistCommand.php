<?php

namespace App\Console\Commands;

use App\Jobs\SyncSteamWishlist;
use Illuminate\Console\Command;

class SyncSteamWishlistCommand extends Command
{
    protected $signature = 'app:sync-steam-wishlist';

    protected $description = 'Import/refresh the owner\'s Steam wishlist into wishlist_games';

    public function handle(): int
    {
        try {
            $count = (new SyncSteamWishlist)->handle();
        } catch (\Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Synced {$count} wishlist games.");

        return self::SUCCESS;
    }
}
