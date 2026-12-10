<?php

namespace App\Jobs;

use App\Models\Interest;
use App\Notifications\NewFestivalGigsAdded;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\Pushover\PushoverReceiver;

/**
 * Watches an already on-sale festival line-up for gigs being added.
 *
 * Unlike the other checkers this one never flips the interest to 'released':
 * further announcements keep coming, so it stays 'watching' and raises an
 * Alert + Pushover each time new gig cards appear on the page.
 */
class CheckComedyFestivalLineup implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(protected Interest $interest) {}

    public function handle(): void
    {
        /** @var array{url: string} $params */
        $params = $this->interest->provider_params;

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            ])->get($params['url']);

            $response->throw();

            $gigs = self::parseGigs($response->body());

            // A page with no cards at all is most likely a layout change or a
            // between-festivals placeholder. Don't record it as the new
            // baseline, or every gig would look "new" when cards come back.
            if ($gigs === []) {
                $this->interest->update(['status' => 'error', 'last_checked_at' => now()]);
                $this->logCheck($response, null, 'no_gigs_found', 'No gig cards found on the page');

                return;
            }

            $known = $this->knownGigs();
            $new = $known === null ? [] : array_diff_key($gigs, $known);

            $this->interest->update([
                'last_response_hash' => md5(implode("\n", array_keys($gigs))),
                'last_checked_at' => now(),
                'status' => 'watching',
            ]);

            $outcome = match (true) {
                $known === null => 'baseline',
                $new !== [] => 'new_gigs',
                default => 'checked_no_change',
            };

            $this->logCheck($response, $gigs, $outcome);

            if ($new !== []) {
                $this->notifyNewGigs(array_values($new));
            }
        } catch (\Throwable $e) {
            Log::warning("Interest check failed for {$this->interest->id}: {$e->getMessage()}");
            $this->interest->update(['status' => 'error', 'last_checked_at' => now()]);
            $this->logCheck(null, null, 'error', $e->getMessage());
        }
    }

    /**
     * Pull every gig card out of a Squarespace summary-block page, keyed by
     * the card's link (e.g. /whats-on/harry-hill-sat-2027), which is unique
     * per performance, unlike the title (Harry Hill plays two days).
     *
     * @return array<string, string> href => title
     */
    public static function parseGigs(string $html): array
    {
        preg_match_all(
            '/<a\s[^>]*href="([^"]+)"[^>]*class="summary-title-link"[^>]*>(.*?)<\/a>/si',
            $html,
            $matches,
            PREG_SET_ORDER,
        );

        $gigs = [];

        foreach ($matches as [, $href, $title]) {
            $gigs[$href] = trim(html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5));
        }

        return $gigs;
    }

    /**
     * The gig list from the most recent successful check, or null if there
     * hasn't been one yet (the first run just records a baseline).
     *
     * @return array<string, string>|null
     */
    protected function knownGigs(): ?array
    {
        $check = $this->interest->checks()
            ->whereIn('outcome', ['baseline', 'new_gigs', 'checked_no_change'])
            ->latest('id')
            ->first();

        $gigs = $check?->response_body['gigs'] ?? null;

        return is_array($gigs) ? $gigs : null;
    }

    /**
     * @param  array<int, string>  $titles
     */
    protected function notifyNewGigs(array $titles): void
    {
        $count = count($titles);

        $this->interest->alerts()->create([
            'title' => "{$count} new gig(s) at {$this->interest->name}: ".implode(', ', $titles),
            'detected_at' => now(),
            'notified_at' => now(),
        ]);

        Notification::route('pushover', PushoverReceiver::withUserKey(config('services.pushover.user_key'))
            ->withApplicationToken(config('services.pushover.token')))
            ->notify(new NewFestivalGigsAdded($this->interest, $titles));
    }

    /**
     * @param  array<string, string>|null  $gigs
     */
    protected function logCheck(?Response $response, ?array $gigs, string $outcome, ?string $error = null): void
    {
        $this->interest->checks()->create([
            'http_status' => $response?->status(),
            'response_body' => $response !== null ? ['gigs' => $gigs, 'html' => $response->body()] : null,
            'outcome' => $outcome,
            'error_message' => $error,
        ]);
    }
}
