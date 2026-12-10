<?php

namespace App\Notifications;

use App\Models\Interest;
use Illuminate\Notifications\Notification;
use NotificationChannels\Pushover\PushoverChannel;
use NotificationChannels\Pushover\PushoverMessage;

class NewFestivalGigsAdded extends Notification
{
    /**
     * @param  array<int, string>  $titles
     */
    public function __construct(public readonly Interest $interest, public readonly array $titles) {}

    /**
     * @return array<int, class-string>
     */
    public function via(mixed $notifiable): array
    {
        return [PushoverChannel::class];
    }

    public function toPushover(mixed $notifiable): PushoverMessage
    {
        $count = count($this->titles);

        /** @var array{url: string} $params */
        $params = $this->interest->provider_params;

        return PushoverMessage::create("{$count} new gig(s) added:\n".implode("\n", $this->titles))
            ->title($this->interest->name)
            ->url($params['url'], 'View the line-up')
            ->priority(1);
    }
}
