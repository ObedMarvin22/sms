<?php

namespace App\Livewire\Hr;

use App\Actions\Hr\LeaveBalances;
use App\Actions\Hr\LeaveDays;
use App\Actions\Hr\RequestLeave;
use App\Actions\Timetable\TimetableAccess;
use App\Models\AcademicYear;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * My leave (Sprint 14, step 4): what is left this year, asking for leave (with the days worked
 * out as dates are chosen), and my requests, which I can cancel until they start.
 */
#[Title('My leave')]
class MyLeave extends Component
{
    public string $typeId = '';

    public string $from = '';

    public string $to = '';

    public string $reason = '';

    public function mount(): void
    {
        abort_if($this->me() === null, 403);
    }

    public function me(): ?Staff
    {
        $user = Auth::user();

        return $user instanceof User ? TimetableAccess::staffFor($user) : null;
    }

    /**
     * @return list<array{type: LeaveType, days: int|null, carried: int, taken: int, pending: int, left: int|null, own: bool}>
     */
    public function balances(): array
    {
        $year = AcademicYear::current()->first();
        $me = $this->me();

        return $year === null || $me === null ? [] : app(LeaveBalances::class)->for($me, $year);
    }

    /**
     * @return Collection<int, LeaveRequest>
     */
    public function requests(): Collection
    {
        return LeaveRequest::with(['type', 'decider'])->where('staff_id', $this->me()?->id)->orderByDesc('starts_on')->limit(30)->get()->toBase();
    }

    /**
     * The days the chosen dates take, before asking.
     */
    public function days(): ?int
    {
        $type = $this->typeId === '' ? null : LeaveType::find((int) $this->typeId);
        if ($type === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from) !== 1) {
            return null;
        }
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->to) === 1 ? $this->to : $this->from;

        return LeaveDays::count($type, CarbonImmutable::parse($this->from), CarbonImmutable::parse($to));
    }

    public function ask(RequestLeave $leave): void
    {
        $me = $this->me();
        if ($me === null) {
            return;
        }
        $this->resetErrorBag();
        try {
            $r = $leave->ask($this->user(), $me, (int) $this->typeId, $this->from, $this->to ?: $this->from, $this->reason);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        $this->reset('typeId', 'from', 'to', 'reason');
        Flux::toast(variant: 'success', text: __('Asked for :days days. You will get an email when it is decided.', ['days' => $r->days]));
    }

    public function cancel(int $id, RequestLeave $leave): void
    {
        try {
            $leave->cancel($this->user(), LeaveRequest::where('staff_id', $this->me()?->id)->findOrFail($id));
        } catch (ValidationException|AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }
        Flux::toast(text: __('Leave cancelled. The days are back in your balance.'));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.hr.my-leave');
    }
}
