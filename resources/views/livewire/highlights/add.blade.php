<div class="mx-auto flex h-full w-full max-w-2xl flex-1 flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Add highlight') }}</flux:heading>
        <flux:subheading>{{ __('Today') }} {{ \Illuminate\Support\Carbon::parse($date)->format('l j F Y') }}</flux:subheading>
    </div>

    @include('livewire.highlights.partials.editor')

    <div class="flex flex-wrap gap-2">
        <flux:button :href="route('highlights.history')" wire:navigate size="sm" variant="ghost" icon="sparkles">{{ __('All highlights') }}</flux:button>
        <flux:button :href="route('day.backdate', ['step' => 'highlight'])" wire:navigate size="sm" variant="ghost" icon="clock">{{ __('Add one for an earlier day') }}</flux:button>
    </div>
</div>
