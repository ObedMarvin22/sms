<?php

namespace App\Actions\Admissions;

use App\Actions\Sms\QueueSms;
use App\Enums\SmsEvent;
use App\Models\MessageCreditEntry;
use App\Support\Phone;
use App\Support\Sms\SmsSegments;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Confirms an applying parent's phone (online admissions, step 2, Obed's choice B): a six-digit
 * code by SMS, good for 10 minutes. A confirmed number may send applications for the next hour.
 * Limits stop the form being used to text strangers: one code a minute and five an hour per
 * number, twenty an hour per visitor, and five tries at a code.
 */
class ApplicationCode
{
    public const TTL_MINUTES = 10;

    public const VERIFIED_MINUTES = 60;

    public function __construct(private CurrentSchool $currentSchool, private QueueSms $queueSms) {}

    /**
     * @return string the phone as stored (+233…)
     */
    public function send(string $phone, string $visitor): string
    {
        $school = $this->currentSchool->require();
        $normalised = Phone::normalise($phone) ?? throw ValidationException::withMessages(['phone' => 'Enter a Ghana phone number, like 024 412 3456.']);

        foreach ([
            ["admission-code-wait:{$school->id}:{$normalised}", 1, 60, 'Please wait :seconds seconds before asking for another code.'],
            ["admission-code-hour:{$school->id}:{$normalised}", 5, 3600, 'Too many codes for this number. Try again in an hour.'],
            ["admission-code-visitor:{$school->id}:{$visitor}", 20, 3600, 'Too many codes from this device. Try again in an hour.'],
        ] as [$key, $max, $decay, $message]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages(['phone' => str_replace(':seconds', (string) RateLimiter::availableIn($key), $message)]);
            }
        }

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $text = "Your {$school->name} application code is {$code}. It expires in ".self::TTL_MINUTES.' minutes.';
        if (MessageCreditEntry::balance() < SmsSegments::count($text)) {
            throw ValidationException::withMessages(['phone' => 'The school cannot send codes right now. Please contact the school office.']);
        }

        RateLimiter::hit("admission-code-wait:{$school->id}:{$normalised}", 60);
        RateLimiter::hit("admission-code-hour:{$school->id}:{$normalised}", 3600);
        RateLimiter::hit("admission-code-visitor:{$school->id}:{$visitor}", 3600);
        Cache::put(self::key($school->id, $normalised), ['hash' => hash('sha256', $code), 'tries' => 0], now()->addMinutes(self::TTL_MINUTES));
        $this->queueSms->handle($normalised, $text, SmsEvent::Otp);

        return $normalised;
    }

    public function confirm(string $phone, string $code): void
    {
        $school = $this->currentSchool->require();
        $normalised = Phone::normalise($phone) ?? throw ValidationException::withMessages(['phone' => 'Enter a Ghana phone number, like 024 412 3456.']);
        $key = self::key($school->id, $normalised);
        $sent = Cache::get($key);

        if (! is_array($sent) || ($sent['tries'] ?? 0) >= 5) {
            Cache::forget($key);
            throw ValidationException::withMessages(['code' => 'That code has expired. Ask for a new one.']);
        }
        if (! hash_equals((string) $sent['hash'], hash('sha256', trim($code)))) {
            Cache::put($key, ['hash' => $sent['hash'], 'tries' => $sent['tries'] + 1], now()->addMinutes(self::TTL_MINUTES));
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the SMS and try again.']);
        }

        Cache::forget($key);
        Cache::put(self::verifiedKey($school->id, $normalised), true, now()->addMinutes(self::VERIFIED_MINUTES));
    }

    public static function isVerified(int $schoolId, string $phone): bool
    {
        return Cache::get(self::verifiedKey($schoolId, $phone)) === true;
    }

    private static function key(int $schoolId, string $phone): string
    {
        return "admission-code:{$schoolId}:{$phone}";
    }

    private static function verifiedKey(int $schoolId, string $phone): string
    {
        return "admission-phone-ok:{$schoolId}:{$phone}";
    }
}
