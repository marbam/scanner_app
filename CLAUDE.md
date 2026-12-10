# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

A single-user Laravel app, originally built to watch for things going on sale/becoming available (flight fares, ticket on-sale dates, festival tickets) and push a Pushover notification the moment one does. It has since grown into more of a personal dashboard/utility app — see "Beyond the sale-watcher: other features" below for the Facebook/Twitter memories browser, the Bristol advertisement-planning scanner, the habit tracker, the film/TV watching log, the Steam game picker, and the two browser games. Built from the Laravel Livewire + Flux starter kit (Fortify auth). There is no public registration — this app is for one person only, created via an artisan command.

Local dev runs on Laravel Herd at `http://scanner_app.test`. Production is a single DigitalOcean droplet at `https://scanner.marbam.uk`, behind Cloudflare (proxied — see "Production" below).

## Commands

```bash
# Install and set up from scratch (copies .env, generates key, migrates, builds assets)
composer setup

# Local dev server + queue listener + Vite, all at once
composer dev

# Format code (Laravel Pint)
composer lint
composer lint:check          # check only, no changes (what CI runs)

# Static analysis (PHPStan/Larastan, level 7, on app/bootstrap/config/database/routes)
composer types:check

# Full test suite (config:clear, lint:check, types:check, then Pest)
composer test
composer ci:check            # same as `test`, used by GitHub Actions

# Run a single test file or filter
php artisan test tests/Feature/CheckRyanairAvailabilityTest.php
php artisan test --filter="matches the specific watched day"

# Create/update the one owner user from OWNER_NAME/OWNER_EMAIL/OWNER_PASSWORD in .env
php artisan app:create-owner-user
```

PHPStan needs more than the default 128M memory limit locally on Windows/Herd — run with `vendor/bin/phpstan analyse --memory-limit=1G` if `composer types:check` OOMs.

## Architecture

### Domain model: Interest → InterestCheck → Alert

- **`Interest`** (`app/Models/Interest.php`) is a single thing being watched — a flight route/date, a ticket on-sale, etc. Key columns: `provider` (a string key like `ryanair` that selects which job/logic handles it), `provider_params` (JSON, shape depends on the provider — e.g. Ryanair's is `{origin, destination, month, day}`), `status` (`watching` / `released` / `error`), `enabled` (the user's kill switch — checkers must respect this), `last_response_hash` (used to skip re-processing an unchanged response).
- **`InterestCheck`** logs every single check attempt against an interest, including the full raw JSON `response_body` — this is deliberate (see the project brief in git history) so responses can be reviewed for debugging, not just the derived outcome.
- **`Alert`** is created only when an interest's status flips to `released` — this is what the "Scans" dashboard surfaces as "something went live."

