<?php

namespace App\Livewire\Payroll;

use App\Actions\Payroll\RunPayroll;
use App\Enums\PermissionKey;
use App\Models\PayrollRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Monthly payroll (Sprint 15, step 3): every month's payroll with where it stands and its
 * totals, and starting this month's.
 */
#[Title('Monthly payroll')]
class Runs extends Component
{
    public string $month = '';

    public function mount(): void
    {
        abort_unless($this->user()->can('view-payroll'), 403);
        $this->month = CarbonImmutable::today()->format('Y-m');
    }

    public function canManage(): bool
    {
        return $this->user()->can(PermissionKey::PayrollManage->value);
    }

    /**
     * @return Collection<int, PayrollRun>
     */
    public function runs(): Collection
    {
        return PayrollRun::orderByDesc('month')->get()->toBase();
    }

    public function start(RunPayroll $payroll): void
    {
        $this->resetErrorBag();
        try {
            $run = $payroll->start($this->user(), $this->month);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        $this->redirectRoute('payroll.run', ['run' => $run->id], navigate: true);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.payroll.runs');
    }
}
