<?php

use App\Jobs\CheckComedyFestivalLineup;
use App\Jobs\CheckComedyFestivalOnSale;
use App\Jobs\CheckRyanairAvailability;
use App\Jobs\CheckShowcaseCinemaOnSale;
use App\Jobs\CheckTicketmasterEventOnSale;
use App\Jobs\CheckWishlistDeals;
use App\Jobs\FetchSteamAchievements;
use App\Jobs\FetchSteamGameDetails;
use App\Jobs\ScanBristolAdvertPlanningApplications;
use App\Jobs\SendDueReminders;
use App\Jobs\SendHabitLogReminder;
use App\Jobs\SendYearlyEventReminders;
use App\Jobs\SyncSteamLibrary;
use App\Jobs\SyncSteamWishlist;
use App\Models\Alert;
use App\Models\Interest;
use App\Models\InterestCheck;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function () {
    Interest::where('provider', 'ryanair')
        ->where('enabled', true)
        ->where('status', '!=', 'released')
        ->each(fn (Interest $interest) => CheckRyanairAvailability::dispatch($interest));
})->dailyAt('09:00')->timezone('Europe/London');

Schedule::call(function () {
    Interest::where('provider', 'wells_comedy_festival')
        ->where('enabled', true)
        ->where('status', '!=', 'released')
        ->each(fn (Interest $interest) => CheckComedyFestivalOnSale::dispatch($interest));
})->dailyAt('09:00')->timezone('Europe/London');

// Line-up watcher: never 'released', so no status filter. Five past the hour
// so an announcement landing at 9am on the dot is already live when it runs.
Schedule::call(function () {
    Interest::where('provider', 'wells_comedy_lineup')
        ->where('enabled', true)
        ->each(fn (Interest $interest) => CheckComedyFestivalLineup::dispatch($interest));
})->cron('5 9,13,17 * * *')->timezone('Europe/London');

Schedule::call(function () {
    Interest::where('provider', 'showcase_cinemas')
        ->where('enabled', true)
        ->where('status', '!=', 'released')
        ->each(fn (Interest $interest) => CheckShowcaseCinemaOnSale::dispatch($interest));
})->cron('0 9,13,17 * * *')->timezone('Europe/London');

Schedule::call(function () {
    Interest::where('provider', 'ticketmaster')
        ->where('enabled', true)
        ->where('status', '!=', 'released')
        ->each(fn (Interest $interest) => CheckTicketmasterEventOnSale::dispatch($interest));
})->cron('0 10,11 * * *')->timezone('Europe/London');

Schedule::job(ScanBristolAdvertPlanningApplications::class)->dailyAt('08:00')->timezone('Europe/London');

Schedule::job(SendHabitLogReminder::class)->dailyAt('20:00')->timezone('Europe/London');

Schedule::job(SendDueReminders::class)->everyMinute()->timezone('Europe/London');

Schedule::job(SendYearlyEventReminders::class)->dailyAt('09:00')->timezone('Europe/London');

Schedule::job(SyncSteamLibrary::class)->dailyAt('04:00')->timezone('Europe/London');

// Steam's sales and daily deals change over at 18:00 UK time, so refresh the
// wishlist just after and check ITAD once a day after that. One run a day
// means at most one "all-time low" Pushover digest a day.
Schedule::job(SyncSteamWishlist::class)->dailyAt('18:30')->timezone('Europe/London');
Schedule::job(CheckWishlistDeals::class)->dailyAt('19:00')->timezone('Europe/London');

// Picks up details/tags for newly bought games; a no-op once everything's filled in.
Schedule::job(new FetchSteamGameDetails(limit: 50))->hourlyAt(15);

// Only re-checks games played since their last fetch (plus any never fetched).
Schedule::job(new FetchSteamAchievements(limit: 100))->hourlyAt(45);

Schedule::command('model:prune', ['--model' => [Alert::class, InterestCheck::class]])
    ->dailyAt('03:00')
    ->timezone('Europe/London');

// Off-site database backups to Cloudflare R2 (config/backup.php). Problems
// are sent to Pushover by App\Listeners\SendBackupProblemAlert. The health
// check runs in the morning so an alert doesn't arrive in the middle of the night.
Schedule::command('app:backup-database')->dailyAt('02:30')->timezone('Europe/London')->withoutOverlapping();

Schedule::command('backup:clean')->dailyAt('03:15')->timezone('Europe/London');

Schedule::command('backup:monitor')->dailyAt('09:30')->timezone('Europe/London');
