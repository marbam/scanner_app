<?php

namespace App\Jobs;

use App\Models\YearlyEvent;
use App\Notifications\YearlyEventDue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\Pushover\PushoverReceiver;

/**
 * Runs once a day: notifies on the day of each active yearly event, and
 * YearlyEvent::DAYS_BEFORE days ahead for events with `remind_before` on.
 */
class SendYearlyEventReminders implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $today = Carbon::today('Europe/London');
        $ahead = $today->copy()->addDays(YearlyEvent::DAYS_BEFORE);

        YearlyEvent::active()->get()->each(function (YearlyEvent $event) use ($today, $ahead) {
            if ($event->occursOn($today)) {
                $this->send(new YearlyEventDue($event, $today, 0));
            }

            if ($event->remind_before && $event->occursOn($ahead)) {
                $this->send(new YearlyEventDue($event, $ahead, YearlyEvent::DAYS_BEFORE));
            }
        });
    }

    private function send(YearlyEventDue $notification): void
    {
        Notification::route('pushover', PushoverReceiver::withUserKey(config('services.pushover.user_key'))
            ->withApplicationToken(config('services.pushover.token')))
            ->notify($notification);
    }
}
