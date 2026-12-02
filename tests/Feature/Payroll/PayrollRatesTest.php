<?php

use App\Actions\Payroll\SavePayrollRates;
use App\Enums\PlatformRoleKey;
use App\Livewire\Console\PayrollRates as RatesScreen;
use App\Models\PayrollRates;
use App\Models\User;
use App\Support\Payroll\PayrollCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 15 (payroll) step 1: Ghana's rates and the calculator. The rates seeded are those from
| 1 September 2026: PAYE first GH₵588 0%, next 80 5%, next 100 10%, next 2,900 17.5%, next 16,000
| 25%, next 30,332 30%, above GH₵50,000 35%; SSNIT 5.5% + 13% of basic salary, 13.5% to Tier 1,
| between GH₵587.79 and GH₵69,000.
*/

beforeEach(function () {
    $this->travelTo('2026-12-02 09:00:00');
    $this->calc = new PayrollCalculator(PayrollRates::for(CarbonImmutable::parse('2026-11-01')));
});

function cedis(float $amount): int
{
    return (int) round($amount * 100);
}

describe('PAYE', function () {
    it('takes nothing up to GH₵588, and each band at its rate', function (float $chargeable, float $tax) {
        expect($this->calc->paye(cedis($chargeable)))->toBe(cedis($tax));
    })->with([
        'nothing' => [0, 0],
        'top of the free band' => [588, 0],
        'one pesewa into 5%' => [588.01, 0.00],      // 0.0005 rounds to nothing
        'top of 5%' => [668, 4.00],
        'top of 10%' => [768, 14.00],
        'top of 17.5%' => [3668, 521.50],
        'top of 25%' => [19668, 4521.50],
        'top of 30% (GH₵50,000)' => [50000, 13621.10],
        'into 35%' => [60000, 17121.10],
        'rounding half up' => [770.03, 14.36],        // 14 + 2.03 × 17.5% = 14.35525
    ]);

    it('matches a worked example: GH₵3,000 basic, no allowances', function () {
        $pay = $this->calc->month(cedis(3000), 0, 0, true);

        expect($pay['ssnit'])->toBe(['base' => 300000, 'employee' => 16500, 'employer' => 39000, 'tier1' => 40500, 'tier2' => 15000])
            ->and($pay['chargeable'])->toBe(283500)  // 3,000 − 165
            ->and($pay['paye'])->toBe(37573);         // 4 + 10 + 2,067 × 17.5% = 375.725
    });

    it('taxes allowances but works SSNIT out on basic only', function () {
        $pay = $this->calc->month(cedis(2500), cedis(500), cedis(200), true); // 200 not taxable

        expect($pay['ssnit']['employee'])->toBe(13750)  // 5.5% of 2,500
            ->and($pay['taxable'])->toBe(300000)->and($pay['gross'])->toBe(320000)
            ->and($pay['chargeable'])->toBe(286250)
            ->and($pay['paye'])->toBe(cedis(14 + (2862.50 - 768) * 0.175));
    });
});

describe('SSNIT', function () {
    it('holds contributions to the highest insurable earnings', function () {
        $pay = $this->calc->month(cedis(100000), 0, 0, true);

        expect($pay['ssnit'])->toBe(['base' => 6900000, 'employee' => 379500, 'employer' => 897000, 'tier1' => 931500, 'tier2' => 345000])
            ->and($pay['paye'])->toBe(cedis(13621.10 + (96205 - 50000) * 0.35)); // 29,792.85
    });

    it('works on the lowest insurable earnings for a small basic, tiers adding up', function () {
        $s = $this->calc->ssnit(cedis(500));

        expect($s['base'])->toBe(58779)
            ->and($s['employee'])->toBe(3233)->and($s['employer'])->toBe(7641)  // 32.33, 76.41
            ->and($s['tier1'])->toBe(7935)                                        // 79.35
            ->and($s['tier1'] + $s['tier2'])->toBe($s['employee'] + $s['employer']);
    });

    it('takes nothing from staff who pay no SSNIT', function () {
        $pay = $this->calc->month(cedis(700), 0, 0, false);

        expect($pay['ssnit']['employee'])->toBe(0)->and($pay['chargeable'])->toBe(70000)->and($pay['paye'])->toBe(cedis(4 + 3.20));
    });
});

describe('the rates', function () {
    it('uses the rates in force in a month, and none before the first', function () {
        PayrollRates::create(['effective_from' => '2027-01-01', 'paye_bands' => [[60000, 0], [null, 1000]], 'ssnit_employee_bp' => 550,
            'ssnit_employer_bp' => 1300, 'ssnit_tier1_bp' => 1350, 'ssnit_min_pesewas' => 60000, 'ssnit_max_pesewas' => 7000000]);

        expect(PayrollRates::for(CarbonImmutable::parse('2026-12-15'))->effective_from->toDateString())->toBe('2026-09-01')
            ->and(PayrollRates::for(CarbonImmutable::parse('2027-01-31'))->effective_from->toDateString())->toBe('2027-01-01')
            ->and(PayrollRates::for(CarbonImmutable::parse('2026-08-31')))->toBeNull();
    });

    it('lets Orange Tree staff who manage billing add new rates from a later month, never change ones in force', function () {
        $admin = User::factory()->platform()->create();
        $support = User::factory()->platform(PlatformRoleKey::Support)->create();
        $data = ['effective_from' => '2027-01-01', 'bands' => [['width' => '600', 'rate' => '0'], ['width' => '', 'rate' => '10']],
            'ssnit_employee' => '5.5', 'ssnit_employer' => '13', 'ssnit_tier1' => '13.5', 'ssnit_min' => '600', 'ssnit_max' => '70,000'];

        $new = app(SavePayrollRates::class)->handle($admin, $data);
        expect($new->paye_bands)->toBe([[60000, 0], [null, 1000]])->and($new->ssnit_max_pesewas)->toBe(7000000)
            ->and(fn () => app(SavePayrollRates::class)->handle($admin, $data, PayrollRates::whereDate('effective_from', '2026-09-01')->sole()))->toThrow(ValidationException::class, 'already in force')
            ->and(fn () => app(SavePayrollRates::class)->handle($admin, [...$data, 'effective_from' => '2027-02-15']))->toThrow(ValidationException::class, 'first of a month')
            ->and(fn () => app(SavePayrollRates::class)->handle($admin, [...$data, 'effective_from' => '2027-03-01', 'bands' => [['width' => '600', 'rate' => '0'], ['width' => '900', 'rate' => '10']]]))->toThrow(ValidationException::class, 'except the last')
            ->and(fn () => app(SavePayrollRates::class)->handle($support, $data))->toThrow(AuthorizationException::class);
    });

    it('shows the rates in the console, the current ones marked in force', function () {
        $this->actingAs(User::factory()->platform()->create(), 'platform');

        Livewire::test(RatesScreen::class)->assertSee('From 1 September 2026')->assertSee('In force')->assertSee('17.5%')->assertSee('GH₵69,000.00')
            ->call('startCreate')->assertSet('form.effective_from', '2027-01-01')->assertSet('form.ssnit_employee', '5.5');
    });
});
