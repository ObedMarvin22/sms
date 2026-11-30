<?php

namespace App\Actions\Pickup;

use App\Actions\Sms\QueueSms;
use App\Enums\RoleKey;
use App\Enums\SmsEvent;
use App\Models\ClassTeacherAssignment;
use App\Models\Enrolment;
use App\Models\Guardian;
use App\Models\OneTimePickup;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use App\Notifications\SubstituteRegistered;
use App\Support\Files\PrivateFile;
use App\Support\Phone;
use App\Support\Settings\SchoolSettings;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * A one-time substitute (SPEC section 11): a guardian with full access names someone to collect
 * some of their children on one day: today before the school's cut-off (default 13:00), or a
 * later day within two weeks. The substitute gets a one-time 6-digit code by SMS, valid on that
 * day only. The children's class teachers and the gate staff are alerted at once (push), and
 * the handover screen highlights it. cancel() withdraws it before it is used.
 */
class RegisterSubstitute
{
    public const DEFAULT_CUTOFF = '13:00';

    public const MAX_DAYS_AHEAD = 14;

    public function __construct(private CurrentSchool $currentSchool, private QueueSms $queueSms) {}

    /**
     * @param  array{name?: string, phone?: string, relationship?: string, student_ids?: list<int|string>, pickup_on?: string|null}  $data
     */
    public function handle(Guardian $guardian, array $data, ?UploadedFile $photo = null): OneTimePickup
    {
        $school = $this->currentSchool->require();
        $childIds = array_values(array_unique(array_map(intval(...), $data['student_ids'] ?? [])));
        if ($childIds === []) {
            throw ValidationException::withMessages(['student_ids' => 'Choose which children they will collect.']);
        }
        if (array_diff($childIds, PickupRules::managedChildIds($guardian)) !== []) {
            throw new AuthorizationException('You can only name a substitute for children you have full access to.');
        }

        $name = trim((string) ($data['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            throw ValidationException::withMessages(['name' => 'Give the person\'s full name.']);
        }
        $phone = Phone::normalise($data['phone'] ?? null)
            ?? throw ValidationException::withMessages(['phone' => 'Give a Ghana phone number. Their one-time code is sent to it.']);
        if (SetPickupRestriction::isRestricted($phone, $childIds)) {
            // Restrictions are never shown to parents, so the message does not say why.
            throw ValidationException::withMessages(['phone' => 'This person cannot be added. Please contact the school office.']);
        }
        $relationship = trim((string) ($data['relationship'] ?? ''));
        if (mb_strlen($relationship) < 2 || mb_strlen($relationship) > 60) {
            throw ValidationException::withMessages(['relationship' => 'Say who they are, e.g. neighbour, uncle.']);
        }

        $day = $this->day($data['pickup_on'] ?? null, self::cutoff(SchoolSettings::for($school)->all()));
        $stored = $photo === null ? null : PrivateFile::store("pickup/{$school->id}", $photo, 'photo', PrivateFile::IMAGES);
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $substitute = DB::transaction(function () use ($guardian, $name, $phone, $relationship, $stored, $day, $code, $childIds): OneTimePickup {
            $substitute = new OneTimePickup([
                'guardian_id' => $guardian->id, 'name' => $name, 'phone' => $phone, 'relationship' => $relationship,
                'photo_path' => $stored['path'] ?? null, 'photo_mime' => $stored['mime'] ?? null, 'pickup_on' => $day,
            ]);
            $substitute->forceFill(['code_hash' => Hash::make($code)])->save();
            $substitute->students()->attach($childIds);

            return $substitute;
        });

        $children = Student::whereIn('id', $childIds)->orderBy('first_name')->pluck('first_name')->join(', ', ' and ');
        $when = $day->isToday() ? 'today' : 'on '.$day->format('D j M');
        $this->queueSms->handle($phone, "{$school->name}: {$guardian->name} has asked you to collect {$children} {$when}. Your one-time pickup code is {$code}. Bring it and your face to the gate.", SmsEvent::PickupCode);

        $this->alertStaff($substitute, $childIds);

        return $substitute;
    }

    public function cancel(Guardian $guardian, OneTimePickup $substitute): OneTimePickup
    {
        if (! $substitute->students()->whereIn('students.id', PickupRules::managedChildIds($guardian))->exists()) {
            throw new AuthorizationException('Only a parent with full access to the children can cancel this.');
        }
        if ($substitute->used_at !== null) {
            throw ValidationException::withMessages(['substitute' => 'The children have already been collected.']);
        }
        $substitute->forceFill(['cancelled_at' => now()])->save();

        return $substitute;
    }

    /**
     * The school's cut-off time for same-day substitutes, as HH:MM.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function cutoff(array $settings): string
    {
        $value = $settings['pickup_substitute_cutoff'] ?? self::DEFAULT_CUTOFF;

        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : self::DEFAULT_CUTOFF;
    }

    private function day(?string $value, string $cutoff): CarbonImmutable
    {
        $day = $value === null || $value === '' ? today()->toImmutable() : (CarbonImmutable::createFromFormat('!Y-m-d', $value) ?: null);
        if ($day === null) {
            throw ValidationException::withMessages(['pickup_on' => 'Use a date.']);
        }
        if ($day->lt(today())) {
            throw ValidationException::withMessages(['pickup_on' => 'That day has passed.']);
        }
        if ($day->isToday() && now()->format('H:i') >= $cutoff) {
            throw ValidationException::withMessages(['pickup_on' => "For today, substitutes must be named before {$cutoff}. Please call the school office."]);
        }
        if ($day->gt(today()->addDays(self::MAX_DAYS_AHEAD))) {
            throw ValidationException::withMessages(['pickup_on' => 'Name a substitute at most two weeks ahead.']);
        }

        return $day;
    }

    /**
     * Push to the children's class teachers and the gate staff who turned notices on.
     *
     * @param  list<int>  $childIds
     */
    private function alertStaff(OneTimePickup $substitute, array $childIds): void
    {
        $streamIds = Enrolment::current()->whereIn('student_id', $childIds)->pluck('stream_id');
        $teacherUserIds = Staff::whereIn('id', ClassTeacherAssignment::whereIn('stream_id', $streamIds)
            ->whereIn('academic_year_id', Enrolment::current()->whereIn('student_id', $childIds)->select('academic_year_id'))
            ->select('staff_id'))->whereNotNull('user_id')->pluck('user_id');

        $users = User::whereIn('id', $teacherUserIds)->get()
            ->merge(User::role(RoleKey::GateStaff->value)->get())
            ->unique('id')
            ->filter(fn (User $user) => $user->deactivated_at === null && $user->pushSubscriptions()->exists());

        foreach ($users as $user) {
            $user->notify(new SubstituteRegistered($substitute));
        }
    }
}
