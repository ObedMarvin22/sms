<?php

namespace App\Livewire\Hr;

use App\Actions\Hr\HrFigures;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * On the dashboard of staff who manage HR (Sprint 14): staff dates in the next 30 days, so the
 * daily email has an on-screen twin. Shows nothing when there are none.
 */
class ComingUp extends Component
{
    public function render(): View
    {
        $items = app(HrFigures::class)->comingUp(30);

        return view('livewire.hr.coming-up', ['items' => $items]);
    }
}
