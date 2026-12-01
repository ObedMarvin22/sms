<?php

namespace App\Actions\Fees;

use App\Actions\Sms\QueueSms;
use App\Actions\Sms\SmsSettings;
use App\Enums\GuardianAccess;
use App\Enums\SmsEvent;
use App\Models\Bill;
use App\Models\BillInstalment;
use App\Models\GuardianStudent;
use App\Models\LedgerEntry;
use App\Models\Term;
use App\Notifications\FeeDue;
use App\Support\Fees\InstalmentSchedule;
use App\Support\Money\Money;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;

/**
 * The daily due-date reminders (Parent app 2, step 3), for this term's bills on an instalment
 * plan (two or more instalments, as the debtors report counts a plan):
 *
 * - "due soon": an instalment due in the next DAYS_BEFORE days that is not yet paid;
 * - "overdue": an instalment whose day has passed (up to CATCH_UP_DAYS ago) and is still unpaid.
 *
 * Each reminder is dealt with once per instalment (stamped, even when nothing was owed), so a
 * day of cron missed is caught up next time. Families reminded in the last three days (by this or
 * by the bursar) are skipped and tried again tomorrow. Notices go in-app and by push to guardians
 * with full access; one SMS to the main contact only if the school turned on that SMS.
 */
class SendDueReminders
{
    public const DAYS_BEFORE = 3;

    public const CATCH_UP_DAYS = 14;

    public function __construct(private CurrentSchool $currentSchool, private QueueSms $queueSms) {}

    /**
     * @return int families reminded
     */
    public function handle(): int
    {
        $term = Term::current()->first();
        if ($term === null) {
            return 0;
        }
        $today = CarbonImmutable::today();

        $candidates = BillInstalment::query()
            ->whereHas('bill', fn ($q) => $q->where('term_id', $term->id))
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereNull('due_reminded_at')->whereBetween('due_on', [$today->toDateString(), $today->addDays(self::DAYS_BEFORE)->toDateString()]))
                ->orWhere(fn ($q) => $q->whereNull('overdue_reminded_at')->whereBetween('due_on', [$today->subDays(self::CATCH_UP_DAYS)->toDateString(), $today->subDay()->toDateString()])))
            ->pluck('bill_id')->unique();
        if ($candidates->isEmpty()) {
            return 0;
        }

        $bills = Bill::with(['instalments', 'student'])->whereKey($candidates)->get()
            ->filter(fn (Bill $bill) => $bill->instalments->count() > 1); // one instalment is not a plan
        $balances = LedgerEntry::whereIn('student_id', $bills->pluck('student_id'))->groupBy('student_id')
            ->selectRaw('student_id, SUM(amount) AS balance')->pluck('balance', 'student_id');

        $reminded = 0;
        foreach ($bills as $bill) {
            $reminded += $this->remind($bill, (int) ($balances[$bill->student_id] ?? 0), $today) ? 1 : 0;
        }

        return $reminded;
    }

    private function remind(Bill $bill, int $owing, CarbonImmutable $today): bool
    {
        // The instalments to deal with today, the most urgent (the latest overdue) first.
        $due = [];
        foreach (InstalmentSchedule::for($bill, $owing) as $row) {
            $instalment = $row['instalment'];
            $overdue = $instalment->due_on->lt($today) && $instalment->due_on->gte($today->subDays(self::CATCH_UP_DAYS)) && $instalment->overdue_reminded_at === null;
            $soon = ! $instalment->due_on->lt($today) && $instalment->due_on->lte($today->addDays(self::DAYS_BEFORE)) && $instalment->due_reminded_at === null;
            if ($overdue || $soon) {
                $due[] = [...$row, 'overdue' => $overdue];
            }
        }
        if ($due === []) {
            return false;
        }

        $unpaid = array_values(array_filter($due, fn ($row) => $row['unpaid'] > 0));
        $links = GuardianStudent::with('guardian')->where('student_id', $bill->student_id)->where('access_level', GuardianAccess::Full->value)
            ->orderByDesc('is_primary')->orderBy('id')->get();

        if ($unpaid !== [] && $links->isNotEmpty()) {
            if (SendFeeReminders::remindedRecently($bill->student_id)) {
                return false; // tried again tomorrow; nothing is stamped
            }

            // An overdue instalment matters more than one coming up; among those, the latest.
            usort($unpaid, fn ($a, $b) => [$b['overdue'], $b['instalment']->due_on] <=> [$a['overdue'], $a['instalment']->due_on]);
            $pick = $unpaid[0];
            $notice = new FeeDue($bill->student, Money::pesewas($pick['upToDate']), $pick['instalment']->due_on, $pick['overdue']);
            foreach ($links as $link) {
                $link->guardian->notify($notice);
            }

            $school = $this->currentSchool->require();
            if (SmsSettings::enabled($school, SmsEvent::FeeDue)) {
                $this->queueSms->handle($links->first()->guardian->phone, "{$school->name}: {$notice->message()}", SmsEvent::FeeDue);
            }
        }

        // Dealt with, whether a reminder went or it was already paid (or no one could be told).
        foreach ($due as $row) {
            $row['instalment']->forceFill([$row['overdue'] ? 'overdue_reminded_at' : 'due_reminded_at' => now()])->save();
        }

        return $unpaid !== [] && $links->isNotEmpty();
    }
}
