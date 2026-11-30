<?php

namespace App\Actions\Boarding;

use App\Enums\Residence;
use App\Models\Bed;
use App\Models\BedAllocation;
use App\Models\Student;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts a boarder in a bed from today (SPEC section 12), or with release(), takes them out of
 * their bed. Only boarders get beds; a bed holds one boarder and a boarder has one bed at a time.
 * A move ends the old allocation and starts the new one, so the history is kept. Logged.
 * Heads and boarding staff (boarding.manage) only.
 */
class AllocateBed
{
    public function handle(User $user, Student $student, Bed $bed): BedAllocation
    {
        $this->authorize($user);
        if ($student->residence !== Residence::Boarding) {
            throw ValidationException::withMessages(['student' => "{$student->first_name} is a day student. Make them a boarder first (Students)."]);
        }

        return DB::transaction(function () use ($user, $student, $bed): BedAllocation {
            Bed::whereKey($bed->id)->lockForUpdate()->firstOrFail();
            $taken = BedAllocation::current()->where('bed_id', $bed->id)->with('student')->first();
            if ($taken !== null && $taken->student_id !== $student->id) {
                throw ValidationException::withMessages(['bed' => "Bed {$bed->label} is taken by {$taken->student->full_name}."]);
            }
            if ($taken !== null) {
                return $taken; // already there
            }

            BedAllocation::current()->where('student_id', $student->id)->get()
                ->each(fn (BedAllocation $old) => $old->update(['ends_on' => today()]));

            return BedAllocation::create([
                'bed_id' => $bed->id, 'student_id' => $student->id, 'starts_on' => today(), 'allocated_by' => $user->id,
            ]);
        });
    }

    public function release(User $user, Student $student): void
    {
        $this->authorize($user);
        BedAllocation::current()->where('student_id', $student->id)->get()
            ->each(fn (BedAllocation $allocation) => $allocation->update(['ends_on' => today()]));
    }

    private function authorize(User $user): void
    {
        if (! BoardingRules::managesBoarding($user)) {
            throw new AuthorizationException('Only boarding staff and heads allocate beds.');
        }
    }
}
