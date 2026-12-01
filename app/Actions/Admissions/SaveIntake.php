<?php

namespace App\Actions\Admissions;

use App\Actions\Fees\FeeRules;
use App\Actions\Students\Enrolments;
use App\Enums\PermissionKey;
use App\Models\AdmissionIntake;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Opening a class for applications (online admissions, step 1), changing it, and closing it
 * early or opening it again. Staff with admissions.manage may. Changes are logged.
 */
class SaveIntake
{
    public const MAX_DOCUMENTS = 6;

    /**
     * @param  array{school_class_id?: int|string, entry_year?: string, opens_on?: string, closes_on?: string, places?: int|string|null, fee?: string, documents?: list<string>|string, note?: string|null}  $data
     */
    public function handle(User $by, array $data, ?AdmissionIntake $intake = null): AdmissionIntake
    {
        self::authorize($by);

        $class = SchoolClass::find((int) ($data['school_class_id'] ?? 0)) ?? throw ValidationException::withMessages(['school_class_id' => 'Choose a class.']);
        $year = trim((string) ($data['entry_year'] ?? ''));
        if (preg_match('/^(\d{4})\/(\d{4})$/', $year, $m) !== 1 || (int) $m[2] !== (int) $m[1] + 1) {
            throw ValidationException::withMessages(['entry_year' => 'Enter the entry year like 2027/2028.']);
        }
        $duplicate = AdmissionIntake::where(['school_class_id' => $class->id, 'entry_year' => $year])
            ->when($intake !== null, fn ($q) => $q->whereKeyNot($intake?->id))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['school_class_id' => "{$class->name} already takes applications for {$year}."]);
        }

        $opens = Enrolments::date((string) ($data['opens_on'] ?? '') ?: 'missing', 'opens_on');
        $closes = Enrolments::date((string) ($data['closes_on'] ?? '') ?: 'missing', 'closes_on');
        if ($closes->lt($opens)) {
            throw ValidationException::withMessages(['closes_on' => 'The closing date cannot be before the opening date.']);
        }
        if ($opens->diffInDays($closes) > 366) {
            throw ValidationException::withMessages(['closes_on' => 'Keep applications open for a year at most.']);
        }

        $places = trim((string) ($data['places'] ?? ''));
        if ($places !== '' && (preg_match('/^\d{1,4}$/', $places) !== 1 || (int) $places < 1 || (int) $places > 2000)) {
            throw ValidationException::withMessages(['places' => 'Enter how many places, from 1 to 2000, or leave it empty for no limit.']);
        }

        $feeText = trim((string) ($data['fee'] ?? ''));
        // Empty or 0 means no application fee.
        $fee = in_array($feeText, ['', '0', '0.00'], true) ? Money::zero() : FeeRules::amount($feeText, 'fee');

        $documents = $this->documents($data['documents'] ?? []);
        $note = trim((string) ($data['note'] ?? ''));
        if (mb_strlen($note) > 1000) {
            throw ValidationException::withMessages(['note' => 'Keep the note under 1,000 characters.']);
        }

        $intake ??= new AdmissionIntake(['created_by' => $by->id]);
        $intake->fill([
            'school_class_id' => $class->id, 'entry_year' => $year, 'opens_on' => $opens, 'closes_on' => $closes,
            'places' => $places === '' ? null : (int) $places, 'fee' => $fee, 'documents' => $documents,
            'note' => $note === '' ? null : $note,
        ])->save();

        return $intake;
    }

    /**
     * Stops taking applications before the closing date, or (null) takes them again.
     */
    public function close(User $by, AdmissionIntake $intake, bool $closed = true): void
    {
        self::authorize($by);
        $intake->forceFill(['closed_at' => $closed ? now() : null])->save();
    }

    /**
     * @param  mixed  $documents  a list, or one per line
     * @return list<string>
     */
    private function documents(mixed $documents): array
    {
        $list = is_array($documents) ? $documents : preg_split('/\R/', (string) $documents);
        $clean = [];
        foreach ($list ?: [] as $item) {
            $item = trim((string) $item);
            if ($item === '') {
                continue;
            }
            if (mb_strlen($item) > 60) {
                throw ValidationException::withMessages(['documents' => 'Keep each document name under 60 characters.']);
            }
            if (! in_array(mb_strtolower($item), array_map(mb_strtolower(...), $clean), true)) {
                $clean[] = $item;
            }
        }
        if (count($clean) > self::MAX_DOCUMENTS) {
            throw ValidationException::withMessages(['documents' => 'Ask for at most '.self::MAX_DOCUMENTS.' documents.']);
        }

        return $clean;
    }

    public static function authorize(User $user): void
    {
        if (! $user->can(PermissionKey::AdmissionsManage->value)) {
            throw new AuthorizationException('Only staff who manage admissions can do this.');
        }
    }
}
