<?php

/*
| Helpers shared by the finance report tests (loaded with require_once, so declared once).
*/

require_once __DIR__.'/../Fees/helpers.php';

use App\Actions\Billing\IssueBill;
use App\Actions\Fees\SaveFeeStructure;
use App\Actions\Payments\RecordPayment;
use App\Enums\Residence;
use App\Models\Bill;
use App\Models\FeeItem;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * @param  array<string, string>  $amounts  fee item name => amount in cedis
 */
function reportFees(SchoolClass $class, array $amounts, ?Term $term = null): void
{
    $byId = [];
    foreach ($amounts as $name => $amount) {
        $byId[FeeItem::where('name', $name)->sole()->id] = $amount;
    }
    app(SaveFeeStructure::class)->handle($term ?? test()->term1, $class, Residence::Day, $byId);
}

function reportBill(Student $student, ?Term $term = null): Bill
{
    return app(IssueBill::class)->handle($student, $term ?? test()->term1);
}

function reportPay(User $by, Student $student, string $amount, string $method = 'cash', string $date = '2026-10-28'): Payment
{
    return app(RecordPayment::class)->handle($by, $student, ['amount' => $amount, 'method' => $method, 'paid_on' => $date,
        'reference' => $method === 'cash' ? null : 'REF'.random_int(1000, 9999)],
        $method === 'cash' ? null : UploadedFile::fake()->image('proof.jpg'));
}
