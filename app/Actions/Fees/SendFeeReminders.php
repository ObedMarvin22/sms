<?php

namespace App\Actions\Fees;

use App\Actions\Sms\QueueSms;
use App\Enums\GuardianAccess;
use App\Enums\PermissionKey;
use App\Enums\SmsEvent;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\LedgerEntry;
use App\Models\Notification;
use App\Models\Student;
use App\Models\User;
use App\Notifications\FeeDue;
use App\Notifications\FeeReminder;
use App\Support\Money\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * A bursar reminds families of a balance (from Reports → Debtors): an in-app notice to every
 * guardian with full access, and one SMS to the main contact (the primary guardian, else the
 * first with full access), using the school's SMS credit. Not more than once in three days per
 * child, so a family is not texted twice by mistake. Students with nothing owing are skipped.
 */
class SendFeeReminders
{
    public const MAX = 500;

    public const QUIET_DAYS = 3;

    public function __construct(private CurrentSchool $currentSchool, private QueueSms $queueSms) {}

    /**
     * @param  list<int>  $studentIds
     * @return array{sent: int, skipped: int}
     */
    public function handle(User $user, array $studentIds): array
    {
        if (! $user->can(PermissionKey::FeesManage->value) && ! $user->can(PermissionKey::PaymentsRecord->value)) {
            throw new AuthorizationException('Only finance staff send fee reminders.');
        }
        $studentIds = array_values(array_unique(array_map(intval(...), $studentIds)));
        if ($studentIds === []) {
            throw ValidationException::withMessages(['students' => 'Choose who to remind.']);
        }
        if (count($studentIds) > self::MAX) {
            throw ValidationException::withMessages(['students' => 'Send at most '.self::MAX.' reminders at a time.']);
        }

        $school = $this->currentSchool->require();
        $balances = LedgerEntry::whereIn('student_id', $studentIds)->groupBy('student_id')
            ->selectRaw('student_id, SUM(amount) AS balance')->pluck('balance', 'student_id')->map(fn ($v) => (int) $v);

        $sent = 0;
        $skipped = 0;
        foreach (Student::whereIn('id', $studentIds)->get() as $student) {
            $owing = $balances[$student->id] ?? 0;
            if ($owing <= 0 || self::remindedRecently($student->id)) {
                $skipped++;

                continue;
            }

            $links = GuardianStudent::with('guardian')->where('student_id', $student->id)->where('access_level', GuardianAccess::Full->value)
                ->orderByDesc('is_primary')->orderBy('id')->get();
            if ($links->isEmpty()) {
                $skipped++;

                continue;
            }

            $amount = Money::pesewas($owing)->format();
            foreach ($links as $link) {
                $link->guardian->notify(new FeeReminder($student, $amount));
            }
            $this->queueSms->handle(
                $links->first()->guardian->phone,
                "{$school->name}: {$student->first_name}'s school fees balance is {$amount}. Please pay at the school office or in the parent app. Thank you.",
                SmsEvent::FeeReminder,
            );
            $sent++;
        }

        activity('payments')->causedBy($user)->event('fee_reminders_sent')
            ->withProperties(['sent' => $sent, 'skipped' => $skipped])->log("fee reminders: {$sent} sent, {$skipped} skipped");

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    /**
     * Reminded about this child's fees in the last QUIET_DAYS days, by the bursar or by a
     * due-date reminder (SendDueReminders): the two share one quiet period.
     */
    public static function remindedRecently(int $studentId): bool
    {
        return Notification::whereIn('type', [FeeReminder::class, FeeDue::class])
            ->where('notifiable_type', (new Guardian)->getMorphClass())
            ->where('data->student_id', $studentId)
            ->where('created_at', '>=', now()->subDays(self::QUIET_DAYS))
            ->exists();
    }
}
