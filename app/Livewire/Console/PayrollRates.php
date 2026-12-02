<?php

namespace App\Livewire\Console;

use App\Actions\Payroll\SavePayrollRates;
use App\Models\PayrollRates as Rates;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Ghana's payroll rates (Sprint 15, step 1), for Orange Tree staff: the PAYE bands and SSNIT
 * rates in force from each month. A new budget is a new set from its first month.
 */
#[Layout('layouts::console')]
#[Title('Payroll rates')]
class PayrollRates extends Component
{
    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $this->authorize('view-billing');
    }

    public function canManage(): bool
    {
        return Auth::user()?->can('manage-billing') ?? false;
    }

    /**
     * @return Collection<int, Rates>
     */
    public function sets(): Collection
    {
        return Rates::orderByDesc('effective_from')->get()->toBase();
    }

    public function startCreate(): void
    {
        abort_unless($this->canManage(), 403);
        $latest = Rates::orderByDesc('effective_from')->first();
        $this->editingId = null;
        $this->loadForm($latest, today()->addMonthNoOverflow()->startOfMonth()->toDateString());
    }

    public function startEdit(int $id): void
    {
        abort_unless($this->canManage(), 403);
        $rates = Rates::findOrFail($id);
        $this->editingId = $rates->id;
        $this->loadForm($rates, $rates->effective_from->toDateString());
    }

    public function addBand(): void
    {
        $bands = $this->form['bands'];
        array_splice($bands, max(0, count($bands) - 1), 0, [['width' => '', 'rate' => '']]);
        $this->form['bands'] = $bands;
    }

    public function save(SavePayrollRates $save): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);
        $this->resetErrorBag();
        try {
            $save->handle($user, $this->form, $this->editingId === null ? null : Rates::findOrFail($this->editingId));
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::modal('rates')->close();
        Flux::toast(variant: 'success', text: __('Payroll rates saved.'));
    }

    private function loadForm(?Rates $rates, string $from): void
    {
        $this->resetErrorBag();
        $money = fn (?int $p) => $p === null ? '' : rtrim(rtrim(number_format($p / 100, 2, '.', ''), '0'), '.');
        $pct = fn (int $bp) => rtrim(rtrim(number_format($bp / 100, 2, '.', ''), '0'), '.');
        $this->form = [
            'effective_from' => $from,
            'bands' => $rates === null ? [['width' => '', 'rate' => ''], ['width' => '', 'rate' => '']]
                : array_map(fn ($b) => ['width' => $money($b[0]), 'rate' => $pct((int) $b[1])], $rates->paye_bands),
            'ssnit_employee' => $rates ? $pct($rates->ssnit_employee_bp) : '5.5',
            'ssnit_employer' => $rates ? $pct($rates->ssnit_employer_bp) : '13',
            'ssnit_tier1' => $rates ? $pct($rates->ssnit_tier1_bp) : '13.5',
            'ssnit_min' => $money($rates?->ssnit_min_pesewas),
            'ssnit_max' => $money($rates?->ssnit_max_pesewas),
            'note' => '',
        ];
        Flux::modal('rates')->show();
    }

    public function render(): View
    {
        return view('livewire.console.payroll-rates');
    }
}
