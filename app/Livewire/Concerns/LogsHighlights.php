<?php

namespace App\Livewire\Concerns;

use App\Models\DayHighlight;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/**
 * Adding, editing and deleting the highlights of `$this->date`. Shared by
 * Your Day and the Add highlight page, which both render
 * `livewire.highlights.partials.editor`.
 *
 * @property-read Collection<int, DayHighlight> $dayHighlights
 */
trait LogsHighlights
{
    /** The highlight being written in the "add" box. */
    public string $newHighlight = '';

    public ?int $editingHighlightId = null;

    public string $editingHighlightBody = '';

    /**
     * This date's highlights, in the order they were added.
     *
     * @return Collection<int, DayHighlight>
     */
    #[Computed]
    public function dayHighlights(): Collection
    {
        return DayHighlight::query()->whereDate('date', $this->date)->orderBy('id')->get();
    }

    /** Add the "add" box's text as a highlight. An empty box does nothing. */
    public function addHighlight(): void
    {
        $this->validate(['newHighlight' => ['nullable', 'string', 'max:'.DayHighlight::MAX_LENGTH]]);

        $body = trim($this->newHighlight);

        if ($body !== '') {
            DayHighlight::create(['date' => $this->date, 'body' => $body]);
        }

        $this->newHighlight = '';
        unset($this->dayHighlights);
    }

    public function editHighlight(int $id): void
    {
        $highlight = $this->findDayHighlight($id);

        if ($highlight === null) {
            return;
        }

        $this->editingHighlightId = $highlight->id;
        $this->editingHighlightBody = $highlight->body;
        $this->resetValidation('editingHighlightBody');
    }

    /** Save the edit; clearing the text deletes the highlight. */
    public function saveHighlight(): void
    {
        $highlight = $this->editingHighlightId === null ? null : $this->findDayHighlight($this->editingHighlightId);

        if ($highlight !== null) {
            $this->validate(['editingHighlightBody' => ['nullable', 'string', 'max:'.DayHighlight::MAX_LENGTH]]);

            $body = trim($this->editingHighlightBody);
            $body === '' ? $highlight->delete() : $highlight->update(['body' => $body]);
        }

        $this->cancelEditingHighlight();
    }

    public function cancelEditingHighlight(): void
    {
        $this->editingHighlightId = null;
        $this->editingHighlightBody = '';
        $this->resetValidation('editingHighlightBody');
        unset($this->dayHighlights);
    }

    public function deleteHighlight(int $id): void
    {
        $this->findDayHighlight($id)?->delete();

        if ($this->editingHighlightId === $id) {
            $this->cancelEditingHighlight();
        }

        unset($this->dayHighlights);
    }

    /** Forget any half-written or half-edited highlight, e.g. when the date changes. */
    protected function resetHighlights(): void
    {
        $this->newHighlight = '';
        $this->resetValidation('newHighlight');
        $this->cancelEditingHighlight();
    }

    /** Only this date's highlights can be changed from here. */
    protected function findDayHighlight(int $id): ?DayHighlight
    {
        return DayHighlight::query()->whereDate('date', $this->date)->find($id);
    }
}
