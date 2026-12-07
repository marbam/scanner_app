<div class="flex h-full w-full flex-1 flex-col gap-8">
    <div>
        <flux:heading size="xl">{{ __('Yearly events') }}</flux:heading>
        <flux:subheading>
            {{ __('Get a push notification at 9am on the day each year, and optionally :days days before.', ['days' => \App\Models\YearlyEvent::DAYS_BEFORE]) }}
            <flux:link :href="route('reminders.index')" wire:navigate>{{ __('Daily and weekly reminders') }}</flux:link>
        </flux:subheading>
    </div>

    <form wire:submit="addEvent" class="flex flex-col gap-3 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-wrap items-end gap-3">
            <flux:field class="min-w-48 flex-1">
                <flux:label>{{ __('Label') }}</flux:label>
                <flux:input wire:model="label" placeholder="e.g. Mum's birthday" />
                <flux:error name="label" />
            </flux:field>

            <flux:field class="w-44">
                <flux:label>{{ __('Date') }}</flux:label>
                <flux:input type="date" wire:model="date" />
                <flux:error name="date" />
            </flux:field>
        </div>

        <label class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
            <input type="checkbox" wire:model="remindBefore" class="h-5 w-5 rounded border-zinc-300 dark:border-zinc-600" />
            {{ __('Also remind me :days days before', ['days' => \App\Models\YearlyEvent::DAYS_BEFORE]) }}
        </label>

        <div>
            <flux:button type="submit" variant="primary">{{ __('Add event') }}</flux:button>
        </div>
    </form>

    <div class="flex flex-col gap-3">
        <flux:heading size="lg">{{ __('Coming up') }}</flux:heading>

        @php($today = $this->today())

        @forelse ($this->events as $event)
            @php($next = $event->nextOccurrence($today))
            @php($daysAway = (int) round($today->diffInDays($next)))
            <div
                wire:key="yearly-event-{{ $event->id }}"
                class="flex flex-col gap-3 rounded-lg border p-3 {{ $event->is_active ? 'border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900' : 'border-dashed border-zinc-300 bg-zinc-100 dark:border-zinc-600 dark:bg-zinc-800' }}"
            >
                <div class="text-sm text-zinc-600 dark:text-zinc-300">
                    <span class="font-medium text-zinc-900 dark:text-white">{{ $next->format('D j M Y') }}</span>
                    ·
                    @if ($daysAway === 0)
                        {{ __('today') }}
                    @elseif ($daysAway === 1)
                        {{ __('tomorrow') }}
                    @else
                        {{ __('in :days days', ['days' => $daysAway]) }}
                    @endif
                </div>

                <form wire:submit="updateEvent({{ $event->id }})" class="flex flex-col gap-3">
                    <div class="flex flex-wrap items-end gap-3">
                        <flux:input wire:model="edits.{{ $event->id }}.label" class="min-w-48 flex-1" />
                        <flux:input type="date" wire:model="edits.{{ $event->id }}.date" class="w-44" />
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <flux:button type="submit" size="sm" variant="ghost">{{ __('Save') }}</flux:button>

                        <label class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                            <input type="checkbox" wire:model="edits.{{ $event->id }}.remind_before" class="h-5 w-5 rounded border-zinc-300 dark:border-zinc-600" />
                            {{ __(':days days before', ['days' => \App\Models\YearlyEvent::DAYS_BEFORE]) }}
                        </label>

                        @if ($event->is_active)
                            <flux:badge size="sm" color="green">{{ __('Active') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="zinc">{{ __('Inactive') }}</flux:badge>
                        @endif

                        <flux:button size="sm" variant="ghost" wire:click="toggleActive({{ $event->id }})">
                            {{ $event->is_active ? __('Deactivate') : __('Activate') }}
                        </flux:button>

                        <flux:button size="sm" variant="ghost" wire:click="deleteEvent({{ $event->id }})" wire:confirm="{{ __('Delete this event?') }}">
                            {{ __('Delete') }}
                        </flux:button>
                    </div>
                </form>
            </div>
        @empty
            <div class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-zinc-500 dark:border-zinc-700">
                {{ __('No yearly events yet — add your first one above.') }}
            </div>
        @endforelse
    </div>
</div>
