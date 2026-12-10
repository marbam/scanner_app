<?php

namespace App\Notifications;

use App\Models\WishlistGame;
use Illuminate\Notifications\Notification;
use NotificationChannels\Pushover\PushoverChannel;
use NotificationChannels\Pushover\PushoverMessage;

/**
 * One digest of wishlist games newly at their all-time low price.
 */
class WishlistDealsAtLow extends Notification
{
    /** Pushover messages are capped at 1024 characters, so list only the best few. */
    public const MAX_LINES = 10;

    /**
     * @param  array<int, WishlistGame>  $games  best deals first
     */
    public function __construct(public readonly array $games) {}

    /**
     * @return array<int, class-string>
     */
    public function via(mixed $notifiable): array
    {
        return [PushoverChannel::class];
    }

    public function toPushover(mixed $notifiable): PushoverMessage
    {
        $count = count($this->games);

        $lines = array_map(
            fn (WishlistGame $game) => sprintf('%s: %s (-%d%%, %s)', $game->name, WishlistGame::money($game->price), $game->cut, $game->shop_name ?? '?'),
            array_slice($this->games, 0, self::MAX_LINES),
        );

        if ($count > self::MAX_LINES) {
            $lines[] = sprintf('+ %d more', $count - self::MAX_LINES);
        }

        return PushoverMessage::create(mb_substr(implode("\n", $lines), 0, 1024))
            ->title($count === 1 ? 'Wishlist: all-time low' : "Wishlist: {$count} all-time lows")
            ->priority(0)
            ->url(route('games.deals', ['show' => 'lows']), 'View deals in Scanner');
    }
}
