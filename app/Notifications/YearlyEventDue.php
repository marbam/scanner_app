<?php

namespace App\Notifications;

use App\Models\YearlyEvent;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use NotificationChannels\Pushover\PushoverChannel;
use NotificationChannels\Pushover\PushoverMessage;

class YearlyEventDue extends Notification
{
    /**
     * @param  Carbon  $on  the day the event falls on this time round
     * @param  int  $daysAway  0 on the day itself, otherwise how far off it is
     */
    public function __construct(
        public readonly YearlyEvent $event,
        public readonly Carbon $on,
        public readonly int $daysAway,
    ) {}

    /**
     * @return array<int, class-string>
     */
    public function via(mixed $notifiable): array
    {
        return [PushoverChannel::class];
    }

    public function toPushover(mixed $notifiable): PushoverMessage
    {
        $when = $this->on->format('l j F');

        [$title, $message] = $this->daysAway === 0
            ? [$this->event->label, "Today, {$when}"]
            : ["Coming up: {$this->event->label}", "{$when}, in {$this->daysAway} days"];

        return PushoverMessage::create($message)
            ->title($title)
            ->url(route('reminders.yearly'), 'View yearly events')
            ->priority(0);
    }
}
