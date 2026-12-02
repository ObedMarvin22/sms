<?php

namespace App\Actions\Payroll;

use App\Models\PayrollRates;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Ghana's payroll rates from a month on (Sprint 15, step 1), set by Orange Tree staff who
 * manage billing, in the console, when a budget changes them. Rates already in force are never
 * changed (a past month must keep the rates it was paid under): a change is a new row.
 */
class SavePayrollRates
{
    /**
     * @param  array{effective_from?: string, bands?: list<array{width?: string, rate?: string}>, ssnit_employee?: string, ssnit_employer?: string, ssnit_tier1?: string, ssnit_min?: string, ssnit_max?: string, note?: string}  $data
     */
    public function handle(User $by, array $data, ?PayrollRates $rates = null): PayrollRates
    {
        if (! $by->can('manage-billing')) {
            throw new AuthorizationException('Only Orange Tree staff who manage billing change payroll rates.');
        }
        if ($rates !== null && $rates->effective_from->lte(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['effective_from' => 'These rates are already in force; add new rates from a later month instead.']);
        }
        $from = trim((string) ($data['effective_from'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-01$/', $from) !== 1) {
            throw ValidationException::withMessages(['effective_from' => 'Rates start on the first of a month.']);
        }
        if (PayrollRates::whereDate('effective_from', $from)->when($rates !== null, fn ($q) => $q->whereKeyNot($rates?->id))->exists()) {
            throw ValidationException::withMessages(['effective_from' => 'There are already rates from that month.']);
        }

        $bands = [];
        $rows = array_values(array_filter((array) ($data['bands'] ?? []), fn ($b) => trim((string) ($b['width'] ?? '')) !== '' || trim((string) ($b['rate'] ?? '')) !== ''));
        foreach ($rows as $i => $row) {
            $last = $i === count($rows) - 1;
            $width = trim((string) ($row['width'] ?? ''));
            if ($last !== ($width === '')) {
                throw ValidationException::withMessages(['bands' => 'Give every band an amount except the last, which takes the rest.']);
            }
            $bands[] = [$last ? null : $this->money($width, 'bands'), $this->basisPoints((string) ($row['rate'] ?? ''), 'bands')];
        }
        if (count($bands) < 2) {
            throw ValidationException::withMessages(['bands' => 'Give the PAYE bands, the last taking the rest.']);
        }

        $employee = $this->basisPoints((string) ($data['ssnit_employee'] ?? ''), 'ssnit_employee');
        $employer = $this->basisPoints((string) ($data['ssnit_employer'] ?? ''), 'ssnit_employer');
        $tier1 = $this->basisPoints((string) ($data['ssnit_tier1'] ?? ''), 'ssnit_tier1');
        if ($tier1 > $employee + $employer) {
            throw ValidationException::withMessages(['ssnit_tier1' => 'Tier 1 cannot be more than the two contributions together.']);
        }
        $min = $this->money((string) ($data['ssnit_min'] ?? ''), 'ssnit_min');
        $max = $this->money((string) ($data['ssnit_max'] ?? ''), 'ssnit_max');
        if ($max <= $min) {
            throw ValidationException::withMessages(['ssnit_max' => 'The highest insurable earnings must be above the lowest.']);
        }

        $rates ??= new PayrollRates(['created_by' => $by->id]);
        $rates->fill([
            'effective_from' => $from, 'paye_bands' => $bands,
            'ssnit_employee_bp' => $employee, 'ssnit_employer_bp' => $employer, 'ssnit_tier1_bp' => $tier1,
            'ssnit_min_pesewas' => $min, 'ssnit_max_pesewas' => $max, 'note' => trim((string) ($data['note'] ?? '')) ?: null,
        ])->save();

        return $rates;
    }

    private function money(string $value, string $field): int
    {
        try {
            $pesewas = Money::parse($value)->pesewas;
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$field => "\"{$value}\" is not an amount in cedis."]);
        }
        if ($pesewas <= 0) {
            throw ValidationException::withMessages([$field => 'Amounts must be more than nothing.']);
        }

        return $pesewas;
    }

    /**
     * "5.5" (percent) to 550 basis points.
     */
    private function basisPoints(string $value, string $field): int
    {
        $value = trim(str_replace('%', '', $value));
        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $value) !== 1 || (float) $value > 100) {
            throw ValidationException::withMessages([$field => 'Enter a percentage from 0 to 100, like 17.5.']);
        }

        return (int) round((float) $value * 100);
    }
}
