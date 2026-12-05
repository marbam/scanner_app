{{-- Highlights of $date: the list (edit/delete each) and an "add" box. Needs the LogsHighlights trait and $isToday. --}}
<div class="flex flex-col gap-4">
    @if ($this->dayHighlights->isNotEmpty())
        <div class="flex flex-col gap-2">
            @foreach ($this->dayHighlights as $highlight)
                <div wire:key="highlight-{{ $highlight->id }}" class="rounded-lg border-l-4 border-amber-400 bg-amber-50/50 p-3 shadow-sm dark:border-amber-500 dark:bg-amber-950/20">
                    @if ($editingHighlightId === $highlight->id)
                        <form wire:submit="saveHighlight" class="flex flex-col gap-2">
                            <flux:textarea wire:model="editingHighlightBody" rows="3" :maxlength="\App\Models\DayHighlight::MAX_LENGTH" :aria-label="__('Edit highlight')" />
                            <div class="flex gap-2">
                                <flux:button type="submit" size="sm" variant="primary">{{ __('Save') }}</flux:button>
                                <flux:button type="button" size="sm" variant="ghost" wire:click="cancelEditingHighlight">{{ __('Cancel') }}</flux:button>
                            </div>
                        </form>
                    @else
                        <div class="flex items-start gap-2">
                            <flux:text class="flex-1 whitespace-pre-line break-words text-zinc-800 dark:text-zinc-100">{{ $highlight->body }}</flux:text>
                            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editHighlight({{ $highlight->id }})" :aria-label="__('Edit')" />
                            <flux:button size="xs" variant="ghost" icon="trash" wire:click="deleteHighlight({{ $highlight->id }})" wire:confirm="{{ __('Delete this highlight?') }}" :aria-label="__('Delete')" />
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <form wire:submit="addHighlight" class="flex flex-col gap-2">
        <flux:textarea
            wire:model="newHighlight"
            :label="$this->dayHighlights->isEmpty()
                ? ($isToday ? __('What was the highlight of today?') : __('What was the highlight of that day?'))
                : __('Another highlight?')"
            :placeholder="__('One thing worth remembering…')"
            rows="3"
            :maxlength="\App\Models\DayHighlight::MAX_LENGTH"
        />
        <div>
            <flux:button type="submit" icon="plus" x-bind:disabled="($wire.newHighlight ?? '').trim() === ''">{{ __('Add highlight') }}</flux:button>
        </div>
    </form>
</div>
