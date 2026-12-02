<?php

namespace App\Livewire\Hr;

use App\Actions\Hr\StaffSignIn;
use App\Enums\PermissionKey;
use App\Enums\StaffStatus;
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
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Staff today (Sprint 14, step 5): who has signed in, who is late, who is on leave and who is not
 * in yet, for today or an earlier day. HR staff record a sign-in for someone and set the late time.
 */
#[Title('Staff today')]
class StaffToday extends Component
{
    #[Url(as: 'day')]
    public string $day = '';

    #[Url(as: 'show')]
    public string $show = '';

    public string $search = '';

    /** @var array{staff_id: string, time: string, note: string} */
    public array $record = ['staff_id' => '', 'time' => '', 'note' => ''];

    public string $lateAfter = '';

    public function mount(StaffSignIn $signIn): void
    {
        abort_unless($this->user()->can('manage-leave'), 403);
        $this->lateAfter = $signIn->lateAfter();
    }

    public function date(): CarbonImmutable
    {
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->day) === 1 ? CarbonImmutable::parse($this->day) : CarbonImmutable::today();

        return $day->min(CarbonImmutable::today());
    }

    /**
     * @return list<array{staff: Staff, state: string, row: mixed, leave: string|null}>
     */
    public function board(): array
    {
        return app(StaffSignIn::class)->board($this->date());
    }

    /**
     * @param  list<array{staff: Staff, state: string, row: mixed, leave: string|null}>  $board
     * @return list<array{staff: Staff, state: string, row: mixed, leave: string|null}>
     */
    public function filtered(array $board): array
    {
        $q = mb_strtolower(trim($this->search));

        return array_values(array_filter($board, fn ($b) => ($this->show === '' || $b['state'] === $this->show)
            && ($q === '' || str_contains(mb_strtolower($b['staff']->full_name), $q))));
    }

    public function canManage(): bool
    {
        return $this->user()->can(PermissionKey::HrManage->value);
    }

    /**
     * @return Collection<int, Staff>
     */
    public function staffList(): Collection
    {
        return Staff::where('status', StaffStatus::Active->value)->orderBy('first_name')->get()->toBase();
    }

    public function startRecord(?int $staffId = null): void
    {
        abort_unless($this->canManage(), 403);
        $this->resetErrorBag();
        $this->record = ['staff_id' => (string) ($staffId ?? ''), 'time' => '', 'note' => ''];
        Flux::modal('record-sign-in')->show();
    }

    public function saveRecord(StaffSignIn $signIn): void
    {
        $staff = Staff::find((int) $this->record['staff_id']);
        if ($staff === null) {
            $this->addError('staff', __('Choose who.'));

            return;
        }
        try {
            $signIn->record($this->user(), $staff, $this->date()->toDateString(), $this->record['time'], $this->record['note']);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::modal('record-sign-in')->close();
        Flux::toast(variant: 'success', text: __('Sign-in recorded for :name.', ['name' => $staff->first_name]));
    }

    public function saveLateAfter(StaffSignIn $signIn): void
    {
        try {
            $signIn->setLateAfter($this->user(), $this->lateAfter);
        } catch (ValidationException|AuthorizationException $e) {
            $this->addError('late_after', $e instanceof ValidationException ? (string) collect($e->errors())->flatten()->first() : $e->getMessage());

            return;
        }
        Flux::toast(variant: 'success', text: __('Staff signing in after :time are now late.', ['time' => $this->lateAfter]));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.hr.staff-today');
    }
}
