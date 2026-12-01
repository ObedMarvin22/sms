<?php

namespace App\Actions\Reports;

use App\Enums\GuardianAccess;
use App\Enums\Residence;
use App\Enums\SchoolLevel;
use App\Models\Bill;
use App\Models\BillInstalment;
use App\Models\GuardianStudent;
use App\Models\LedgerEntry;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Support\Money\Money;
use App\Support\Reports\ReportTable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Who owes the school (Sprint 9, Obed's choice). For each student with a balance above zero:
 *
 * - "this term": what is still owed of this term's bill (payments clear the oldest debt first,
 *   so what remains is counted against the newest charges first);
 * - "earlier terms": the rest, carried from before;
 * - "overdue": where this term's bill has an instalment plan, the instalments already due that
 *   payments have not covered, plus any earlier-term arrears; without a plan, the earlier-term
 *   arrears only.
 *
 * Balances come from the ledger (one grouped query), so the totals match the fee accounts.
 */
class DebtorsReport
{
    /**
     * @param  array{class_id?: int|null, level?: string|null, residence?: string|null, min?: int|null, overdue_only?: bool}  $filters  min in pesewas
     * @return array{
     *     rows: list<array{student: Student, class: string, guardian: string|null, phone: string|null, owing: Money, this_term: Money, earlier: Money, overdue: Money}>,
     *     owing: Money, earlier: Money, overdue: Money, count: int, term: Term|null
     * }
     */
    public function handle(array $filters = []): array
    {
        $term = Term::current()->first();
        $today = today()->toImmutable();

        $balances = LedgerEntry::query()->groupBy('student_id')->havingRaw('SUM(amount) > 0')
            ->selectRaw('student_id, SUM(amount) AS balance')->pluck('balance', 'student_id')
            ->map(fn ($v) => (int) $v);
        if ($balances->isEmpty()) {
            return ['rows' => [], 'owing' => Money::zero(), 'earlier' => Money::zero(), 'overdue' => Money::zero(), 'count' => 0, 'term' => $term];
        }

        $residence = Residence::tryFrom((string) ($filters['residence'] ?? ''));
        $students = Student::with('currentEnrolment.stream.schoolClass')->whereIn('id', $balances->keys())
            ->when($residence !== null, fn ($q) => $q->where('residence', $residence?->value))
            ->get();

        $classId = $filters['class_id'] ?? null;
        $level = ($filters['level'] ?? '') === '' ? null : SchoolLevel::tryFrom((string) $filters['level']);
        $students = $students->filter(function (Student $s) use ($classId, $level): bool {
            $class = $s->currentEnrolment?->stream->schoolClass;

            return ($classId === null || $class?->id === $classId) && ($level === null || $class?->level === $level);
        });

        $ids = array_values(array_map(intval(...), $students->modelKeys()));
        $bills = $term === null ? new EloquentCollection : Bill::where('term_id', $term->id)->whereIn('student_id', $ids)->get()->keyBy('student_id');
        $dueByBill = $bills->isEmpty() ? collect() : BillInstalment::whereIn('bill_id', $bills->modelKeys())->where('due_on', '<=', $today->toDateString())
            ->groupBy('bill_id')->select('bill_id', DB::raw('SUM(amount) AS due'))->pluck('due', 'bill_id')->map(fn ($v) => (int) $v);
        $plans = $bills->isEmpty() ? collect() : BillInstalment::whereIn('bill_id', $bills->modelKeys())->groupBy('bill_id')->havingRaw('COUNT(*) > 1')->pluck('bill_id')->flip(); // a single instalment is not a plan

        $contacts = $this->contacts($ids);

        $rows = [];
        foreach ($students as $student) {
            $owing = $balances[$student->id];
            $bill = $bills->get($student->id);
            $thisTerm = $bill === null ? 0 : min($owing, max(0, $bill->net->pesewas));
            $earlier = $owing - $thisTerm;

            $overdue = $earlier;
            if ($bill !== null && $plans->has($bill->id)) {
                $paidTowardsTerm = max(0, $bill->net->pesewas) - $thisTerm;
                $dueNow = (int) ($dueByBill[$bill->id] ?? 0); // a SUM from the database
                $overdue += max(0, $dueNow - $paidTowardsTerm);
            }

            if (($filters['min'] ?? null) !== null && $owing < (int) $filters['min']) {
                continue;
            }
            if (($filters['overdue_only'] ?? false) && $overdue <= 0) {
                continue;
            }

            $contact = $contacts[$student->id] ?? null;
            $rows[] = [
                'student' => $student,
                'class' => $student->currentEnrolment?->stream->full_name ?? 'Not in a class now',
                'guardian' => $contact['name'] ?? null,
                'phone' => $contact['phone'] ?? null,
                'owing' => Money::pesewas($owing),
                'this_term' => Money::pesewas($thisTerm),
                'earlier' => Money::pesewas($earlier),
                'overdue' => Money::pesewas($overdue),
            ];
        }

        usort($rows, fn (array $a, array $b) => $b['owing']->pesewas <=> $a['owing']->pesewas ?: strcmp($a['student']->full_name, $b['student']->full_name));

        return [
            'rows' => $rows,
            'owing' => Money::sum(array_column($rows, 'owing')),
            'earlier' => Money::sum(array_column($rows, 'earlier')),
            'overdue' => Money::sum(array_column($rows, 'overdue')),
            'count' => count($rows),
            'term' => $term,
        ];
    }

