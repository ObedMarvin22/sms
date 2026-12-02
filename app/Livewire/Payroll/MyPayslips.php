<?php

namespace App\Livewire\Payroll;

use App\Actions\Timetable\TimetableAccess;
use App\Models\Payslip;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * My payslips (Sprint 15, step 4; Obed's choice D): a member of staff's payslips from approved
 * months, each to download. Drafts are never shown.
 */
#[Title('My payslips')]
class MyPayslips extends Component
{
    public function mount(): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && TimetableAccess::staffFor($user) !== null, 403);
    }

    /**
     * @return Collection<int, Payslip>
     */
    public function payslips(): Collection
    {
        $user = Auth::user();
        $me = $user instanceof User ? TimetableAccess::staffFor($user) : null;

        return Payslip::with('run')->where('staff_id', $me?->id)->whereHas('run', fn ($q) => $q->whereIn('status', ['approved', 'paid']))
            ->get()->sortByDesc(fn (Payslip $p) => $p->run->month)->values()->toBase();
    }

    public function render(): View
    {
        return view('livewire.payroll.my-payslips');
    }
}
