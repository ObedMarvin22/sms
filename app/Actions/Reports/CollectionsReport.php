<?php

namespace App\Actions\Reports;

use App\Enums\PaymentMethod;
use App\Models\AdmissionApplication;
use App\Models\Enrolment;
use App\Models\Payment;
use App\Models\PaystackTransaction;
use App\Models\PaystackTransactionLine;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Reports\ReportTable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Money received (SPEC section 8, Sprint 9): payments dated in a period, not reversed, totalled
 * by method, by day, by class (the student's class now) and by the staff member who recorded
 * them (the daily cash-up), plus Paystack charges parents paid and the payments reversed.
 * Every total is summed in the database from the same rows, so they agree with the ledger.
 */
class CollectionsReport
{
    public const MAX_DAYS = 400;

    /**
     * @return array{
     *     from: CarbonImmutable, to: CarbonImmutable, method: PaymentMethod|null, class: SchoolClass|null,
     *     total: Money, count: int, applications: array{count: int, total: Money},
     *     byMethod: list<array{method: PaymentMethod, count: int, total: Money}>,
     *     byDay: list<array{date: CarbonImmutable, count: int, total: Money}>,
     *     byClass: list<array{class: string, count: int, total: Money}>,
     *     byRecorder: list<array{recorder: string, method: PaymentMethod, count: int, total: Money}>,
     *     charges: Money,
     *     reversed: array{count: int, total: Money}
     * }
     */
    public function handle(string $from, string $to, ?string $method = null, ?int $classId = null): array
    {
        [$start, $end] = self::period($from, $to);
        $methodEnum = $method === null || $method === '' ? null : (PaymentMethod::tryFrom($method) ?? throw ValidationException::withMessages(['method' => 'Choose a payment method.']));
        $class = $classId === null ? null : SchoolClass::find($classId);

        $base = fn (): Builder => $this->query($start, $end, $methodEnum, $class);

        $row = $base()->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total')->toBase()->first();

        $byMethod = [];
        foreach ($base()->selectRaw('method, COUNT(*) AS n, SUM(amount) AS total')->groupBy('method')->orderBy('method')->toBase()->get() as $r) {
            $byMethod[] = ['method' => PaymentMethod::from((string) $r->method), 'count' => (int) $r->n, 'total' => Money::pesewas((int) $r->total)];
        }

        $byDay = [];
        foreach ($base()->selectRaw('paid_on, COUNT(*) AS n, SUM(amount) AS total')->groupBy('paid_on')->orderBy('paid_on')->toBase()->get() as $r) {
            $byDay[] = ['date' => CarbonImmutable::parse((string) $r->paid_on), 'count' => (int) $r->n, 'total' => Money::pesewas((int) $r->total)];
        }

        $byClass = [];
        $classRows = $base()
            ->leftJoin('enrolments', fn ($join) => $join->on('enrolments.student_id', '=', 'payments.student_id')->where('enrolments.is_current', true))
            ->leftJoin('streams', 'streams.id', '=', 'enrolments.stream_id')
            ->leftJoin('school_classes', 'school_classes.id', '=', 'streams.school_class_id')
            ->selectRaw('school_classes.name AS class_name, MIN(school_classes.sequence) AS seq, COUNT(*) AS n, SUM(payments.amount) AS total')
            ->groupBy('school_classes.name')->orderByRaw('MIN(school_classes.sequence) IS NULL, MIN(school_classes.sequence)')
            ->toBase()->get();
        foreach ($classRows as $r) {
            $byClass[] = ['class' => $r->class_name === null ? 'Not in a class now' : (string) $r->class_name, 'count' => (int) $r->n, 'total' => Money::pesewas((int) $r->total)];
        }

        $byRecorder = [];
        $names = User::pluck('name', 'id');
        foreach ($base()->selectRaw('recorded_by, method, COUNT(*) AS n, SUM(amount) AS total')->groupBy('recorded_by', 'method')->orderBy('recorded_by')->toBase()->get() as $r) {
            $byRecorder[] = [
                'recorder' => $r->recorded_by === null ? 'Paystack (online)' : (string) ($names[(int) $r->recorded_by] ?? 'Former staff'),
                'method' => PaymentMethod::from((string) $r->method),
                'count' => (int) $r->n,
                'total' => Money::pesewas((int) $r->total),
            ];
        }

        // Each online payment's charge once, also when it paid for several children (Parent app 2).
        $charges = (int) PaystackTransaction::whereIn('id', PaystackTransactionLine::whereIn('payment_id', $base()->select('payments.id'))->select('paystack_transaction_id'))->sum('charge');

        $reversed = Payment::query()->whereBetween('paid_on', [$start->toDateString(), $end->toDateString()])->whereNotNull('reversed_at')
            ->when($methodEnum !== null, fn ($q) => $q->where('method', $methodEnum?->value))
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total')->toBase()->first();

        // Application fees (Sprint 11): school income, but not on any student's fee account,
        // so a line of their own and not part of the total above.
        $applications = AdmissionApplication::query()->whereNotNull('fee_paid_at')
            ->whereBetween('fee_paid_at', [$start->startOfDay(), $end->endOfDay()])
            ->when($methodEnum !== null, fn ($q) => $q->where('fee_method', $methodEnum?->value))
            ->when($class !== null, fn ($q) => $q->whereHas('intake', fn ($q) => $q->where('school_class_id', $class?->id)))
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(fee), 0) AS total')->toBase()->first();

        return [
            'from' => $start, 'to' => $end, 'method' => $methodEnum, 'class' => $class,
            'applications' => ['count' => (int) ($applications->n ?? 0), 'total' => Money::pesewas((int) ($applications->total ?? 0))],
            'total' => Money::pesewas((int) ($row->total ?? 0)), 'count' => (int) ($row->n ?? 0),
            'byMethod' => $byMethod, 'byDay' => $byDay, 'byClass' => $byClass, 'byRecorder' => $byRecorder,
            'charges' => Money::pesewas($charges),
            'reversed' => ['count' => (int) ($reversed->n ?? 0), 'total' => Money::pesewas((int) ($reversed->total ?? 0))],
        ];
    }

    /**
     * The payments themselves (for the list and the export), newest first.
     *
     * @return Builder<Payment>
     */
    public function payments(string $from, string $to, ?string $method = null, ?int $classId = null): Builder
    {
        [$start, $end] = self::period($from, $to);
        $methodEnum = $method === null || $method === '' ? null : PaymentMethod::tryFrom($method);

        return $this->query($start, $end, $methodEnum, $classId === null ? null : SchoolClass::find($classId))
            ->with(['student.currentEnrolment.stream.schoolClass', 'recorder'])
            ->orderByDesc('paid_on')->orderByDesc('payments.id');
    }

    public function table(string $from, string $to, ?string $method = null, ?int $classId = null): ReportTable
    {
        $data = $this->handle($from, $to, $method, $classId);
        $filters = array_values(array_filter([
            "{$data['from']->format('j M Y')} to {$data['to']->format('j M Y')}",
            $data['method']?->label(),
            $data['class']?->name,
        ]));

        $report = (new ReportTable('Collections', $filters))
            ->section('By method', ['Method', 'Payments', 'Amount (GH₵)'],
                array_map(fn ($r) => [$r['method']->label(), $r['count'], $r['total']->plain()], $data['byMethod']),
                ['Total', $data['count'], $data['total']->plain()], [1, 2])
            ->section('By day', ['Date', 'Payments', 'Amount (GH₵)'],
                array_map(fn ($r) => [$r['date']->format('D j M Y'), $r['count'], $r['total']->plain()], $data['byDay']),
                ['Total', $data['count'], $data['total']->plain()], [1, 2])
            ->section('By class', ['Class', 'Payments', 'Amount (GH₵)'],
                array_map(fn ($r) => [$r['class'], $r['count'], $r['total']->plain()], $data['byClass']),
                ['Total', $data['count'], $data['total']->plain()], [1, 2])
            ->section('Cash-up by recorder', ['Recorded by', 'Method', 'Payments', 'Amount (GH₵)'],
                array_map(fn ($r) => [$r['recorder'], $r['method']->label(), $r['count'], $r['total']->plain()], $data['byRecorder']),
                ['Total', '', $data['count'], $data['total']->plain()], [2, 3])
            ->section('Application fees (not on any student\'s account)', ['', 'Applications', 'Amount (GH₵)'],
                [['Application fees', $data['applications']['count'], $data['applications']['total']->plain()]], null, [1, 2]);

        $rows = [];
        foreach ($this->payments($from, $to, $method, $classId)->limit(5000)->get() as $payment) {
            $rows[] = [
                $payment->receipt_number, $payment->paid_on->format('j M Y'), $payment->student->full_name,
                $payment->student->currentEnrolment?->stream->full_name ?? '', $payment->method->label(),
                (string) $payment->reference, $payment->recorder->name ?? 'Paystack', $payment->amount->plain(),
            ];
        }
        $report->section('Payments', ['Receipt', 'Date', 'Student', 'Class', 'Method', 'Reference', 'Recorded by', 'Amount (GH₵)'], $rows,
            ['', '', '', '', '', '', 'Total', $data['total']->plain()], [7]);

        if ($data['charges']->isPositive() || $data['reversed']['count'] > 0) {
            $report->section('Notes', ['Item', 'Amount (GH₵)'], [
                ['Paystack charges paid by parents (not school income)', $data['charges']->plain()],
                ["Payments reversed in this period ({$data['reversed']['count']}), not counted above", $data['reversed']['total']->plain()],
            ], null, [1]);
        }

        return $report;
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public static function period(string $from, string $to): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $from) ?: null;
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $to) ?: null;
        if ($start === null || $end === null) {
            throw ValidationException::withMessages(['from' => 'Choose the first and last dates.']);
        }
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['to' => 'The last date is before the first.']);
        }
        if ($start->diffInDays($end) > self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'Choose a period of at most about a year.']);
        }

        return [$start, $end];
    }

    /**
     * @return Builder<Payment>
     */
    private function query(CarbonImmutable $start, CarbonImmutable $end, ?PaymentMethod $method, ?SchoolClass $class): Builder
    {
        return Payment::query()
            ->whereBetween('payments.paid_on', [$start->toDateString(), $end->toDateString()])
            ->whereNull('payments.reversed_at')
            ->when($method !== null, fn ($q) => $q->where('payments.method', $method?->value))
            ->when($class !== null, fn ($q) => $q->whereIn('payments.student_id', Enrolment::current()
                ->whereHas('stream', fn ($s) => $s->where('school_class_id', $class?->id))->select('student_id')));
    }
}
