<?php

namespace App\Actions\Meetings;

use App\Actions\Sms\QueueSms;
use App\Actions\Sms\SmsSettings;
use App\Enums\GuardianAccess;
use App\Enums\SmsEvent;
use App\Models\Enrolment;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Notifications\PtaMeetingNotice;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * PTA meeting notices (Sprint 12, step 5; Obed's choice D), run by the scheduler every 15
 * minutes. Each goes once, stamped:
 *
 * - booking open: to every family with a child at the meeting, while booking is open;
 * - the evening before (from 18:00 until 09:00 on the day): each parent's times; also by SMS
 *   if the school turned that on;
 * - an hour before a parent's first time (not after it has started): their times again.
 *
 * Walk-ins have no parent account, so they get nothing.
 */
class SendMeetingNotices
{
    public const EVENING_AT = '18:00';

    public const EVENING_UNTIL = '09:00';

    public const HOUR_BEFORE = 60;

    public function __construct(private CurrentSchool $currentSchool, private QueueSms $queueSms) {}

    /**
     * @return int notices sent
     */
    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $sent = 0;
        foreach (PtaMeeting::whereDate('meets_on', '>=', $now->toDateString())->get() as $meeting) {
            $sent += $this->bookingOpen($meeting, $now) + $this->evening($meeting, $now) + $this->hourBefore($meeting, $now);
        }

        return $sent;
    }

    private function bookingOpen(PtaMeeting $meeting, CarbonImmutable $now): int
    {
        if ($meeting->open_notified_at !== null || ! $meeting->bookingIsOpen($now)) {
            return 0;
        }
        $meeting->forceFill(['open_notified_at' => $now])->save(); // first: a failure never sends twice
        $guardians = $this->families($meeting);
        $notice = new PtaMeetingNotice($meeting, PtaMeetingNotice::OPEN);
        foreach ($guardians as $guardian) {
            $guardian->notify($notice);
        }

        return $guardians->count();
    }

    private function evening(PtaMeeting $meeting, CarbonImmutable $now): int
    {
        $from = CarbonImmutable::parse($meeting->meets_on->subDay()->toDateString().' '.self::EVENING_AT);
        $until = CarbonImmutable::parse($meeting->meets_on->toDateString().' '.self::EVENING_UNTIL);
        if ($meeting->evening_reminded_at !== null || $now->lt($from) || $now->gte($until)) {
            return 0;
        }
        $meeting->forceFill(['evening_reminded_at' => $now])->save();

        $school = $this->currentSchool->require();
        $sms = SmsSettings::enabled($school, SmsEvent::MeetingReminder);
        $sent = 0;
        foreach ($this->bookingsByGuardian($meeting) as $bookings) {
            $guardian = $bookings->first()->guardian;
            $notice = new PtaMeetingNotice($meeting, PtaMeetingNotice::EVENING, self::times($bookings));
            $guardian->notify($notice);
            if ($sms) {
                $this->queueSms->handle($guardian->phone, "{$school->name}: {$notice->message()}", SmsEvent::MeetingReminder);
            }
            $sent++;
        }

        return $sent;
    }

    private function hourBefore(PtaMeeting $meeting, CarbonImmutable $now): int
    {
        if (! $meeting->meets_on->isSameDay($now)) {
            return 0;
        }
        $sent = 0;
        foreach ($this->bookingsByGuardian($meeting) as $bookings) {
            $first = CarbonImmutable::parse($meeting->meets_on->toDateString().' '.$bookings->first()->starts_at);
            if ($bookings->first()->reminded_at !== null || $now->lt($first->subMinutes(self::HOUR_BEFORE)) || $now->gte($first)) {
                continue;
            }
            PtaBooking::whereKey($bookings->pluck('id'))->update(['reminded_at' => $now]);
            $bookings->first()->guardian->notify(new PtaMeetingNotice($meeting, PtaMeetingNotice::HOUR, self::times($bookings)));
            $sent++;
        }

        return $sent;
    }

    /**
     * Each parent's bookings at the meeting, earliest first.
     *
     * @return Collection<int, Collection<int, PtaBooking>>
     */
    private function bookingsByGuardian(PtaMeeting $meeting): Collection
    {
        return PtaBooking::with(['guardian', 'staff', 'student'])->where('pta_meeting_id', $meeting->id)->whereNotNull('guardian_id')
            ->orderBy('starts_at')->get()->toBase()->groupBy('guardian_id')
            ->filter(fn (Collection $list) => $list->first()->guardian !== null);
    }

    /**
     * @param  Collection<int, PtaBooking>  $bookings
     * @return list<string>
     */
    public static function times(Collection $bookings): array
    {
        return array_values($bookings->map(fn (PtaBooking $b) => substr($b->starts_at, 0, 5)." with {$b->staff->full_name} ({$b->student->first_name})")->all());
    }

    /**
     * Guardians who see, in the app, a child in one of the meeting's classes.
     *
     * @return Collection<int, Guardian>
     */
    private function families(PtaMeeting $meeting): Collection
    {
        $children = Enrolment::where('is_current', true)->whereIn('stream_id', MeetingRules::streams($meeting)->pluck('id'))->select('student_id');

        return GuardianStudent::with('guardian')->where('access_level', '!=', GuardianAccess::None->value)->whereIn('student_id', $children)->get()
            ->toBase()->pluck('guardian')->filter()->unique('id')->values();
    }
}
