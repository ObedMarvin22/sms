<?php

namespace App\Livewire\Hr;

use App\Actions\Hr\HrFigures;
use App\Enums\PermissionKey;
use App\Models\AcademicYear;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * HR at a glance (Sprint 14, step 6): who works here, dates coming up (contracts, probations,
 * licences), leave taken this year and waiting, and how staff sign in. No private details.
 */
#[Title('HR overview')]
class Overview extends Component
{
    public function mount(): void
    {
        abort_unless($this->user()->can('manage-leave'), 403);
    }

    public function canManage(): bool
    {
        return $this->user()->can(PermissionKey::HrManage->value);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        $f = app(HrFigures::class);

        return view('livewire.hr.overview', [
            'headcount' => $f->headcount(),
            'comingUp' => $f->comingUp(),
            'leave' => $f->leave(AcademicYear::current()->first()),
            'signIns' => $f->signIns(),
        ]);
    }
}
