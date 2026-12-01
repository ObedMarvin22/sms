<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Reports\BillingSummaryReport;
use App\Actions\Reports\CollectionsReport;
use App\Actions\Reports\DebtorsReport;
use App\Actions\Reports\FinanceDashboard;
use App\Enums\RoleKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| Sprint 9 step 8: the finance reports take the same number of queries however many students
| and payments there are (measured at full-school size in docs/DRY-RUN.md).
*/

function reportQueries(Closure $work): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $work();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

beforeEach(function () {
    Storage::fake('local');
    setUpFeeSchool(); // Wednesday 28 Oct 2026, first term
    $this->bursar = staffWith(RoleKey::Bursar);
    reportFees($this->p1, ['Tuition' => '1000', 'PTA dues' => '100']);
});

function reportStudents(int $count, string $prefix): void
{
    foreach (range(1, $count) as $i) {
        $student = feeStudent("{$prefix}{$i}");
        reportBill($student);
        reportPay(test()->bursar, $student, (string) (100 * $i), $i % 2 === 0 ? 'cash' : 'momo', '2026-10-'.str_pad((string) (10 + $i), 2, '0', STR_PAD_LEFT));
    }
}

it('runs every finance report in a fixed number of queries', function () {
    $measure = fn () => [
        'collections' => reportQueries(fn () => app(CollectionsReport::class)->table('2026-09-01', '2026-10-28')),
        'debtors' => reportQueries(fn () => app(DebtorsReport::class)->table()),
        'billing' => reportQueries(fn () => app(BillingSummaryReport::class)->table($this->term1)),
        'dashboard' => reportQueries(fn () => app(FinanceDashboard::class)->handle()),
    ];

    reportStudents(2, 'Small');
    $measure(); // warm up: the permission cache loads on first use
    $small = $measure();

    reportStudents(10, 'Large');
    $large = $measure();

    expect($large)->toBe($small);
});
