<?php

namespace App\Enums;

/**
 * Why an SMS was sent. Absence and payment notices are chosen by each school (stored in its
 * settings as "sms_events"; in-app notices always go). Parent-app codes always go by SMS, and so
 * does the follow-up to a teacher's urgent chat message (the teacher chose it), and pickup
 * confirmation codes and PINs (safety).
 */
enum SmsEvent: string
{
    case Absence = 'absence';
    case Payment = 'payment';
    case Otp = 'otp';
    case UrgentChat = 'urgent_chat';
    case PickupCode = 'pickup_code';
    case Collected = 'collected';
    case FeeReminder = 'fee_reminder';
    case FeeDue = 'fee_due';
    case AdmissionUpdate = 'admission_update';
    case MeetingReminder = 'meeting_reminder';
    case Bus = 'bus';

    public function label(): string
    {
        return match ($this) {
            self::Absence => 'A child is marked absent',
            self::Payment => 'A payment is received',
            self::Otp => 'Parent app code',
            self::UrgentChat => 'An urgent message from a teacher is unread',
            self::PickupCode => 'Pickup confirmation codes and PINs',
            self::Collected => 'A child is collected at the gate',
            self::FeeReminder => 'Fee reminder sent by the bursar',
            self::FeeDue => 'A fee instalment is due soon or missed',
            self::AdmissionUpdate => 'An applicant is invited or offered a place',
            self::MeetingReminder => 'A PTA meeting reminder, the evening before',
            self::Bus => 'A child gets on or off the school bus',
        };
    }

    /**
     * The notices a school may turn on or off (School profile → SMS).
     *
     * @return list<self>
     */
    public static function optional(): array
    {
        return [self::Absence, self::Payment, self::Collected, self::FeeDue, self::AdmissionUpdate, self::MeetingReminder, self::Bus];
    }

    public static function tryOptional(string $value): ?self
    {
        $event = self::tryFrom($value);

        return in_array($event, self::optional(), true) ? $event : null;
    }
}
