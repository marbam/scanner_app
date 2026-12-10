{{-- One wishlist game with its best deal. Used by the deals page and the dashboard. --}}
@php
    /** @var \App\Models\WishlistGame $game */
    $compact ??= false;
@endphp

<div wire:key="deal-{{ $game->id }}" class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-900">
    <img src="{{ $game->headerImageUrl() }}" alt="" loading="lazy" @class(['shrink-0 rounded object-cover', 'h-9 w-[78px]' => $compact, 'h-12 w-[104px]' => ! $compact])>

    <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ $game->deal_url ?? $game->storeUrl() }}" target="_blank" rel="noopener" class="truncate font-medium text-zinc-900 hover:underline dark:text-white">{{ $game->name }}</a>
            @if ($game->is_historical_low && $game->isOnSale())
                <flux:badge size="sm" color="emerald">{{ __('All-time low') }}</flux:badge>
            @endif
        </div>

        <div class="text-sm text-zinc-500">
            @if ($game->isOnSale())
                {{ $game->shop_name }}
                @if ($game->deal_expires_at)
                    · {{ __('ends :when', ['when' => $game->deal_expires_at->diffForHumans()]) }}
                @endif
            @elseif ($game->history_low !== null)
                {{ __('Not on sale · lowest ever :price', ['price' => \App\Models\WishlistGame::money($game->history_low)]) }}
            @elseif ($game->itad_id === null && $game->itad_looked_up_at !== null)
                {{ __('Not tracked by IsThereAnyDeal') }}
            @else
                {{ __('Not on sale') }}
            @endif
        </div>
    </div>

    @if ($game->isOnSale())
        <div class="flex shrink-0 items-center gap-2 text-right">
            <flux:badge size="sm" color="lime">-{{ $game->cut }}%</flux:badge>
            <div>
                <div class="font-semibold tabular-nums text-zinc-900 dark:text-white">{{ \App\Models\WishlistGame::money($game->price) }}</div>
                @if ($game->regular_price)
                    <div class="text-xs tabular-nums text-zinc-500 line-through">{{ \App\Models\WishlistGame::money($game->regular_price) }}</div>
                @endif
            </div>
        </div>
    @endif
</div>
