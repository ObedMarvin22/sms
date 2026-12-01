<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\PaystackTransactionStatus;
use App\Models\Concerns\BelongsToSchool;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Factories\PaystackTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One online payment attempt through Paystack.
 *
 * @property int $id
 * @property int|null $admission_application_id An application fee (Sprint 11): no student, no lines.
 * @property int|null $student_id The child, for a payment for one child; null for several (see lines).
 * @property string $reference
 * @property Money $amount credited to the student
 * @property Money $charge Paystack's fee, when the school passes it on
 * @property Money $total what the parent pays
 * @property string $email
 * @property PaystackTransactionStatus $status
 * @property string|null $attention
 * @property CarbonImmutable|null $resolved_at A bursar resolved the attention (ResolvePaystackAttention).
 * @property int|null $resolved_by
 * @property string|null $resolution
 * @property int|null $payment_id
 * @property int|null $initiated_by
 * @property array<string, mixed>|null $gateway_response
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable $created_at
 * @property-read Student|null $student
 * @property-read Collection<int, PaystackTransactionLine> $lines One per child (Parent app 2).
 * @property-read Payment|null $payment
 */
#[Fillable(['student_id', 'reference', 'amount', 'charge', 'total', 'email', 'initiated_by'])]
class PaystackTransaction extends Model
{
    use BelongsToSchool;

    /** @use HasFactory<PaystackTransactionFactory> */
    use HasFactory;

    use LogsActivity;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending', 'charge' => 0];

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return HasMany<PaystackTransactionLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PaystackTransactionLine::class)->orderBy('id');
    }

    /**
     * The lines, creating the one line of a transaction made before lines existed (or by a
     * factory), so every payment settles the same way.
     *
     * @return Collection<int, PaystackTransactionLine>
     */
    public function linesOrSingle(): Collection
    {
        $lines = $this->lines()->with('student')->get();
        if ($lines->isEmpty() && $this->student_id !== null) {
            $this->lines()->create(['student_id' => $this->student_id, 'amount' => $this->amount, 'payment_id' => $this->payment_id]);
            $lines = $this->lines()->with('student')->get();
        }

        return $lines;
    }

    /**
     * @return BelongsTo<AdmissionApplication, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }

    /**
     * "Ama Mensah", or "Ama Mensah and Kofi Mensah" for a payment for several children, or
     * "Abena Mensah (application GA-APP-2027-0001)" for an application fee.
     */
    public function childNames(): string
    {
        if ($this->admission_application_id !== null) {
            $application = $this->application;

            return $application === null ? 'Application fee' : "{$application->child_name} (application {$application->reference})";
        }

        $names = $this->lines->map(fn (PaystackTransactionLine $line) => $line->student->full_name);
        if ($names->isEmpty() && $this->student !== null) {
            return $this->student->full_name;
        }

        return $names->count() > 1 ? $names->slice(0, -1)->join(', ').' and '.$names->last() : (string) $names->first();
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('payments')
            ->logOnly(['reference', 'amount', 'total', 'status', 'attention', 'payment_id'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class,
            'charge' => MoneyCast::class,
            'total' => MoneyCast::class,
            'status' => PaystackTransactionStatus::class,
            'gateway_response' => 'array',
            'verified_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
