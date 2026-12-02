<?php

namespace App\Actions\Hr;

use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * A school's leave types (Sprint 14, step 3; Obed's choice C), set by staff who manage HR. A
 * type in use is switched off rather than deleted, so past leave keeps its name.
 */
class SaveLeaveType
{
    /**
     * The usual types under Ghana's Labour Act, 2003 (Act 651), as a starting point; the school
     * changes any of them. Annual leave: at least 15 working days; maternity: 12 weeks.
     *
     * @var list<array{name: string, days_per_year: int|null, counts: string, for: string, paid: bool, carry_over_max: int}>
     */
    public const DEFAULTS = [
        ['name' => 'Annual leave', 'days_per_year' => 15, 'counts' => 'working', 'for' => 'all', 'paid' => true, 'carry_over_max' => 0],
        ['name' => 'Sick leave', 'days_per_year' => null, 'counts' => 'working', 'for' => 'all', 'paid' => true, 'carry_over_max' => 0],
        ['name' => 'Maternity leave', 'days_per_year' => 84, 'counts' => 'calendar', 'for' => 'female', 'paid' => true, 'carry_over_max' => 0],
        ['name' => 'Paternity leave', 'days_per_year' => 5, 'counts' => 'working', 'for' => 'male', 'paid' => true, 'carry_over_max' => 0],
        ['name' => 'Compassionate leave', 'days_per_year' => 3, 'counts' => 'working', 'for' => 'all', 'paid' => true, 'carry_over_max' => 0],
        ['name' => 'Study leave', 'days_per_year' => null, 'counts' => 'working', 'for' => 'all', 'paid' => false, 'carry_over_max' => 0],
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $by, array $data, ?LeaveType $type = null): LeaveType
    {
        SaveStaffFile::authorize($by);
        $name = trim((string) ($data['name'] ?? ''));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 60) {
            throw ValidationException::withMessages(['name' => 'Give the leave a name of up to 60 characters.']);
        }
        if (LeaveType::where('name', $name)->when($type !== null, fn ($q) => $q->whereKeyNot($type?->id))->exists()) {
            throw ValidationException::withMessages(['name' => 'There is already leave with that name.']);
        }
        $days = trim((string) ($data['days_per_year'] ?? ''));
        if ($days !== '' && (! ctype_digit($days) || (int) $days < 1 || (int) $days > 366)) {
            throw ValidationException::withMessages(['days_per_year' => 'Enter a number of days from 1 to 366, or leave it empty for no limit.']);
        }
        $counts = (string) ($data['counts'] ?? LeaveType::WORKING);
        if (! in_array($counts, [LeaveType::WORKING, LeaveType::CALENDAR], true)) {
            throw ValidationException::withMessages(['counts' => 'Choose working days or calendar days.']);
        }
        $for = (string) ($data['for'] ?? 'all');
        if (! in_array($for, ['all', 'female', 'male'], true)) {
            throw ValidationException::withMessages(['for' => 'Choose who can take it.']);
        }
        $carry = (int) ($data['carry_over_max'] ?? 0);
        if ($carry < 0 || $carry > 30 || ($days === '' && $carry > 0)) {
            throw ValidationException::withMessages(['carry_over_max' => 'Carry over 0 to 30 days, and only for leave with a number of days.']);
        }

        $type ??= new LeaveType(['sequence' => (int) LeaveType::max('sequence') + 1]);
        $type->fill([
            'name' => $name, 'days_per_year' => $days === '' ? null : (int) $days, 'counts' => $counts, 'for' => $for,
            'paid' => (bool) ($data['paid'] ?? true), 'carry_over_max' => $carry, 'active' => (bool) ($data['active'] ?? true),
        ])->save();

        return $type;
    }

    /**
     * Adds the usual types to a school that has none yet.
     */
    public function setUpDefaults(User $by): int
    {
        SaveStaffFile::authorize($by);
        if (LeaveType::exists()) {
            return 0;
        }
        foreach (self::DEFAULTS as $i => $type) {
            LeaveType::create([...$type, 'sequence' => $i + 1]);
        }

        return count(self::DEFAULTS);
    }
}
