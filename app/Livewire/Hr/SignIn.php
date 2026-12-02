<?php

namespace App\Livewire\Hr;

use App\Actions\Hr\StaffSignIn;
use App\Actions\Timetable\TimetableAccess;
use App\Models\StaffAttendance;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * "I'm here" on a staff member's dashboard (Sprint 14, step 5): sign in once a day, and sign out
 * when leaving.
 */
class SignIn extends Component
{
    public function today(): ?StaffAttendance
    {
        $me = TimetableAccess::staffFor($this->user());

        return $me === null ? null : StaffAttendance::where('staff_id', $me->id)->whereDate('date', today())->first();
    }

    public function signIn(StaffSignIn $signIn): void
    {
        try {
            $row = $signIn->signIn($this->user());
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: (string) collect($e->errors())->flatten()->first());

            return;
        }
        Flux::toast(variant: 'success', text: $row->late ? __('Signed in at :time (after :late).', ['time' => $row->signed_in_at->format('H:i'), 'late' => $signIn->lateAfter()]) : __('Signed in at :time. Have a good day.', ['time' => $row->signed_in_at->format('H:i')]));
    }

    public function signOut(StaffSignIn $signIn): void
    {
        try {
            $row = $signIn->signOut($this->user());
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: (string) collect($e->errors())->flatten()->first());

            return;
        }
        Flux::toast(text: __('Signed out at :time.', ['time' => $row->signed_out_at?->format('H:i')]));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.hr.sign-in', ['row' => $this->today()]);
    }
}
