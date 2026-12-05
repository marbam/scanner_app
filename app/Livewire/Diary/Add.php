<?php

namespace App\Livewire\Diary;

use App\Livewire\Concerns\LogsDiary;
use App\Livewire\Watching\Today;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * A quick "what did you do today?" page for jotting notes down through the
 * day, without going through Your Day. Always today (UK date).
 */
#[Title('What did you do?')]
class Add extends Component
{
    use LogsDiary;

    #[Locked]
    public string $date;

    public function mount(): void
    {
        $this->date = Today::today();
    }

    public function render(): View
    {
        return view('livewire.diary.add', ['isToday' => true]);
    }
}
