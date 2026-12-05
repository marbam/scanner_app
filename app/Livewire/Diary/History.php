<?php

namespace App\Livewire\Diary;

use App\Models\DiaryEntry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The diary: every "what did you do?" note, grouped by day, newest day first.
 * Searchable, and filterable by area and year. Paginated by day, so a day's
 * notes are never split across pages.
 *
 * @property-read LengthAwarePaginator<int, DiaryEntry> $days
 * @property-read SupportCollection<string, Collection<int, DiaryEntry>> $entriesByDay
 * @property-read int $total
 * @property-read list<int> $years
 */
#[Title('Diary')]
class History extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    /** An area key like "work", or "" for all. */
    #[Url]
    public string $area = '';

    /** A year like "2026", or "" for all time. */
    #[Url]
    public string $year = '';

    public function mount(): void
    {
        if ($this->year !== '' && ! preg_match('/^\d{4}$/', $this->year)) {
            $this->year = '';
        }

        if ($this->area !== '' && ! array_key_exists($this->area, DiaryEntry::AREAS)) {
            $this->area = '';
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'area', 'year'], true)) {
            $this->resetPage();
            unset($this->days, $this->entriesByDay, $this->total);
        }
    }

    /**
     * @return Builder<DiaryEntry>
     */
    protected function filtered(): Builder
    {
        return DiaryEntry::query()
            ->when($this->area !== '', fn (Builder $q) => $q->where('area', $this->area))
            ->when($this->year !== '', fn (Builder $q) => $q->whereYear('date', (int) $this->year))
            ->when(trim($this->search) !== '', fn (Builder $q) => $q->where('body', 'like', '%'.trim($this->search).'%'));
    }

    /**
     * One row per matching day (only `date` is selected), newest first.
     *
     * @return LengthAwarePaginator<int, DiaryEntry>
     */
    #[Computed]
    public function days(): LengthAwarePaginator
    {
        return $this->filtered()->select('date')->groupBy('date')->orderByDesc('date')->paginate(15);
    }

    /**
     * The matching notes for the days on this page, keyed by Y-m-d.
     *
     * @return SupportCollection<string, Collection<int, DiaryEntry>>
     */
    #[Computed]
    public function entriesByDay(): SupportCollection
    {
        $dates = collect($this->days->items())->map(fn (DiaryEntry $day) => $day->getRawOriginal('date'))->all();
        $order = array_flip(array_keys(DiaryEntry::AREAS));

        return $this->filtered()
            ->whereIn('date', $dates)
            ->orderBy('id')
            ->get()
            ->sortBy(fn (DiaryEntry $entry) => $order[$entry->area] ?? count($order), SORT_REGULAR)
            ->groupBy(fn (DiaryEntry $entry) => $entry->date->toDateString());
    }

    /** How many notes match the current filters. */
    #[Computed]
    public function total(): int
    {
        return $this->filtered()->count();
    }

    /**
     * Every year from the first note to this one, newest first.
     *
     * @return list<int>
     */
    #[Computed]
    public function years(): array
    {
        $first = DiaryEntry::min('date');

        if ($first === null) {
            return [];
        }

        $from = (int) substr((string) $first, 0, 4);
        $to = max($from, (int) now('Europe/London')->format('Y'));

        return range($to, $from);
    }
}
