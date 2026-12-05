{{-- "What did you do?" notes for $date: the list (edit/delete each) and an "add" box. Needs the LogsDiary trait and $isToday. --}}
<div class="flex flex-col gap-4">
    @if ($this->diaryEntries->isNotEmpty())
        <div class="flex flex-col gap-2">
            @foreach ($this->diaryEntries as $entry)
                <div wire:key="diary-{{ $entry->id }}" class="rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-900">
                    @if ($editingDiaryId === $entry->id)
                        <form wire:submit="saveDiaryEntry" class="flex flex-col gap-2">
                            <flux:radio.group wire:model="editingDiaryArea" variant="segmented" size="sm">
                                @foreach (\App\Models\DiaryEntry::AREAS as $key => $label)
                                    <flux:radio :value="$key" :label="__($label)" />
                                @endforeach
                            </flux:radio.group>
                            <flux:textarea wire:model="editingDiaryBody" rows="3" :maxlength="\App\Models\DiaryEntry::MAX_LENGTH" :aria-label="__('Edit note')" />
                            <div class="flex gap-2">
                                <flux:button type="submit" size="sm" variant="primary">{{ __('Save') }}</flux:button>
                                <flux:button type="button" size="sm" variant="ghost" wire:click="cancelEditingDiaryEntry">{{ __('Cancel') }}</flux:button>
                            </div>
                        </form>
                    @else
                        <div class="flex items-start gap-2">
                            <flux:badge size="sm" :color="$entry->areaColour()" class="shrink-0">{{ $entry->areaLabel() }}</flux:badge>
                            <flux:text class="flex-1 whitespace-pre-line break-words text-zinc-800 dark:text-zinc-100">{{ $entry->body }}</flux:text>
                            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editDiaryEntry({{ $entry->id }})" :aria-label="__('Edit')" />
                            <flux:button size="xs" variant="ghost" icon="trash" wire:click="deleteDiaryEntry({{ $entry->id }})" wire:confirm="{{ __('Delete this note?') }}" :aria-label="__('Delete')" />
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <form wire:submit="addDiaryEntry" class="flex flex-col gap-2">
        <flux:radio.group wire:model="newDiaryArea" variant="segmented" :label="__('Area')">
            @foreach (\App\Models\DiaryEntry::AREAS as $key => $label)
                <flux:radio :value="$key" :label="__($label)" />
            @endforeach
        </flux:radio.group>
        <flux:textarea
            wire:model="newDiaryBody"
            :label="$isToday ? __('What did you do today?') : __('What did you do that day?')"
            :placeholder="__('A meeting, a job finished, a trip out with the kids…')"
            rows="3"
            :maxlength="\App\Models\DiaryEntry::MAX_LENGTH"
        />
        <div>
            <flux:button type="submit" icon="plus" x-bind:disabled="($wire.newDiaryBody ?? '').trim() === ''">{{ __('Add note') }}</flux:button>
        </div>
    </form>
</div>
