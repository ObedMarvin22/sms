<?php

namespace App\Livewire\Hr;

use App\Actions\Hr\SaveLeaveType;
use App\Enums\PermissionKey;
use App\Models\LeaveType;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The school's leave types (Sprint 14, step 3): add the usual ones in one go, then change any.
 */
#[Title('Leave types')]
class LeaveTypes extends Component
{
    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        abort_unless($this->user()->can(PermissionKey::HrManage->value), 403);
    }

    /**
     * @return Collection<int, LeaveType>
     */
    public function types(): Collection
    {
        return LeaveType::orderBy('sequence')->get()->toBase();
    }

    public function setUpDefaults(SaveLeaveType $save): void
    {
        $n = $save->setUpDefaults($this->user());
        Flux::toast(variant: 'success', text: __(':n leave types added. Change any to suit your school.', ['n' => $n]));
    }

    public function startCreate(): void
    {
        $this->resetErrorBag();
        $this->editingId = null;
        $this->form = ['name' => '', 'days_per_year' => '', 'counts' => LeaveType::WORKING, 'for' => 'all', 'paid' => true, 'carry_over_max' => 0, 'active' => true];
        Flux::modal('leave-type')->show();
    }

    public function startEdit(int $id): void
    {
        $t = LeaveType::findOrFail($id);
        $this->resetErrorBag();
        $this->editingId = $t->id;
        $this->form = ['name' => $t->name, 'days_per_year' => (string) ($t->days_per_year ?? ''), 'counts' => $t->counts, 'for' => $t->for,
            'paid' => $t->paid, 'carry_over_max' => $t->carry_over_max, 'active' => $t->active];
        Flux::modal('leave-type')->show();
    }

    public function save(SaveLeaveType $save): void
    {
        try {
            $save->handle($this->user(), $this->form, $this->editingId === null ? null : LeaveType::findOrFail($this->editingId));
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::modal('leave-type')->close();
        Flux::toast(variant: 'success', text: __('Leave type saved.'));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.hr.leave-types');
    }
}
