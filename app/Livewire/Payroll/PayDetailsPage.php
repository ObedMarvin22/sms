<?php

namespace App\Livewire\Payroll;

use App\Actions\Payroll\PayDetails;
use App\Enums\PermissionKey;
use App\Enums\StaffStatus;
use App\Models\PayItem;
use App\Models\Staff;
use App\Models\StaffLoan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Pay details (Sprint 15, step 2): every member of staff with this month's basic salary,
 * allowances, deductions and loans, and an estimate of their take-home pay. Staff who manage
 * payroll open a person to change their pay.
 */
#[Title('Pay details')]
class PayDetailsPage extends Component
{
    #[Url(as: 'q')]
    public string $search = '';

    public ?int $staffId = null;

    /** @var array<string, string> */
    public array $basic = ['amount' => '', 'from' => ''];

    /** @var array<string, mixed> */
    public array $item = ['kind' => 'allowance', 'label' => '', 'amount' => '', 'taxable' => true, 'from' => '', 'to' => ''];

    /** @var array<string, string> */
    public array $loan = ['label' => '', 'principal' => '', 'monthly' => '', 'from' => ''];

    public function mount(): void
    {
        abort_unless($this->user()->can('view-payroll'), 403);
    }

    public function canManage(): bool
    {
        return $this->user()->can(PermissionKey::PayrollManage->value);
    }

    public function month(): CarbonImmutable
    {
        return CarbonImmutable::today()->startOfMonth();
    }

    /**
     * @return list<array{staff: Staff, pay: array<string, mixed>}>
     */
    public function rows(): array
    {
        $q = mb_strtolower(trim($this->search));

        return array_values(Staff::where('status', StaffStatus::Active->value)->orderBy('first_name')->orderBy('last_name')->get()
            ->filter(fn (Staff $s) => $q === '' || str_contains(mb_strtolower($s->full_name), $q))
            ->map(fn (Staff $s) => ['staff' => $s, 'pay' => PayDetails::for($s, $this->month())])->all());
    }

    public function person(): ?Staff
    {
        return $this->staffId === null ? null : Staff::find($this->staffId);
    }

    /**
     * Everything on record for the person: every pay item (also ended ones) and every loan.
     *
     * @return array{items: Collection<int, PayItem>, loans: Collection<int, StaffLoan>}
     */
    public function history(): array
    {
        return [
            'items' => PayItem::where('staff_id', $this->staffId)->orderBy('kind')->orderByDesc('starts_on')->get()->toBase(),
            'loans' => StaffLoan::where('staff_id', $this->staffId)->orderByDesc('starts_on')->get()->toBase(),
        ];
    }

    public function open(int $id): void
    {
        $this->resetErrorBag();
        $this->staffId = Staff::findOrFail($id)->id;
        $next = $this->month()->format('Y-m');
        $this->basic = ['amount' => '', 'from' => $next];
        $this->item = ['kind' => 'allowance', 'label' => '', 'amount' => '', 'taxable' => true, 'from' => $next, 'to' => ''];
        $this->loan = ['label' => 'Salary advance', 'principal' => '', 'monthly' => '', 'from' => $next];
        Flux::modal('pay-person')->show();
    }

    public function saveBasic(PayDetails $pay): void
    {
        $this->attempt(fn () => $pay->setBasic($this->user(), $this->staffOrFail(), $this->basic['amount'], $this->basic['from']), __('Basic salary saved.'));
    }

    public function addItem(PayDetails $pay): void
    {
        $this->attempt(fn () => $pay->addItem($this->user(), $this->staffOrFail(), (string) $this->item['kind'], (string) $this->item['label'],
            (string) $this->item['amount'], (bool) $this->item['taxable'], (string) $this->item['from'], (string) $this->item['to']), __('Added.'));
        if ($this->getErrorBag()->isEmpty()) {
            $this->item = [...$this->item, 'label' => '', 'amount' => '', 'to' => ''];
        }
    }

    public function endItem(int $id, PayDetails $pay): void
    {
        $item = PayItem::where('staff_id', $this->staffId)->findOrFail($id);
        $this->attempt(fn () => $pay->endItem($this->user(), $item, $this->month()->subMonth()->format('Y-m')), __(':label ends after :month.', ['label' => $item->label, 'month' => $this->month()->subMonth()->format('F Y')]));
    }

    public function addLoan(PayDetails $pay): void
    {
        $this->attempt(fn () => $pay->addLoan($this->user(), $this->staffOrFail(), $this->loan['label'], $this->loan['principal'], $this->loan['monthly'], $this->loan['from']), __('Loan added.'));
    }

    public function stopLoan(int $id, PayDetails $pay): void
    {
        $this->attempt(fn () => $pay->stopLoan($this->user(), StaffLoan::where('staff_id', $this->staffId)->findOrFail($id)), __('Loan stopped.'));
    }

    private function attempt(callable $action, string $done): void
    {
        $this->resetErrorBag();
        try {
            $action();
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::toast(variant: 'success', text: $done);
    }

    private function staffOrFail(): Staff
    {
        return Staff::findOrFail($this->staffId);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.payroll.pay-details');
    }
}
