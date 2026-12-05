<?php

namespace App\Livewire\Highlights;

use App\Livewire\Concerns\LogsHighlights;
use App\Livewire\Watching\Today;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * A quick page for jotting down a highlight as it happens, without going
 * through Your Day. Always today (UK date); shows today's highlights so far.
 */
#[Title('Add highlight')]
class Add extends Component
{
    use LogsHighlights;

    #[Locked]
    public string $date;

    public function mount(): void
    {
        $this->date = Today::today();
    }

    public function render(): View
    {
        return view('livewire.highlights.add', ['isToday' => true]);
    }
}
