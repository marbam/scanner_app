<?php

namespace App\Livewire\Games;

use App\Models\WishlistGame;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Steam wishlist games with their best current deal from IsThereAnyDeal.
 * Built for big Steam sales, when most of the wishlist can be on sale at
 * once: filter to all-time lows, sort by cut/price/ending, search by name.
 */
#[Title('Wishlist deals')]
class Deals extends Component
{
    use WithPagination;

    public const SHOWS = ['sale' => 'On sale', 'lows' => 'All-time lows', 'all' => 'Whole wishlist'];

    public const SORTS = [
        'best' => 'Best deals',
        'cut' => 'Biggest discount',
        'price' => 'Cheapest',
        'ending' => 'Ending soonest',
        'priority' => 'Wishlist order',
        'name' => 'Name',
    ];

    public const PER_PAGE = 30;

    #[Url]
    public string $show = 'sale';

    #[Url]
    public string $sort = 'best';

    #[Url]
    public string $search = '';

    public function mount(): void
    {
        $this->normalise();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['show', 'sort', 'search'], true)) {
            $this->normalise();
            $this->resetPage();
        }
    }

    protected function normalise(): void
    {
        if (! array_key_exists($this->show, self::SHOWS)) {
            $this->show = 'sale';
        }

        if (! array_key_exists($this->sort, self::SORTS)) {
            $this->sort = 'best';
        }
    }

    /**
     * @return LengthAwarePaginator<int, WishlistGame>
     */
    #[Computed]
    public function games(): LengthAwarePaginator
    {
        $query = WishlistGame::query();

        match ($this->show) {
            'lows' => $query->atLow(),
            'all' => null,
            default => $query->onSale(),
        };

        if (trim($this->search) !== '') {
            $query->where('name', 'like', '%'.trim($this->search).'%');
        }

        match ($this->sort) {
            'cut' => $query->orderByRaw('cut is null')->orderByDesc('cut')->orderBy('price'),
            'price' => $query->orderByRaw('price is null')->orderBy('price'),
            'ending' => $query->orderByRaw('deal_expires_at is null')->orderBy('deal_expires_at'),
            'priority' => $query->orderByRaw('priority is null')->orderBy('priority'),
            'name' => null,
            default => $query->orderByRaw('price is null')->bestDealsFirst(),
        };

        return $query->orderBy('name')->paginate(self::PER_PAGE);
    }

    /**
     * @return array{wishlist: int, on_sale: int, lows: int, checked_at: Carbon|null}
     */
    #[Computed]
    public function stats(): array
    {
        $checked = WishlistGame::max('prices_checked_at');

        return [
            'wishlist' => WishlistGame::count(),
            'on_sale' => WishlistGame::onSale()->count(),
            'lows' => WishlistGame::atLow()->count(),
            'checked_at' => $checked !== null ? Carbon::parse($checked) : null,
        ];
    }
}
