<?php

namespace App\Livewire\Reminders;

use App\Models\YearlyEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Yearly events')]
class Yearly extends Component
{
    public string $label = '';

    public string $date = '';

    public bool $remindBefore = true;

    /**
     * Keyed by event id, bound to each row's inline-edit inputs.
     *
     * @var array<int, array{label: string, date: string, remind_before: bool}>
     */
    public array $edits = [];

    public function today(): Carbon
    {
        return Carbon::today('Europe/London');
    }

    /**
     * Every event, soonest next occurrence first (inactive ones last).
     *
     * @return Collection<int, YearlyEvent>
     */
    #[Computed]
    public function events(): Collection
    {
        $today = $this->today();

        $events = YearlyEvent::query()->orderBy('label')->get();

        foreach ($events as $event) {
            $this->edits[$event->id] ??= [
                'label' => $event->label,
                'date' => $event->date->toDateString(),
                'remind_before' => $event->remind_before,
            ];
        }

        return $events
            ->sortBy(fn (YearlyEvent $event) => [! $event->is_active, $event->nextOccurrence($today)->toDateString()])
            ->values()
            ->toBase();
    }

    public function addEvent(): void
    {
        $validated = $this->validate([
            'label' => 'required|string|max:255',
            'date' => 'required|date_format:Y-m-d',
            'remindBefore' => 'boolean',
        ]);

        YearlyEvent::create([
            'label' => $validated['label'],
            'date' => $validated['date'],
            'remind_before' => $validated['remindBefore'],
        ]);

        $this->reset('label', 'date', 'remindBefore');

        unset($this->events);
    }

    public function updateEvent(int $eventId): void
    {
        $event = YearlyEvent::findOrFail($eventId);

        $validated = validator(
            $this->edits[$eventId] ?? [],
            [
                'label' => 'required|string|max:255',
                'date' => 'required|date_format:Y-m-d',
                'remind_before' => 'boolean',
            ]
        )->validate();

        $event->update([
            'label' => $validated['label'],
            'date' => $validated['date'],
            'remind_before' => $validated['remind_before'] ?? false,
        ]);

        unset($this->events);
    }

    public function toggleActive(int $eventId): void
    {
        $event = YearlyEvent::findOrFail($eventId);

        $event->update(['is_active' => ! $event->is_active]);

        unset($this->events);
    }

    public function deleteEvent(int $eventId): void
    {
        YearlyEvent::whereKey($eventId)->delete();

        unset($this->edits[$eventId]);
        unset($this->events);
    }
}
