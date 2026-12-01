<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Models\Concerns\BelongsToSchool;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One child's share of an online payment (Parent app 2): their amount and, once Paystack
 * confirms the payment, their receipt.
 *
 * @property int $id
 * @property int $paystack_transaction_id
 * @property int $student_id
 * @property Money $amount
 * @property int|null $payment_id
 * @property-read PaystackTransaction $transaction
 * @property-read Student $student
 * @property-read Payment|null $payment
 */
class PaystackTransactionLine extends Model
{
    use BelongsToSchool;

    /** @var list<string> */
    protected $fillable = ['paystack_transaction_id', 'student_id', 'amount', 'payment_id'];

    /**
     * @return BelongsTo<PaystackTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(PaystackTransaction::class, 'paystack_transaction_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    protected function casts(): array
    {
        return ['amount' => MoneyCast::class];
    }
}