There's no UI for creating `Interest` rows — they're defined in `database/seeders/InterestSeeder.php`, version-controlled and idempotent (matched on `name` via `firstOrCreate`, so re-running never touches an existing row's `status`/`enabled`/history — it only adds missing ones). `DatabaseSeeder` calls it automatically, so `composer setup`/fresh installs pick it up; in production, adding a new watch means adding an entry to `InterestSeeder` and running `php artisan db:seed --class=InterestSeeder` specifically — never a bare `php artisan db:seed`, since `DatabaseSeeder` also creates a throwaway `Test User` on every run.

### Provider/checker pattern

Each `provider` value corresponds to one Job class that knows how to check that source. Four run on the droplet's own scheduler: `ryanair` (`app/Jobs/CheckRyanairAvailability.php`), `wells_comedy_festival` (`app/Jobs/CheckComedyFestivalOnSale.php`), `showcase_cinemas` (`app/Jobs/CheckShowcaseCinemaOnSale.php`), and `ticketmaster` (`app/Jobs/CheckTicketmasterEventOnSale.php`). The scheduler in `routes/console.php` has one `Schedule::call` block per provider, each querying `Interest::where('provider', <key>)->where('enabled', true)->where('status', '!=', 'released')` and dispatching the matching job. `ryanair` and `wells_comedy_festival` run once daily at 9am UK time (`dailyAt('09:00')->timezone('Europe/London')`, so it stays 9am local across the BST/GMT switch even though the app timezone is UTC); `showcase_cinemas` runs three times a day (`cron('0 9,13,17 * * *')->timezone('Europe/London')`, same DST-safe timezone handling — 9am/1pm/5pm local, not UTC); `ticketmaster` runs at 10am and 11am local (`cron('0 10,11 * * *')->timezone('Europe/London')`) — deliberately after, not at, 9am, since Foo Fighters on-sales reportedly land at 9 or 10am and a 9am-only check could run moments before that day's on-sale actually goes live. Adding a new checker type that can be reached with a plain server-side HTTP request means: a new Job class following this same log-every-attempt/hash-diff/notify-on-release shape, a new `provider` value, and a new scheduler entry.

`CheckRyanairAvailability` matches fares by the specific `day` in `provider_params`, not just "does the month have any fares at all" — Ryanair's FareFinder endpoint returns per-day fare data for the whole queried month, and the route doesn't fly every day, so month-level matching produces false positives. Always match on the specific day being watched.

`CheckComedyFestivalOnSale` is a plain HTML scraper, not a JSON API call — Wells Comedy Festival (`wellscomfest.com`, Squarespace) server-renders its `/whats-on-by-day` page, so a plain `Http::get` (no JS execution needed) sees the real content. `provider_params` is `{url, not_on_sale_text}`: between festivals the page shows a fixed message (e.g. "The 2026 festival is now over"); release is detected as that `not_on_sale_text` string disappearing from the response body once the next festival's line-up/booking goes live. Because the response isn't JSON, `response_body` is stored as `['html' => $response->body()]` to fit the `interest_checks.response_body` JSON column and the model's array cast.

`CheckComedyFestivalLineup` (provider `wells_comedy_lineup`, params `{url}`) watches the same page *after* tickets are on sale, for gigs added in later announcements. It runs at 09:05/13:05/17:05 UK time. It never sets `released`: the interest stays `watching`, and the scheduler block has no status filter. Gig cards are the Squarespace `summary-title-link` anchors, keyed by `href` (e.g. `/whats-on/harry-hill-sat-2027`). Hrefs are unique per performance, but titles aren't, since one act can play two days. Each check stores the parsed list as `response_body['gigs']` next to the HTML. The next check compares against the latest successful check's list and sends one Alert + Pushover (`NewFestivalGigsAdded`) naming the new gigs. The first run only records a baseline. A removed gig doesn't notify. A page with zero cards counts as an error (`no_gigs_found`) and isn't used as the baseline, so a broken layout doesn't make every gig look new later. Each festival year gets its own interest. For 2028, re-arm the original `Wells Comedy Festival` on-sale interest (set it back to `watching`), and add a fresh line-up interest once tickets are on sale.

`CheckShowcaseCinemaOnSale` hits Showcase Cinemas' own (undocumented but unauthenticated) frontend API — `showcasecinemas.co.uk/api/gatsby-source-boxofficeapi/participatingTheaters?movieIds=<id>` — which returns the list of theatre codes currently selling tickets for that film. `provider_params` is `{movie_id, theater_code}`; release is detected by the specific `theater_code` (e.g. `X06JH` for Showcase Bristol Avonmeads) appearing in that list, not just "is it on sale anywhere" — same reasoning as the Ryanair day-matching, since different Showcase venues go on sale on different days.

`CheckTicketmasterEventOnSale` uses Ticketmaster's official, free Discovery API (`app.ticketmaster.com/discovery/v2/events.json`, needs `TICKETMASTER_API_KEY` from developer.ticketmaster.com — 5,000 calls/day, no scraping involved) instead of hitting the artist's own site, since e.g. `foofighters.com` is Cloudflare-blocked the same way Odeon is. `provider_params` is `{attraction_id, country_code}` — matched by Ticketmaster's canonical `attractionId` (looked up once via the `/discovery/v2/attractions.json?keyword=` search), **not** a free-text `keyword` search: querying by keyword for e.g. "Foo Fighters" returns dozens of unrelated tribute acts that are also "on sale", which false-positives immediately. Release is detected by `page.totalElements > 0` — for an artist with no announced shows, there's no specific venue/day/theatre to narrow to yet (unlike the other checkers), so "does any event exist for this exact attraction in this country at all" is the announcement/on-sale signal.

#### Odeon: webhook-driven provider (Cloudflare blocks server-side requests)

Odeon's site sits behind Cloudflare bot management (`cdn-cgi/challenge-platform`) and returns a 403 to any plain `Http::get`/`curl`-style request — confirmed against both the page HTML and its `/api/omnia/v1/...` JSON endpoints. A real browser is required to get past the JS challenge, which isn't something to run on this app's 1GB droplet. Instead, the `odeon` provider is checked externally:

**Known limitation (as of 2026-08-26): this doesn't currently work at all.** Cloudflare's bot management now blocks or Managed-Challenges the GitHub Actions Playwright browser regardless of user-agent/client-hints consistency or fingerprint patching (`navigator.webdriver`, plugins, etc. — see `.github/scripts/odeon-check/check.mjs`'s `chromium.launch`/`addInitScript` calls). From GitHub Actions' datacenter IPs it's a flat block page; even from a residential IP the same script hits a Managed Challenge interstitial ("Performing security verification") that never resolves, because that challenge is specifically designed to detect and withhold clearance from headless/automated browsers. The script fails loudly on either page (`throw` in `check.mjs`) rather than silently reporting `on_sale=false`, so a GitHub Actions run failure is the current, correct signal — it does not mean the check ran and found nothing. Getting past this reliably would need either a paid Cloudflare-solving browser service or a non-datacenter proxy, neither of which is set up; until then, these two Odeon interests (`Avengers: Doomsday` / `Avengers: Endgame (Re-release)` at Odeon Cabot Circus) need checking manually.

**Schedule paused (as of 2026-08-28):** since every run fails by design (above), the `schedule:` cron trigger was removed from `odeon-check.yml` to stop the resulting GitHub failure-notification emails — the workflow now only runs via manual `workflow_dispatch`. Note the interests' `enabled` flag on the `/scans` board does **not** control this: that flag only gates the in-process providers the Laravel scheduler dispatches (`Interest::where('enabled', true)` in `routes/console.php`), and this GitHub Actions workflow never queries the database at all. Re-add a `schedule:` trigger once a real fix (paid Cloudflare-solving browser or non-datacenter proxy) is in place.

- `.github/workflows/odeon-check.yml` runs via `workflow_dispatch` (manual trigger only, schedule paused — see above) — GitHub Actions cron is UTC-only with no timezone support, so a resumed schedule would drift an hour against UK local time during BST, which was fine since these were rough checks, not the DST-safe precision the droplet's own Laravel scheduler gives the other providers — and drives `.github/scripts/odeon-check/check.mjs`, a small Playwright script that loads the target Odeon cinema page (currently `odeon.co.uk/cinemas/bristol/`, i.e. ODEON Luxe Bristol at Cabot Circus — the film's own `/films/<slug>/<id>/` page also exists but only the per-cinema "now showing" listing tells you whether *this* cinema has it on sale), and checks whether the watched film's title appears in that page's text — the same page only lists films currently bookable there, so title-presence is the on-sale signal (mirrors the Comedy Festival checker's text-presence approach).
- The script POSTs `{interest_id, on_sale, snapshot}` to `POST /api/cinema-checks` (`routes/api.php`, `app/Http/Controllers/CinemaCheckWebhookController.php`), authenticated by a shared secret compared with `hash_equals` in `X-Webhook-Token` (`app/Http/Middleware/VerifyCinemaWebhookToken.php`, config `services.cinema_webhook.token` / env `CINEMA_WEBHOOK_TOKEN`, mirrored as a GitHub Actions secret of the same name). The controller does the same hash-diff/log/notify-on-release work the in-process Jobs do, so this provider still shows up in `InterestCheck` history and the Scans dashboard like every other one.
- Needed secrets/vars on the GitHub side: repo secret `CINEMA_WEBHOOK_TOKEN` (same value as the app's env var, shared across all films) and one repo variable per watched film — e.g. `ODEON_AVENGERS_DOOMSDAY_INTEREST_ID`, `ODEON_AVENGERS_ENDGAME_INTEREST_ID` — holding the `interests.id` row to report against. Each film is its own job in `odeon-check.yml` (not a matrix), since GitHub Actions' `vars`/`secrets` contexts don't support dynamic key lookup from matrix values cleanly. Extending this to another film means: a new `Interest` row, a new job block in `odeon-check.yml` (copy an existing one, change the title/env), and a matching repo variable — same cinema page (`odeon.co.uk/cinemas/bristol/`) is reused since it lists whatever's currently on sale there, no per-film URL needed.
- This is the only provider whose "Job" doesn't live in `app/Jobs` — there's deliberately no scheduled Laravel Job for `odeon`; the scheduler blocks in `routes/console.php` only cover providers reachable by plain server-side HTTP.

### Notifications: Pushover on-demand routing gotcha

`Notification::route('pushover', ...)` must be passed a `NotificationChannels\Pushover\PushoverReceiver` instance (`PushoverReceiver::withUserKey($key)->withApplicationToken($token)`), **not** a raw array. Passing an array compiles fine and passes tests under `Notification::fake()`, but crashes in production the moment it hits a real send (`Call to a member function toArray() on array` inside the package's `PushoverChannel`). Because `PushoverReceiver` construction happens in application code (not inside the fakeable channel), tests must seed `services.pushover.user_key`/`token` config with dummy values *before* calling code that constructs a receiver, even under `Notification::fake()` — see `beforeEach()` in `tests/Feature/CheckRyanairAvailabilityTest.php`.

### Livewire 4 view path convention

A component named `Index` inside a namespaced folder — e.g. `App\Livewire\Interests\Index` — resolves to `resources/views/livewire/interests.blade.php`, **not** `resources/views/livewire/interests/index.blade.php` as Livewire 3 conventions would suggest. This differs from `Settings\Profile` → `livewire/settings/profile.blade.php`, which follows the pattern you'd expect.

## Beyond the sale-watcher: other features

The app has grown into a general personal dashboard beyond the Interest/InterestCheck/Alert sale-watching described above. None of this is documented in the original project brief, so it's outlined here instead.

### Dashboard (`/dashboard`)

`App\Livewire\Dashboard\Index` (view: `resources/views/livewire/dashboard.blade.php`) is the landing page and is deliberately mobile-first — the owner checks it on their phone first thing in the morning. It surfaces six things at a glance, each with a "View all" link to the full page:
- **Coming up**: active `YearlyEvent`s (see "Reminders" below) falling within the next `YearlyEvent::DAYS_BEFORE` (28) days, today included, soonest first, using UK dates. "View all" goes to `reminders/yearly`.
- **Your highlights**: `DayHighlight`s from exactly a week ago, a month ago, and this day in earlier years, using UK dates, one card per day (a day can have several). Today's own highlights are left out. "View all" goes to `highlights` (`App\Livewire\Highlights\History`, view `livewire/highlights/history.blade.php`): every highlight grouped by day, newest first, searchable by text and filterable by year. Quick buttons above the cards go to Your Day, Add highlight and What did you do?.
- **Facebook memories** and **Twitter memories** for today's date across all past years (same query shape as the two Memories pages below, just filtered to today and rendered compactly).
- **Scans gone live** — `Alert`s (see "Domain model" above) with `detected_at` in the last 24 hours, so a released Interest shows up here as well as in the Pushover notification, without a separate trip to `/scans`.
- **New Bristol adverts** found in the last 24 hours (`PlanningApplication::where('created_at', '>=', now()->subDay())`).

### Facebook posts and memories

`App\Models\FacebookPost` stores posts imported from a Facebook data export via `php artisan app:import-facebook-posts <path to your_posts__check_ins__photos_and_videos_1.json>` (`app/Console/Commands/ImportFacebookPosts.php`, idempotent/safe to re-run). Two Livewire pages read this table:
- `facebook/posts` (`App\Livewire\Facebook\Posts\Index`) — a searchable, paginated list of every post, with delete.
- `facebook/memories` (`App\Livewire\Facebook\Memories\Index`) — "on this day" browsing: pick a date (defaults to today, `#[Url]`-bound, prev/next/today controls) and see every post made on that month/day across all years, grouped by year.

### Twitter/X memories

`App\Models\Tweet` stores tweets imported from a Twitter/X data export via `php artisan app:import-tweets <path to tweets.js>` (`app/Console/Commands/ImportTweets.php` — strips the `window.YTD.tweets.part0 = ...` JS-assignment wrapper Twitter's export uses before parsing as JSON). `twitter/memories` (`App\Livewire\Twitter\Memories\Index`) is the same "on this day, grouped by year" pattern as the Facebook memories page, just with no separate "all tweets" listing page.

### Bristol advertisement planning scanner (`bristol-adverts`)

`App\Jobs\ScanBristolAdvertPlanningApplications` (scheduled daily at 08:00 UK time in `routes/console.php`) polls Bristol City Council's public, unauthenticated ArcGIS feature service (`maps2.bristol.gov.uk/.../MapServer/2/query`) rather than the council's own planning portal (`pa.bristol.gov.uk`), which sits behind session/anti-crawling protection and 500s on plain GETs. It filters for `REFVAL LIKE '%/A'` (Bristol's reference suffix for advertisement consent applications — more reliable than text-matching "advert" in the free-text proposal field, which also catches unrelated things like defibrillator cabinets) `AND DEC_DATE IS NULL` (still pending). New references trigger a Pushover notification (`NewPlanningApplicationsFound`). Respects a per-user kill switch, `User::bristol_adverts_scan_enabled` (toggled from the `bristol-adverts` page itself, separate from the `Interest.enabled` flag used by the sale-watching providers). `App\Livewire\PlanningApplications\Index` lists every application found, with a "viewed" toggle and a link out to the council's search page (deep links are blocked, so the reference has to be pasted in manually).

### Habit tracker (`habits/*`)

`App\Models\HabitActivity` (a trackable habit — name, colour, weight, `value_type`, sort order, optional `archived_at`) has many `App\Models\HabitEntry` (one row per activity per date, `completed` boolean + optional numeric `value`). Three Livewire pages: `habits/tracker`, `habits/summary`, `habits/activities` (manage the activity list). Habits are logged only through Your Day's habits step (the standalone `habits/log` page was removed to declutter the sidebar). `App\Jobs\SendHabitLogReminder` runs daily at 20:00 UK time and sends a Pushover reminder (linking to Your Day) unless a `HabitEntry` already exists for today — i.e. it's skipped once today's habits have been logged.

### Watching log

Day-by-day log of films and TV episodes watched. `App\Models\WatchTitle` is one film or show (`media_type` is `movie` or `tv`, TMDB's own naming), with details copied from TMDB (`title`, `year`, `poster_path`, `runtime`). `App\Models\WatchEntry` is one viewing on one `watched_on` date, with `location` (`home`/`cinema`) for films. Shows are logged at most once per show per day, with no season/episode: episode tracking was tried first and dropped because entering episode numbers was too fiddly to keep up (migration `2026_11_10_120000_drop_episode_tracking_from_watch_tables` removed the columns). Keep the TV side one-tap. There's deliberately no progress tracking or rating. A film watched over two evenings is just two entries, and "films watched this year" counts distinct `watch_title_id`s.

`App\Support\Tmdb` wraps the free TMDB API (`TMDB_API_KEY` → `services.tmdb.key`). It accepts either the short v3 API key (sent as `?api_key=`) or the long read access token (a JWT starting `eyJ`, sent as a bearer token). Searches are cached for a day. `import()` fetches full details and upserts the `WatchTitle`. TMDB's terms require a credit, which is `resources/views/livewire/watching/partials/tmdb-credit.blade.php`. Without a key, search falls back to your own history only.

There are no standalone watching pages any more: `watching/today`, `watching/backdate` and `watching/history` were removed to declutter the sidebar, since Your Day / Backdate your day cover logging and the Year/Month in review pages cover totals. Watching is logged through Your Day's TV and Films steps.

`App\Livewire\Watching\Today` has no route of its own, but it stays: it's the base class of `Day\Index` (and so `Day\Backdate`), holds all the TV/films step logic, and its tests (`WatchingTodayTest`) exercise that logic directly. Its own view `livewire/watching/today.blade.php` is only rendered by those tests now; `Day\Index` overrides `render()`. How the step behaves:
- A step flow (`step` is `tv` → `films` → `done`, `#[Url]`-bound). TV shows a "Recently watched" list (`recentShows()`): every show watched in the last 15 days (`RECENT_SHOW_DAYS`, counted back from the page's date and including it), once each, ticked if logged on that date. Tapping toggles it, like the habit log. It's ordered by the last watch *before* that date, so ticking doesn't reorder it, and shows first watched that day go at the top. A show picked from search is logged straight away. Films offers ones watched in the last 14 days but not yet on that date, for finishing a film started earlier in the week, and picking one opens a Home/Cinema choice before adding. Search shows matching history first, then TMDB results minus anything already in history. The date is today in UK time unless `isBackdating()` returns true (as `Day\Backdate` does), in which case past dates are allowed and future ones refused; `normalisedDate()` enforces this against client changes.

The step body and summary are partials (`watching/partials/step.blade.php`, `summary.blade.php`, `step-tabs.blade.php`), so Your Day (below) reuses them. In the step, search sits above the "Recently watched" / "Watched recently" lists.

### Your day (`day`)

`App\Livewire\Day\Index` (view `livewire/day.blade.php`) is the single daily screen: Habits → TV → Films → Books → Did (diary) → Highlights → Done, with a summary of all of it at the end. The Highlights step uses `App\Livewire\Concerns\LogsHighlights` and `highlights/partials/editor.blade.php`: a day can have any number of `App\Models\DayHighlight` rows (the unique index on `date` was dropped in `2026_12_05_120000_allow_several_highlights_per_day`), each editable or deletable, plus an "add" box. Clearing a highlight while editing deletes it. The step's next button also adds whatever is left in the box, and its label ("Skip" / "Save" / "All done") is driven by Alpine from `$wire.newHighlight`, so it follows what's typed before any round trip. `setDate()` clears half-written text when the date changes. `highlights/add` (`App\Livewire\Highlights\Add`) is a standalone quick-add page for today (UK date, `#[Locked]`), for jotting highlights down during the day. It extends `Watching\Today` (so it's always today in UK time) and overrides `STEPS`. `Today` uses `static::STEPS` and `nextStep()` so subclasses can add steps. The habits step uses the `App\Livewire\Concerns\LogsHabits` trait and `habits/partials/list.blade.php`. The 8pm habit reminder links here. `day/backdate` (`App\Livewire\Day\Backdate`) is the same page for an earlier date (defaults to yesterday, date picker, future dates refused), extending `Day\Index` with `isBackdating()` returning true. Its `date` is `#[Url]`-bound, so `day/backdate?date=2026-10-01&step=highlight` opens that day directly. The highlights history page links each entry this way. `?step=books` opens it on the books step. To add another daily tracker: add it to `STEPS`, add a branch in the view, and add it to the summary.

**Books step** (`App\Livewire\Concerns\LogsBooks`, view `books/partials/step.blade.php`): `App\Models\Book` (title, author, year, Open Library `cover_id`, `open_library_key` null for hand-typed books) has many `App\Models\BookEntry` (one per book per `read_on` date, unique index). It works like TV: a "Recently read" list of every book read in the last 30 days (`RECENT_BOOK_DAYS`), ticked or unticked in one tap. Search comes first: your own books (title or author), then Open Library, then an "Add as typed" option that reuses an existing typed book with the same title. `App\Support\OpenLibrary` calls Open Library's free search API (no key). Open Library asks for a descriptive User-Agent and low volumes, so searches are cached for a day. 

Finishing: `books.finished_on` is the day a book was (most recently) finished, set by the "Finished" button on a Recently read row (`toggleFinished()`, which also logs it as read that day; tapping again the same day undoes it). A finished book stays in Recently read on its finish day, so it can be undone, then drops out. A book is only "finished" while nothing is logged after `finished_on`: reading it again (picked from search) makes it a re-read, back to "reading" until it's finished again, which moves `finished_on` on. `Book::scopeFinished()`/`scopeReading()` and `isFinished()` encode this rule.

`books/history` (`App\Livewire\Books\History`, view `livewire/books/history.blade.php`): every book, most recently read first, with Reading/Finished status, the number of days read and the first–last date span. It's searchable by title or author and filterable by status and year, with totals for books, finished and days reading.

**Diary step ("What did you do?")** (`App\Livewire\Concerns\LogsDiary`, view `diary/partials/editor.blade.php`): short notes, any number per day, saved to `App\Models\DiaryEntry` (`date`, `area`, `body`). `area` is one of `DiaryEntry::AREAS` (`work`, `family`, `other`; badge colours in `AREA_COLOURS`). The add box remembers the last area picked, for a run of notes in one area. Notes are listed by area, in `AREAS` order, then in the order they were added. They're for reflecting back on later, not a to-do list: no times and no status. Editing works like highlights (clearing a note deletes it). `diary/add` (`App\Livewire\Diary\Add`) is the standalone quick-add page for today. `diary` (`App\Livewire\Diary\History`) lists every note grouped by day, searchable and filterable by area and year. It paginates by distinct day (`groupBy('date')`), so a day's notes never split across pages, and each day links to `day/backdate?date=…&step=diary`. Date-cast columns are stored as `Y-m-d 00:00:00`, so matching raw dates uses `getRawOriginal('date')` or `whereDate`, not plain `Y-m-d` strings.

### Year in review (`review`)

`App\Livewire\Review\Index` (view `livewire/review.blade.php`) summarises TV, films, Steam games, books and habits over a `#[Url]`-bound `period`: `ytd` (1 January to today) or `365` (the last 365 days, including today), in UK dates. The date range is the `range` computed property, named so it doesn't clash with `$period`.
- **Days of data:** each section shows how many days of the period it has data for, via `coverage()`. That runs from the later of the period start and the tracker's first-ever record (`min()` of its date column) to today.
- **Games:** the overall average is total minutes ÷ days of games data. Each game's average is its minutes ÷ the days it was played.
- **Books:** "finished" uses `Book::finished()` with `finished_on` in the period, the same rule as Reading history.
- **Habits:** active habits are always listed, archived ones only if they were done in the period. Percentages are of the days with habit data.

**Month in review** (`review/month`, `App\Livewire\Review\Month`) is the same page over shorter periods: `mtd` (1st of this month to today) or `30` (the last 30 days, including today). It extends `Review\Index` and overrides `periods()`, `periodStart()` and `heading()`. Both render `livewire/review.blade.php` via `Index::render()`, and each links to the other. Gotcha: PHP turns numeric period keys (`'30'`, `'365'`) into ints in the `periods()` array, so the view compares `$period === (string) $key`.

### What to play (`games`)

Rule-based (no AI) game picker over the owner's Steam library. `App\Models\SteamGame` is filled by two jobs: `SyncSteamLibrary` (official `IPlayerService/GetOwnedGames`, daily 04:00 UK; needs `STEAM_API_KEY` + `STEAM_ID` and the profile's "Game details" set to Public) and `FetchSteamGameDetails` (hourly, 50 games per run; store type/genres/categories from the unofficial `store.steampowered.com/api/appdetails`, community tags from SteamSpy, throttled ~1.5s per game). Re-syncs only update library fields, never the owner's `never_suggest`/`skipped_until` choices. Initial fill: `php artisan app:sync-steam-library` then `php artisan app:sync-steam-game-details` (~25 min for ~630 games; safe to re-run, it resumes). SteamSpy tag names are hyphenated (`Rogue-like`, `Rogue-lite`, `Base-Building`).

Achievement progress (`achievements_total`/`achievements_unlocked`; null = unknown, total 0 = game has none) comes from `FetchSteamAchievements` (official `ISteamUserStats/GetPlayerAchievements`, hourly at :45, initial fill via `php artisan app:sync-steam-achievements`). It only re-fetches games played since their last fetch. Steam returns HTTP 400 "no stats" for games without achievements (stored as 0) and a permanent HTTP 500 for a few specific apps (stored as unknown and skipped; three 5xx in a row stops the batch as an outage). The suggestions page hides 100%-complete games by default via a toggle.

Play log: `SyncSteamLibrary` also records `App\Models\SteamGamePlay` rows (one per game per UK date, plus minutes). Steam has no play-history API, so each sync compares every game's `playtime_forever`/`last_played_at` with the previous sync. A game whose total went up or whose last-played time moved is logged against the UK date of its latest session. The very first import logs nothing, since there's no earlier sync to compare with. Because the sync runs once a day, play on two different days between syncs all lands on the later date. View it on the `games/played` page (`App\Livewire\Games\Played`, grouped by day over 7/30/90/365 days) or with `php artisan app:steam-play-log [--days=14]`.

`App\Support\GameSuggester` scores eligible games against tag weights in `config/steam_moods.php` (tune suggestions there), weighting a game's top tags more heavily, then draws a few at random from the top `pool_size`. Single-player rule: a game is excluded only if Steam lists it as multiplayer and *not* single-player — games with both (e.g. Ticket to Ride vs AI) stay in. `App\Livewire\Games\Index` (view `livewire/games.blade.php`) is the question/results page.

### Reminders (`reminders`, `reminders/yearly`)

`App\Models\Reminder` holds daily/weekly reminders (time + days of week, optional fire-once), sent by `SendDueReminders` every minute. `App\Models\YearlyEvent` holds yearly life events (`label`, `date`, `remind_before`, `is_active`). Only the month and day of `date` matter; the year is kept as entered. `SendYearlyEventReminders` runs daily at 09:00 UK and sends a Pushover on the day, plus one `YearlyEvent::DAYS_BEFORE` (28) days ahead when `remind_before` is on. A 29 February event falls on 28 February in non-leap years (`occursOn()`/`nextOccurrence()`). `App\Livewire\Reminders\Yearly` (view `livewire/reminders/yearly.blade.php`) lists events soonest-first with add/edit/toggle/delete.

### Play: Squares and Amoeba

Two standalone browser toys under `/squares` and `/amoeba`, no persistence/models — pure in-memory Livewire component state per page load:
- `App\Livewire\Squares\Board` — a 10×10 grid of four colours that animates itself via Livewire polling (`step()`), spreading colour into neighbours each tick until one colour dominates.
- `App\Livewire\Amoeba\Board` — a 7×7 territory-capture game against a minimax AI (`AI_DEPTH = 3`), corners-start layout, played by the user as one colour against the computer.

### Single-user auth

Registration is fully removed, not just hidden: `Features::registration()` is absent from `config/fortify.php`'s feature list, so Fortify never registers the `/register` routes at all, and `app/Actions/Fortify/CreateNewUser.php` doesn't exist. The only way to create the account is `php artisan app:create-owner-user`, which reads `OWNER_NAME`/`OWNER_EMAIL`/`OWNER_PASSWORD` from `.env` (via `config/owner.php`) and does an idempotent `updateOrCreate` — safe to re-run after changing the password in `.env`. `User::$fillable` is set via a `#[Fillable(...)]` attribute restricted to `['name', 'email', 'password']`, so anything else (like `email_verified_at`) needs `forceFill()`.

### Bot/scraper hardening

`public/robots.txt` disallows everything. `/` redirects guests to `/login` and authenticated users to `/dashboard` — there's no public page to crawl or index. Login, 2FA, passkeys, and `/pushover-test` are all rate-limited (see `app/Providers/FortifyServiceProvider.php` and the route definitions in `routes/web.php`).

## Production

Deployed manually (no CI/CD pipeline) to a DigitalOcean droplet (`167.71.140.85`, Ubuntu 24.04, 1GB RAM + 1GB swap) at `/var/www/scanner_app`, owned by `www-data`. Deploy is `git pull` + `composer install --no-dev` + `npm run build` + `php artisan migrate --force` as needed, run as `sudo -u www-data`, then `systemctl restart scanner-queue`.

- **Route/event cache**: production caches routes and events (`bootstrap/cache/routes-v7.php`, `events.php`) but not config. After any deploy that adds or changes routes, run `php artisan route:cache && php artisan event:cache && php artisan view:clear` as `www-data`, or new pages 404. Since config isn't cached, `.env` edits take effect immediately.

- **DNS/WAF**: `scanner.marbam.uk` is proxied through Cloudflare (orange cloud). SSL/TLS mode is "Full". The DigitalOcean firewall only allows inbound 80/443 from Cloudflare's published IP ranges — direct-IP access bypassing Cloudflare is blocked. nginx's `realip` module (`/etc/nginx/conf.d/cloudflare-realip.conf`) rewrites `$remote_addr` from Cloudflare's `CF-Connecting-IP` header so Laravel's rate limiters and logs see real visitor IPs, not Cloudflare's edge IP — this is safe only because the firewall already restricts who can reach nginx at all.
- **TLS**: Let's Encrypt via certbot, auto-renewing.
- **Queue**: `scanner-queue` systemd service runs `artisan queue:work`, `Restart=always`, recycles hourly (`--max-time=3600`).
- **Scheduler**: `www-data`'s crontab runs `php artisan schedule:run` every minute — this is what actually triggers the `routes/console.php` schedule (daily 9am UK-time checks etc.).
- **Database backups**: the production DB is SQLite (`database/database.sqlite`). `php artisan app:backup-database` (`app/Console/Commands/BackupDatabase.php`, daily 02:30 UK) takes a consistent snapshot with `VACUUM INTO` into `storage/app/backup-snapshot/`, then runs spatie/laravel-backup's `backup:run --only-files` to zip it with AES-256 (`BACKUP_ARCHIVE_PASSWORD`) and upload it to the `r2` disk (Cloudflare R2, `R2_*` env vars, see `config/filesystems.php`). The unencrypted snapshot is deleted afterwards. The package's own SQLite dump isn't used because it needs the `sqlite3` CLI, which isn't installed on the droplet. `backup:clean` (03:15) applies the retention in `config/backup.php`. `backup:monitor` (09:30) checks the newest backup is under a day old. The package's own notifications are switched off; failures and unhealthy checks go to Pushover via `App\Listeners\SendBackupProblemAlert` (found by event discovery, so it's in the event cache). **To restore:** download the newest zip from the R2 bucket's `scanner_app/` folder, unzip `database.sqlite` with the archive password, stop the queue (`systemctl stop scanner-queue`), replace `database/database.sqlite` (owned by `www-data`), and start the queue again. The `.env` (especially `APP_KEY`) is backed up separately by the owner. DigitalOcean weekly droplet backups are also enabled as a whole-server fallback.
- **Known deferred item**: the droplet's kernel is intentionally held back from the latest security update (`apt-get upgrade` pulled in a kernel bump that hung the 1GB/1-vCPU box mid-`initramfs` rebuild once already) — do a deliberate, isolated `apt-get dist-upgrade` for kernel updates rather than a blanket upgrade, and not while anything else is mid-deploy.
- Root SSH login is intentionally left enabled (single-operator box, key-only auth already enforced) — not an oversight.
