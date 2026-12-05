<div class="mx-auto flex h-full w-full max-w-3xl flex-1 flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Diary') }}</flux:heading>
        <flux:subheading>{{ __('What you did each day, newest first.') }}</flux:subheading>
    </div>

    <div class="flex flex-wrap gap-2">
        <flux:button :href="route('diary.add')" wire:navigate size="sm" icon="plus">{{ __('Add to today') }}</flux:button>
        <flux:button :href="route('day.backdate', ['step' => 'diary'])" wire:navigate size="sm" variant="ghost" icon="clock">{{ __('Add notes for an earlier day') }}</flux:button>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search your diary…')" clearable class="flex-1" />

        <flux:select wire:model.live="area" class="sm:max-w-32">
            <flux:select.option value="">{{ __('All areas') }}</flux:select.option>
            @foreach (\App\Models\DiaryEntry::AREAS as $key => $label)
                <flux:select.option value="{{ $key }}">{{ __($label) }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="year" class="sm:max-w-32">
            <flux:select.option value="">{{ __('All time') }}</flux:select.option>
            @foreach ($this->years as $y)
                <flux:select.option value="{{ $y }}">{{ $y }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:text class="text-sm text-zinc-500">
        {{ trans_choice('{0} No notes|{1} 1 note|[2,*] :count notes', $this->total, ['count' => number_format($this->total)]) }}{{ $area !== '' ? ' · '.__(\App\Models\DiaryEntry::AREAS[$area]) : '' }}{{ $year !== '' ? ' · '.$year : '' }}
    </flux:text>

    <div class="flex flex-col gap-4">
        @forelse ($this->entriesByDay as $date => $entries)
            <div wire:key="diary-day-{{ $date }}" class="flex flex-col gap-2">
                <div class="flex items-center justify-between gap-2">
                    <flux:heading size="sm">{{ \Illuminate\Support\Carbon::parse($date)->format('l j F Y') }}</flux:heading>
                    <flux:button :href="route('day.backdate', ['date' => $date, 'step' => 'diary'])" wire:navigate size="xs" variant="ghost" icon="pencil-square" :aria-label="__('Edit this day')" />
                </div>

                @foreach ($entries as $entry)
                    <div wire:key="diary-entry-{{ $entry->id }}" class="flex items-start gap-2 rounded-lg border border-zinc-200 bg-white px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900">
                        <flux:badge size="sm" :color="$entry->areaColour()" class="shrink-0">{{ $entry->areaLabel() }}</flux:badge>
                        <flux:text class="flex-1 whitespace-pre-line break-words text-zinc-800 dark:text-zinc-100">{{ $entry->body }}</flux:text>
                    </div>
                @endforeach
            </div>
        @empty
            <div class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-zinc-500 dark:border-zinc-700">
                {{ trim($search) !== '' || $area !== '' || $year !== '' ? __('Nothing matches.') : __('Nothing in the diary yet.') }}
                <flux:link :href="route('diary.add')" wire:navigate>{{ __('Add something from today.') }}</flux:link>
            </div>
        @endforelse
    </div>

    {{ $this->days->links() }}
</div>
