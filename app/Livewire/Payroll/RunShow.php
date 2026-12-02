<?php

namespace App\Livewire\Payroll;

use App\Actions\Payroll\CorrectPayslip;
use App\Actions\Payroll\PayrollFiles;
use App\Actions\Payroll\RunPayroll;
use App\Enums\PayrollStatus;
use App\Enums\PermissionKey;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Staff;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * One month's payroll (Sprint 15, step 3): totals, every payslip, one-off lines while it is a
 * draft, and the next step (submit, approve or send back, mark paid).
 */
#[Title('Payroll')]
class RunShow extends Component
{
    #[Locked]
    public int $runId;

    public string $search = '';

    /** @var list<string> */
    public array $missing = [];

    /** @var array<string, mixed> */
    public array $oneOff = ['staff_id' => '', 'kind' => 'pay', 'label' => '', 'amount' => '', 'taxable' => true];

    public string $reason = '';

    public string $paidOn = '';

    public string $filedOn = '';

    public ?int $correcting = null;

    /** @var array<string, mixed> */
    public array $correction = ['kind' => 'pay', 'label' => '', 'amount' => '', 'taxable' => true, 'reason' => ''];

    public function mount(int $run): void
    {
        abort_unless($this->user()->can('view-payroll'), 403);
        $this->runId = PayrollRun::findOrFail($run)->id;
        $this->paidOn = today()->toDateString();
        $this->filedOn = today()->toDateString();
    }

    public function run(): PayrollRun
    {
        return PayrollRun::with('rates')->findOrFail($this->runId);
    }

    public function canManage(): bool
    {
        return $this->user()->can(PermissionKey::PayrollManage->value);
    }

    public function canApprove(): bool
    {
        $run = $this->run();

        return $this->user()->can(PermissionKey::PayrollApprove->value) && $run->status === PayrollStatus::Submitted && $run->submitted_by !== $this->user()->id;
    }

    /**
     * @return Collection<int, Payslip>
     */
    public function payslips(): Collection
    {
        $q = mb_strtolower(trim($this->search));

        return Payslip::with('lines')->where('payroll_run_id', $this->runId)->get()->toBase()
            ->filter(fn (Payslip $p) => $q === '' || str_contains(mb_strtolower((string) $p->snapshot['name']), $q))
            ->sortBy(fn (Payslip $p) => $p->snapshot['name'])->values();
    }

    /**
     * @return Collection<int, PayrollAdjustment>
     */
    public function oneOffs(): Collection
    {
        return PayrollAdjustment::whereDate('month', $this->run()->month)->orderBy('id')->get()->toBase();
    }

    /**
     * @return Collection<int, Staff>
     */
    public function staffList(): Collection
    {
        return Staff::whereIn('id', Payslip::where('payroll_run_id', $this->runId)->select('staff_id'))->orderBy('first_name')->get()->toBase();
    }

    public function recompute(RunPayroll $payroll): void
    {
        $this->attempt(function () use ($payroll) {
            $this->missing = $payroll->compute($this->run());
        }, __('Worked out again from the latest pay details.'));
    }

    public function startOneOff(): void
    {
        abort_unless($this->canManage(), 403);
        $this->resetErrorBag();
        $this->oneOff = ['staff_id' => '', 'kind' => 'pay', 'label' => '', 'amount' => '', 'taxable' => true];
        Flux::modal('one-off')->show();
    }

    public function addOneOff(RunPayroll $payroll): void
    {
        $staff = Staff::find((int) $this->oneOff['staff_id']);
        if ($staff === null) {
            $this->addError('staff', __('Choose who.'));

            return;
        }
        $this->attempt(fn () => $payroll->addOneOff($this->user(), $this->run(), $staff, (string) $this->oneOff['kind'], (string) $this->oneOff['label'],
            (string) $this->oneOff['amount'], (bool) $this->oneOff['taxable']), __('Added, and the payslip worked out again.'));
        if ($this->getErrorBag()->isEmpty()) {
            Flux::modal('one-off')->close();
        }
    }

    public function removeOneOff(int $id, RunPayroll $payroll): void
    {
        $this->attempt(fn () => $payroll->removeOneOff($this->user(), $this->run(), PayrollAdjustment::findOrFail($id)), __('Removed.'));
    }

    public function submit(RunPayroll $payroll): void
    {
        $this->attempt(fn () => $payroll->submit($this->user(), $this->run()), __('Submitted for approval.'));
    }

    public function approve(RunPayroll $payroll): void
    {
        $this->attempt(fn () => $payroll->approve($this->user(), $this->run()), __('Approved. This month is now locked.'));
    }

    public function sendBack(RunPayroll $payroll): void
    {
        $this->attempt(fn () => $payroll->sendBack($this->user(), $this->run(), $this->reason), __('Sent back to be changed.'));
        if ($this->getErrorBag()->isEmpty()) {
            Flux::modal('send-back')->close();
        }
    }

    public function markPaid(RunPayroll $payroll): void
    {
        $this->attempt(fn () => $payroll->markPaid($this->user(), $this->run(), $this->paidOn), __('Marked paid.'));
        if ($this->getErrorBag()->isEmpty()) {
            Flux::modal('mark-paid')->close();
        }
    }

    public function markFiled(string $which, PayrollFiles $files): void
    {
        $this->attempt(fn () => $files->markFiled($this->user(), $this->run(), $which, $this->filedOn), $which === 'ssnit' ? __('SSNIT marked paid over.') : __('PAYE marked paid over.'));
    }

    public function startCorrection(int $payslipId): void
    {
        abort_unless($this->canManage() && $this->run()->status->locked(), 403);
        $this->resetErrorBag();
        $this->correcting = Payslip::where('payroll_run_id', $this->runId)->findOrFail($payslipId)->id;
        $this->correction = ['kind' => 'pay', 'label' => '', 'amount' => '', 'taxable' => true, 'reason' => ''];
        Flux::modal('correct')->show();
    }

    public function saveCorrection(CorrectPayslip $correct): void
    {
        if ($this->correcting === null) {
            return;
        }
        $this->attempt(fn () => $correct->handle($this->user(), Payslip::with('run')->findOrFail($this->correcting), (string) $this->correction['kind'],
            (string) $this->correction['label'], (string) $this->correction['amount'], (bool) $this->correction['taxable'], (string) $this->correction['reason']),
            __('Correction added to :month.', ['month' => CorrectPayslip::nextOpenMonth()->format('F Y')]));
        if ($this->getErrorBag()->isEmpty()) {
            Flux::modal('correct')->close();
        }
    }

    public function discard(RunPayroll $payroll): void
    {
        $month = $this->run()->name();
        $this->attempt(fn () => $payroll->discard($this->user(), $this->run()), __(':month draft discarded.', ['month' => $month]));
        if ($this->getErrorBag()->isEmpty()) {
            $this->redirectRoute('payroll.runs', navigate: true);
        }
    }

    private function attempt(callable $action, string $done): void
    {
        $this->resetErrorBag();
        try {
            $action();
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        } catch (AuthorizationException $e) {
            $this->addError('run', $e->getMessage());

            return;
        }
        Flux::toast(variant: 'success', text: $done);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.payroll.run-show', ['run' => $this->run(), 'totals' => RunPayroll::totals($this->run())]);
    }
}
