@php
    $stats = $this->stats;
@endphp

<div class="mx-auto flex h-full w-full max-w-3xl flex-1 flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Wishlist deals') }}</flux:heading>
        <flux:subheading>
            {{ __('Your Steam wishlist with the best UK price from IsThereAnyDeal.') }}
            @if ($stats['checked_at'])
                {{ __('Last checked :when.', ['when' => $stats['checked_at']->diffForHumans()]) }}
            @endif
        </flux:subheading>
    </div>

    <div class="grid grid-cols-3 gap-3">
        @foreach ([
            ['label' => __('On sale'), 'value' => $stats['on_sale'], 'show' => 'sale'],
            ['label' => __('All-time lows'), 'value' => $stats['lows'], 'show' => 'lows'],
            ['label' => __('On wishlist'), 'value' => $stats['wishlist'], 'show' => 'all'],
        ] as $tile)
            <button type="button" wire:click="$set('show', '{{ $tile['show'] }}')"
                @class([
                    'rounded-lg border px-4 py-3 text-left transition',
                    'border-zinc-900 bg-zinc-50 dark:border-white dark:bg-zinc-800' => $show === $tile['show'],
                    'border-zinc-200 bg-white hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900' => $show !== $tile['show'],
                ])>
                <div class="text-2xl font-semibold text-zinc-900 dark:text-white">{{ number_format($tile['value']) }}</div>
                <div class="text-sm text-zinc-500">{{ $tile['label'] }}</div>
            </button>
        @endforeach
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search your wishlist…')" clearable class="flex-1" />

        <flux:select wire:model.live="show" class="sm:max-w-44">
            @foreach (\App\Livewire\Games\Deals::SHOWS as $value => $label)
                <flux:select.option value="{{ $value }}">{{ __($label) }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="sort" class="sm:max-w-44">
            @foreach (\App\Livewire\Games\Deals::SORTS as $value => $label)
                <flux:select.option value="{{ $value }}">{{ __($label) }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="flex flex-col gap-3">
        @forelse ($this->games as $game)
            @include('livewire.games.partials.deal-row', ['game' => $game])
        @empty
            <flux:text class="text-center text-zinc-500">
                @if ($stats['wishlist'] === 0)
                    {{ __('No wishlist games yet. The wishlist syncs daily at 18:30, or run php artisan app:sync-steam-wishlist.') }}
                @elseif ($search !== '')
                    {{ __('Nothing matches that search.') }}
                @elseif ($show === 'lows')
                    {{ __('No wishlist games at an all-time low right now.') }}
                @else
                    {{ __('No wishlist games on sale right now.') }}
                @endif
            </flux:text>
        @endforelse
    </div>

    {{ $this->games->links() }}

    <flux:text size="sm" class="text-center text-zinc-500">
        {{ __('Prices from') }} <flux:link href="https://isthereanydeal.com/" target="_blank">IsThereAnyDeal</flux:link>.
    </flux:text>
</div>
