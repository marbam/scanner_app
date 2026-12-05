<?php

namespace App\Livewire\Concerns;

use App\Models\DiaryEntry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;

/**
 * Adding, editing and deleting "what did you do?" notes for `$this->date`.
 * Shared by Your Day and the Add to diary page, which both render
 * `livewire.diary.partials.editor`.
 *
 * @property-read Collection<int, DiaryEntry> $diaryEntries
 */
trait LogsDiary
{
    public string $newDiaryBody = '';

    /** The area the next note goes under; kept after adding, for a run of work notes. */
    public string $newDiaryArea = DiaryEntry::WORK;

    public ?int $editingDiaryId = null;

    public string $editingDiaryBody = '';

    public string $editingDiaryArea = DiaryEntry::WORK;

    /**
     * This date's notes, grouped by area in AREAS order, then in the order added.
     *
     * @return Collection<int, DiaryEntry>
     */
    #[Computed]
    public function diaryEntries(): Collection
    {
        $order = array_flip(array_keys(DiaryEntry::AREAS));

        return DiaryEntry::query()
            ->whereDate('date', $this->date)
            ->orderBy('id')
            ->get()
            ->sortBy(fn (DiaryEntry $entry) => $order[$entry->area] ?? count($order), SORT_REGULAR)
            ->values();
    }

    /** Add the "add" box's text as a note. An empty box does nothing. */
    public function addDiaryEntry(): void
    {
        $this->validate([
            'newDiaryBody' => ['nullable', 'string', 'max:'.DiaryEntry::MAX_LENGTH],
            'newDiaryArea' => ['required', Rule::in(array_keys(DiaryEntry::AREAS))],
        ]);

        $body = trim($this->newDiaryBody);

        if ($body !== '') {
            DiaryEntry::create(['date' => $this->date, 'area' => $this->newDiaryArea, 'body' => $body]);
        }

        $this->newDiaryBody = '';
        unset($this->diaryEntries);
    }

    public function editDiaryEntry(int $id): void
    {
        $entry = $this->findDiaryEntry($id);

        if ($entry === null) {
            return;
        }

        $this->editingDiaryId = $entry->id;
        $this->editingDiaryBody = $entry->body;
        $this->editingDiaryArea = $entry->area;
        $this->resetValidation(['editingDiaryBody', 'editingDiaryArea']);
    }

    /** Save the edit; clearing the text deletes the note. */
    public function saveDiaryEntry(): void
    {
        $entry = $this->editingDiaryId === null ? null : $this->findDiaryEntry($this->editingDiaryId);

        if ($entry !== null) {
            $this->validate([
                'editingDiaryBody' => ['nullable', 'string', 'max:'.DiaryEntry::MAX_LENGTH],
                'editingDiaryArea' => ['required', Rule::in(array_keys(DiaryEntry::AREAS))],
            ]);

            $body = trim($this->editingDiaryBody);
            $body === '' ? $entry->delete() : $entry->update(['body' => $body, 'area' => $this->editingDiaryArea]);
        }

        $this->cancelEditingDiaryEntry();
    }

    public function cancelEditingDiaryEntry(): void
    {
        $this->editingDiaryId = null;
        $this->editingDiaryBody = '';
        $this->editingDiaryArea = DiaryEntry::WORK;
        $this->resetValidation(['editingDiaryBody', 'editingDiaryArea']);
        unset($this->diaryEntries);
    }

    public function deleteDiaryEntry(int $id): void
    {
        $this->findDiaryEntry($id)?->delete();

        if ($this->editingDiaryId === $id) {
            $this->cancelEditingDiaryEntry();
        }

        unset($this->diaryEntries);
    }

    /** Forget any half-written or half-edited note, e.g. when the date changes. */
    protected function resetDiary(): void
    {
        $this->newDiaryBody = '';
        $this->resetValidation(['newDiaryBody', 'newDiaryArea']);
        $this->cancelEditingDiaryEntry();
    }

    /** Only this date's notes can be changed from here. */
    protected function findDiaryEntry(int $id): ?DiaryEntry
    {
        return DiaryEntry::query()->whereDate('date', $this->date)->find($id);
    }
}