    /**
     * @param  array{class_id?: int|null, level?: string|null, residence?: string|null, min?: int|null, overdue_only?: bool}  $filters
     */
    public function table(array $filters = []): ReportTable
    {
        $data = $this->handle($filters);
        $labels = array_values(array_filter([
            $data['term']?->name,
            isset($filters['class_id']) ? SchoolClass::find($filters['class_id'])?->name : null,
            ($filters['level'] ?? '') !== '' && $filters['level'] !== null ? SchoolLevel::tryFrom((string) $filters['level'])?->label() : null,
            ($filters['residence'] ?? '') !== '' && $filters['residence'] !== null ? Residence::tryFrom((string) $filters['residence'])?->label() : null,
            ($filters['overdue_only'] ?? false) ? 'Overdue only' : null,
            ($filters['min'] ?? null) ? 'Owing at least '.Money::pesewas((int) $filters['min'])->format() : null,
            'As at '.today()->format('j M Y'),
        ]));

        return (new ReportTable('Debtors', $labels))->section('Debtors', ['Student', 'Admission no.', 'Class', 'Guardian', 'Phone', 'This term', 'Earlier terms', 'Overdue', 'Owing (GH₵)'],
            array_map(fn (array $r) => [
                $r['student']->full_name, $r['student']->admission_number, $r['class'], (string) $r['guardian'], (string) $r['phone'],
                $r['this_term']->plain(), $r['earlier']->plain(), $r['overdue']->plain(), $r['owing']->plain(),
            ], $data['rows']),
            ["{$data['count']} students", '', '', '', '', Money::pesewas($data['owing']->pesewas - $data['earlier']->pesewas)->plain(), $data['earlier']->plain(), $data['overdue']->plain(), $data['owing']->plain()],
            [5, 6, 7, 8]);
    }

    /**
     * The contact for each student: the primary guardian, else the first with full access.
     *
     * @param  list<int>  $studentIds
     * @return array<int, array{name: string, phone: string}>
     */
    private function contacts(array $studentIds): array
    {
        $contacts = [];
        $links = GuardianStudent::with('guardian')->whereIn('student_id', $studentIds)->where('access_level', '!=', GuardianAccess::None->value)
            ->orderByDesc('is_primary')->orderBy('id')->get();
        foreach ($links as $link) {
            $contacts[$link->student_id] ??= ['name' => $link->guardian->name, 'phone' => $link->guardian->phone];
        }

        return $contacts;
    }
}
