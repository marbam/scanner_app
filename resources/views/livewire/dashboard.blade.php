<div class="flex h-full w-full flex-1 flex-col gap-8">
    <div>
        <flux:heading size="xl">{{ __('Dashboard') }}</flux:heading>
        <flux:subheading>{{ __('What happened on this day, and what\'s new in the last 24 hours.') }}</flux:subheading>
    </div>

    <div class="flex flex-wrap gap-2">
        <flux:button :href="route('day')" wire:navigate icon="sun" variant="primary">
            {{ __('Log your day') }}
        </flux:button>
        <flux:button :href="route('highlights.add')" wire:navigate icon="sparkles">
            {{ __('Add highlight') }}
        </flux:button>
        <flux:button :href="route('diary.add')" wire:navigate icon="pencil-square">
            {{ __('What did you do?') }}
        </flux:button>
    </div>

    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
        <div class="flex items-center justify-between gap-4">
            <flux:heading size="lg">{{ __('Your highlights') }}</flux:heading>
            <flux:button href="{{ route('highlights.history') }}" size="sm" variant="ghost" icon-trailing="chevron-right" wire:navigate>
                {{ __('View all') }}
            </flux:button>
        </div>

        <div class="flex flex-col gap-3">
            @forelse ($this->highlightMemories as ['when' => $when, 'years_ago' => $yearsAgo, 'date' => $day, 'highlights' => $highlights])
                @php
                    $label = match ($when) {
                        'week' => __('A week ago'),
                        'month' => __('A month ago'),
                        default => trans_choice(':count year ago|:count years ago', $yearsAgo, ['count' => $yearsAgo]),
                    };
                @endphp

                <div wire:key="dashboard-highlights-{{ $day->toDateString() }}" class="flex flex-col gap-1 rounded-lg border-l-4 border-amber-400 bg-amber-50/50 p-3 shadow-sm dark:border-amber-500 dark:bg-amber-950/20">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading size="sm">{{ $day->format('l j F Y') }}</flux:heading>
                        <flux:badge size="sm" color="amber">{{ $label }}</flux:badge>
                    </div>
                    @foreach ($highlights as $highlight)
                        <flux:text wire:key="dashboard-highlight-{{ $highlight->id }}" class="whitespace-pre-line break-words">{{ $highlight->body }}</flux:text>
                    @endforeach
                </div>
            @empty
                <flux:text class="text-center text-zinc-500">{{ __('No highlights from a week ago, a month ago or this day in past years yet.') }}</flux:text>
            @endforelse
        </div>
    </div>

    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
        <div class="flex items-center justify-between gap-4">
            <flux:heading size="lg">{{ __('Coming up') }}</flux:heading>
            <flux:button href="{{ route('reminders.yearly') }}" size="sm" variant="ghost" icon-trailing="chevron-right" wire:navigate>
                {{ __('View all') }}
            </flux:button>
        </div>

        <div class="flex flex-col gap-3">
            @forelse ($this->upcomingYearlyEvents as ['event' => $event, 'on' => $on, 'days_away' => $daysAway])
                <div wire:key="dashboard-yearly-{{ $event->id }}" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border-l-4 border-rose-400 bg-rose-50/50 p-3 shadow-sm dark:border-rose-500 dark:bg-rose-950/20">
                    <div class="flex flex-col">
                        <flux:text class="font-medium">{{ $event->label }}</flux:text>
                        <flux:text size="sm" class="text-zinc-500">{{ $on->format('l j F') }}</flux:text>
                    </div>
                    <flux:badge size="sm" color="rose">
                        @if ($daysAway === 0)
                            {{ __('Today') }}
                        @elseif ($daysAway === 1)
                            {{ __('Tomorrow') }}
                        @else
                            {{ __('In :days days', ['days' => $daysAway]) }}
                        @endif
                    </flux:badge>
                </div>
            @empty
                <flux:text class="text-center text-zinc-500">{{ __('No yearly events in the next :days days.', ['days' => \App\Models\YearlyEvent::DAYS_BEFORE]) }}</flux:text>
            @endforelse
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <div class="flex items-center justify-between gap-4">
                <flux:heading size="lg">{{ __('Facebook memories') }}</flux:heading>
                <flux:button href="{{ route('facebook.memories.index') }}" size="sm" variant="ghost" icon-trailing="chevron-right" wire:navigate>
                    {{ __('View all') }}
                </flux:button>
            </div>

            <div class="flex flex-col gap-6">
                @forelse ($this->facebookMemoriesByYear as $year => $posts)
                    @php $yearsAgo = now()->year - $year; @endphp
                    <div class="flex flex-col gap-3">
                        <div class="flex items-center gap-3">
                            <flux:heading size="sm">{{ $year }}</flux:heading>
                            <flux:badge size="sm" color="sky">{{ $yearsAgo === 0 ? __('This year') : trans_choice(':count year ago|:count years ago', $yearsAgo, ['count' => $yearsAgo]) }}</flux:badge>
                        </div>

                        <div class="flex flex-col gap-3">
                            @foreach ($posts as $post)
                                @php
                                    $hasTitle = $post->title && ! Illuminate\Support\Str::endsWith($post->title, 'updated his status.');
                                @endphp

                                <div wire:key="dashboard-fb-{{ $post->id }}" class="rounded-lg border-l-4 border-sky-400 bg-sky-50/50 p-3 shadow-sm dark:border-sky-500 dark:bg-sky-950/20">
                                    @if ($hasTitle)
                                        <flux:text class="font-medium">{{ $post->title }}</flux:text>
                                    @endif

                                    @if ($post->body)
                                        <flux:text class="whitespace-pre-line break-words">{{ $post->body }}</flux:text>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <flux:text class="text-center text-zinc-500">{{ __('Nothing posted on this day in any year.') }}</flux:text>
                @endforelse
            </div>
        </div>

        <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <div class="flex items-center justify-between gap-4">
                <flux:heading size="lg">{{ __('Twitter memories') }}</flux:heading>
                <flux:button href="{{ route('twitter.memories.index') }}" size="sm" variant="ghost" icon-trailing="chevron-right" wire:navigate>
                    {{ __('View all') }}
                </flux:button>
            </div>

            <div class="flex flex-col gap-6">
                @forelse ($this->twitterMemoriesByYear as $year => $tweets)
                    @php $yearsAgo = now()->year - $year; @endphp
                    <div class="flex flex-col gap-3">
                        <div class="flex items-center gap-3">
                            <flux:heading size="sm">{{ $year }}</flux:heading>
                            <flux:badge size="sm" color="violet">{{ $yearsAgo === 0 ? __('This year') : trans_choice(':count year ago|:count years ago', $yearsAgo, ['count' => $yearsAgo]) }}</flux:badge>
                        </div>

                        <div class="flex flex-col gap-3">
                            @foreach ($tweets as $tweet)
                                <div wire:key="dashboard-tw-{{ $tweet->id }}" class="rounded-lg border-l-4 border-violet-400 bg-violet-50/50 p-3 shadow-sm dark:border-violet-500 dark:bg-violet-950/20">
                                    <flux:text class="whitespace-pre-line break-words">{{ $tweet->body }}</flux:text>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <flux:text class="text-center text-zinc-500">{{ __('Nothing posted on this day in any year.') }}</flux:text>
                @endforelse
            </div>
        </div>
    </div>

    @php $deals = $this->wishlistDeals; @endphp
    @if ($deals['wishlist'] > 0)
        <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <div class="flex items-center justify-between gap-4">
                <flux:heading size="lg">{{ __('Wishlist deals') }}</flux:heading>
                <flux:button href="{{ route('games.deals') }}" size="sm" variant="ghost" icon-trailing="chevron-right" wire:navigate>
                    {{ __('View all') }}
                </flux:button>
            </div>

            @if ($deals['on_sale'] > 0)
                <flux:text>
                    {{ trans_choice(':count wishlist game on sale|:count wishlist games on sale', $deals['on_sale']) }}
                    @if ($deals['lows'] > 0)
                        · <a href="{{ route('games.deals', ['show' => 'lows']) }}" wire:navigate class="font-medium text-emerald-700 hover:underline dark:text-emerald-400">{{ trans_choice(':count at an all-time low|:count at all-time lows', $deals['lows']) }}</a>
                    @endif
                </flux:text>

                <div class="flex flex-col gap-2">
                    @foreach ($deals['top'] as $game)
                        @include('livewire.games.partials.deal-row', ['game' => $game, 'compact' => true])
                    @endforeach
                </div>
            @else
                <flux:text class="text-center text-zinc-500">{{ __('Nothing on your wishlist is on sale right now.') }}</flux:text>
            @endif
        </div>
    @endif

    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
        <div class="flex items-center justify-between gap-4">
            <flux:heading size="lg">{{ __('Scans gone live') }}</flux:heading>
            <flux:button href="{{ route('scans.index') }}" size="sm" variant="ghost" icon-trailing="chevron-right" wire:navigate>
                {{ __('View all') }}
            </flux:button>
        </div>

        <div class="flex flex-col gap-3">
            @forelse ($this->recentAlerts as $alert)
                <div wire:key="dashboard-alert-{{ $alert->id }}" class="flex flex-col gap-1 rounded-lg border-l-4 border-emerald-400 bg-emerald-50/50 p-3 shadow-sm dark:border-emerald-500 dark:bg-emerald-950/20">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:text class="font-medium">{{ $alert->title }}</flux:text>
                        <flux:text size="sm" class="shrink-0 whitespace-nowrap text-emerald-700 dark:text-emerald-400">
                            {{ $alert->detected_at->diffForHumans() }}
                        </flux:text>
                    </div>

                    @if ($alert->url)
                        <flux:link href="{{ $alert->url }}" target="_blank">{{ $alert->url }}</flux:link>
                    @endif
                </div>
            @empty
                <flux:text class="text-center text-zinc-500">{{ __('Nothing new in the last 24 hours.') }}</flux:text>
            @endforelse
        </div>
    </div>

    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
        <div class="flex items-center justify-between gap-4">
            <flux:heading size="lg">{{ __('New Bristol adverts') }}</flux:heading>
            <flux:button href="{{ route('planning-applications.index') }}" size="sm" variant="ghost" icon-trailing="chevron-right" wire:navigate>
                {{ __('View all') }}
            </flux:button>
        </div>

        <div class="flex flex-col gap-3">
            @forelse ($this->recentAdverts as $application)
                <div wire:key="dashboard-advert-{{ $application->id }}" class="flex flex-col gap-1 rounded-lg border border-neutral-200 p-3 dark:border-neutral-700">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:text class="font-medium">{{ $application->reference }} &middot; {{ $application->address }}</flux:text>
                        <flux:badge size="sm" color="zinc">{{ $application->status }}</flux:badge>
                    </div>

                    @if ($application->proposal)
                        <flux:text class="line-clamp-2 text-zinc-500">{{ $application->proposal }}</flux:text>
                    @endif
                </div>
            @empty
                <flux:text class="text-center text-zinc-500">{{ __('No new advertisement applications in the last 24 hours.') }}</flux:text>
            @endforelse
        </div>
    </div>
</div>
