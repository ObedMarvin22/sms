<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Models\Concerns\BelongsToSchool;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Factories\BillInstalmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part of a bill and when it is due.
 *
 * @property int $id
 * @property int $bill_id
 * @property int $sequence
 * @property CarbonImmutable $due_on
 * @property CarbonImmutable|null $due_reminded_at the "due soon" reminder was dealt with (Parent app 2)
 * @property CarbonImmutable|null $overdue_reminded_at the "overdue" reminder was dealt with
 * @property Money $amount
 * @property-read Bill $bill
 */
#[Fillable(['bill_id', 'sequence', 'due_on', 'amount'])]
class BillInstalment extends Model
{
    use BelongsToSchool;

    /** @use HasFactory<BillInstalmentFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Bill, $this>
     */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['due_on' => 'immutable_date', 'amount' => MoneyCast::class, 'due_reminded_at' => 'immutable_datetime', 'overdue_reminded_at' => 'immutable_datetime'];
    }
}
