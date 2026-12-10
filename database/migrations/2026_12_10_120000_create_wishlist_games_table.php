<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wishlist_games', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('appid')->unique();
            $table->string('name');

            // From IWishlistService/GetWishlist (refreshed on every wishlist sync).
            $table->unsignedInteger('priority')->nullable();
            $table->timestamp('added_at')->nullable();

            // IsThereAnyDeal's own game ID, looked up from the Steam app ID.
            // Null with a lookup time means ITAD didn't know the game then.
            $table->string('itad_id')->nullable()->index();
            $table->timestamp('itad_looked_up_at')->nullable();

            // The best current deal (lowest price across shops), or all null
            // when the game isn't on sale. Prices are in pence.
            $table->unsignedInteger('price')->nullable();
            $table->unsignedInteger('regular_price')->nullable();
            $table->unsignedTinyInteger('cut')->nullable()->index();
            $table->string('shop_name')->nullable();
            $table->text('deal_url')->nullable();
            $table->timestamp('deal_expires_at')->nullable();
            $table->timestamp('on_sale_since')->nullable();
            $table->boolean('is_historical_low')->default(false)->index();

            // All-time lowest price ITAD has seen, in pence.
            $table->unsignedInteger('history_low')->nullable();

            // The low price we last sent a Pushover for, so each low is only
            // notified once. Cleared when the game is no longer at a low.
            $table->unsignedInteger('notified_low_price')->nullable();

            $table->timestamp('prices_checked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wishlist_games');
    }
};
