@php
    $tvCount = $this->entries->filter(fn ($e) => $e->title->isTv())->count();
    $filmCount = $this->entries->count() - $tvCount;
    $habitsDone = $this->habitsCompletedCount();
    $habitsTotal = $this->habitActivities->count();
    $backdating = $this->isBackdating();
    $isToday = $date === \App\Livewire\Watching\Today::today();
@endphp

<div class="mx-auto flex h-full w-full max-w-2xl flex-1 flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ $backdating ? __('Backdate your day') : __('Your day') }}</flux:heading>
        <flux:subheading>{{ $isToday ? __('Today') : '' }} {{ \Illuminate\Support\Carbon::parse($date)->format('l j F Y') }}</flux:subheading>
    </div>

    @if ($backdating)
        <div class="flex items-center gap-3">
            <flux:button icon="chevron-left" wire:click="previousDay" size="sm" :aria-label="__('Day before')" />
            <flux:input type="date" wire:model.live="date" :max="\App\Livewire\Watching\Today::today()" class="max-w-xs" />
            <flux:button icon="chevron-right" wire:click="nextDay" size="sm" :disabled="$isToday" :aria-label="__('Day after')" />
        </div>
    @endif

    @include('livewire.watching.partials.step-tabs', ['tabs' => [
        'habits' => [__('Habits'), 'calendar-days', $habitsTotal > 0 ? $habitsDone.'/'.$habitsTotal : null],
        'tv' => [__('TV'), 'tv', $tvCount],
        'films' => [__('Films'), 'film', $filmCount],
        'books' => [__('Books'), 'book-open', $this->bookEntries->count()],
        'diary' => [__('Did'), 'pencil', $this->diaryEntries->count()],
        'highlight' => [__('Highlights'), 'sparkles', $this->dayHighlights->count()],
        'done' => [__('Done'), 'check-circle', null],
    ]])

    @if ($step === 'habits')
        <div>
            <flux:heading size="lg">{{ __('Which habits did you do?') }}</flux:heading>
            <flux:text class="text-sm">{{ __('Tap the ones you did. Tap again to untick.') }}</flux:text>
        </div>

        @include('livewire.habits.partials.list')

        <flux:button variant="filled" icon:trailing="arrow-right" wire:click="goTo('tv')">
            {{ __('On to TV') }}
        </flux:button>
    @elseif ($step === 'books')
        @include('livewire.books.partials.step')
    @elseif ($step === 'diary')
        <div>
            <flux:heading size="lg">{{ $isToday ? __('What did you do today?') : __('What did you do that day?') }}</flux:heading>
            <flux:text class="text-sm">{{ __('A few notes on work, family and anything else, to look back on later.') }}</flux:text>
        </div>

        @include('livewire.diary.partials.editor')

        {{--
            "Save" while something is typed, otherwise Skip/On depending on saved notes.
            The saved-notes part must stay plain server-rendered text: Alpine doesn't
            re-read a directive's expression when Livewire re-renders, so baking it
            into x-text would leave it stuck on whatever the page first loaded with.
        --}}
        <flux:button variant="filled" icon:trailing="arrow-right" wire:click="addDiaryEntry(); goTo('highlight')">
            <span x-cloak x-show="($wire.newDiaryBody ?? '').trim() !== ''">{{ __('Save, on to highlights') }}</span>
            <span x-show="($wire.newDiaryBody ?? '').trim() === ''">{{ $this->diaryEntries->isEmpty() ? __('Skip, on to highlights') : __('On to highlights') }}</span>
        </flux:button>
    @elseif ($step === 'highlight')
        @include('livewire.highlights.partials.editor')

        {{-- Same pattern as the diary button above: keep saved-state text out of Alpine expressions. --}}
        <flux:button variant="filled" icon:trailing="arrow-right" wire:click="addHighlight(); goTo('done')">
            <span x-cloak x-show="($wire.newHighlight ?? '').trim() !== ''">{{ __('Save, all done') }}</span>
            <span x-show="($wire.newHighlight ?? '').trim() === ''">{{ $this->dayHighlights->isEmpty() ? __('Skip, all done') : __('All done') }}</span>
        </flux:button>
    @elseif ($step !== 'done')
        @include('livewire.watching.partials.step')
    @else
        <div class="flex flex-col gap-6">
            <div class="flex flex-col gap-2">
                <div class="flex items-center justify-between gap-3">
                    <flux:heading>{{ __('Highlights') }}</flux:heading>
                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="goTo('highlight')">{{ $this->dayHighlights->isEmpty() ? __('Add') : __('Edit') }}</flux:button>
                </div>

                @forelse ($this->dayHighlights as $highlight)
                    <div wire:key="summary-highlight-{{ $highlight->id }}" class="whitespace-pre-line break-words rounded-lg border-l-4 border-amber-400 bg-amber-50/50 px-4 py-3 text-zinc-800 dark:border-amber-500 dark:bg-amber-950/20 dark:text-zinc-100">{{ $highlight->body }}</div>
                @empty
                    <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-zinc-500 dark:border-zinc-700">
                        {{ __('No highlights written yet.') }}
                    </div>
                @endforelse
            </div>

            <div class="flex flex-col gap-2">
                <div class="flex items-center justify-between gap-3">
                    <flux:heading>{{ __('What you did') }}</flux:heading>
                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="goTo('diary')">{{ $this->diaryEntries->isEmpty() ? __('Add') : __('Edit') }}</flux:button>
                </div>

                @forelse ($this->diaryEntries as $entry)
                    <div wire:key="summary-diary-{{ $entry->id }}" class="flex items-start gap-2 rounded-lg border border-zinc-200 bg-white px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900">
                        <flux:badge size="sm" :color="$entry->areaColour()" class="shrink-0">{{ $entry->areaLabel() }}</flux:badge>
                        <div class="flex-1 whitespace-pre-line break-words text-zinc-800 dark:text-zinc-100">{{ $entry->body }}</div>
                    </div>
                @empty
                    <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-zinc-500 dark:border-zinc-700">
                        {{ __('Nothing noted yet.') }}
                    </div>
                @endforelse
            </div>

            <div class="flex flex-col gap-2">
                <div class="flex items-center justify-between gap-3">
                    <flux:heading>{{ __('Habits') }}</flux:heading>
                    @if ($habitsTotal > 0)
                        <flux:badge size="sm" :color="$habitsDone === $habitsTotal ? 'emerald' : 'zinc'">{{ $habitsDone }} / {{ $habitsTotal }}</flux:badge>
                    @endif
                </div>

                @php $doneHabits = $this->habitActivities->filter(fn ($a) => $this->habitEntries->get($a->id)?->completed); @endphp

                @if ($doneHabits->isEmpty())
                    <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-zinc-500 dark:border-zinc-700">
                        {{ __('No habits ticked off yet.') }}
                    </div>
                @else
                    <div class="flex flex-wrap gap-2">
                        @foreach ($doneHabits as $activity)
                            <span wire:key="summary-habit-{{ $activity->id }}" class="flex items-center gap-2 rounded-full border px-3 py-1 text-sm font-medium text-zinc-800 dark:text-zinc-100" style="border-color: {{ $activity->color }}; background-color: color-mix(in srgb, {{ $activity->color }} 12%, transparent)">
                                <span class="size-2.5 rounded-full" style="background-color: {{ $activity->color }}"></span>
                                {{ $activity->name }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="flex flex-col gap-4">
                @include('livewire.watching.partials.summary', ['emptyText' => $isToday ? __('Nothing watched today.') : __('Nothing watched that day.')])
            </div>

            <div class="flex flex-col gap-2">
                <flux:heading>{{ __('Books') }}</flux:heading>

                @forelse ($this->bookEntries as $entry)
                    <div wire:key="summary-book-{{ $entry->id }}" class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-white px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900">
                        @include('livewire.books.partials.cover', ['url' => $entry->book->coverUrl()])
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-medium text-zinc-800 dark:text-zinc-100">{{ $entry->book->title }}</div>
                            @if ($entry->book->author)
                                <div class="truncate text-sm text-zinc-500">{{ $entry->book->author }}</div>
                            @endif
                        </div>
                        @if ($entry->book->finished_on?->toDateString() === $date)
                            <flux:badge size="sm" color="amber">{{ __('Finished') }}</flux:badge>
                        @endif
                    </div>
                @empty
                    <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-zinc-500 dark:border-zinc-700">
                        {{ $isToday ? __('No reading today.') : __('No reading that day.') }}
                    </div>
                @endforelse
            </div>

            <div class="flex flex-wrap gap-2">
                <flux:button :href="route('habits.tracker')" wire:navigate icon="squares-2x2">{{ __('Habit tracker') }}</flux:button>
                <flux:button :href="route('review.month')" wire:navigate icon="chart-bar">{{ __('Month in review') }}</flux:button>
                <flux:button :href="route('books.history')" wire:navigate icon="book-open">{{ __('Reading history') }}</flux:button>
                <flux:button :href="route('diary.history')" wire:navigate icon="pencil">{{ __('Diary') }}</flux:button>
                <flux:button :href="route('highlights.history')" wire:navigate icon="sparkles">{{ __('Highlights') }}</flux:button>
                @if ($backdating)
                    <flux:button wire:click="previousDay" variant="ghost" icon="chevron-left">{{ __('Day before') }}</flux:button>
                @else
                    <flux:button :href="route('day.backdate')" wire:navigate variant="ghost" icon="clock">{{ __('Log an earlier day') }}</flux:button>
                @endif
            </div>
        </div>
    @endif

    @if (in_array($step, ['tv', 'films'], true))
        @include('livewire.watching.partials.tmdb-credit')
    @endif
</div>
