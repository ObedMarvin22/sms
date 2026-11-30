<?php

namespace App\Actions\Boarding;

use App\Enums\StaffStatus;
use App\Models\Bed;
use App\Models\BedAllocation;
use App\Models\Dormitory;
use App\Models\House;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Setting up boarding (SPEC section 12): houses (with house masters or mistresses), the
 * dormitories in each house and the beds in each dormitory. Names are unique where they live.
 * A bed that has never been used can be removed; anything with history stays.
 */
class SetUpHouses
{
    public function saveHouse(string $name, ?string $gender, ?House $house = null): House
    {
        $name = trim($name);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            throw ValidationException::withMessages(['name' => 'Give the house a name of 2 to 60 characters.']);
        }
        if (! in_array($gender, [null, '', 'boys', 'girls'], true)) {
            throw ValidationException::withMessages(['gender' => 'Choose boys, girls or mixed.']);
        }
        if (House::where('name', $name)->when($house !== null, fn ($q) => $q->whereKeyNot($house?->id))->exists()) {
            throw ValidationException::withMessages(['name' => "There is already a house called {$name}."]);
        }

        $values = ['name' => $name, 'gender' => $gender === '' ? null : $gender];
        if ($house === null) {
            return House::create($values);
        }
        $house->update($values);

        return $house;
    }

    /**
     * @param  list<int>  $staffIds
     */
    public function setMasters(House $house, array $staffIds): House
    {
        $staffIds = array_values(array_unique(array_map(intval(...), $staffIds)));
        $active = Staff::whereIn('id', $staffIds)->where('status', StaffStatus::Active)->pluck('id')->all();
        if (count($active) !== count($staffIds)) {
            throw ValidationException::withMessages(['masters' => 'Choose active staff only.']);
        }

        $house->masters()->sync($active);
        activity('boarding')->performedOn($house)->event('masters_set')->withProperties(['staff_ids' => $active])->log('house masters set');

        return $house;
    }

    public function addDormitory(House $house, string $name): Dormitory
    {
        $name = trim($name);
        if (mb_strlen($name) < 1 || mb_strlen($name) > 60) {
            throw ValidationException::withMessages(['dormitory' => 'Give the dormitory a name.']);
        }
        if (Dormitory::where('house_id', $house->id)->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['dormitory' => "{$house->name} already has a dormitory called {$name}."]);
        }

        return Dormitory::create(['house_id' => $house->id, 'name' => $name]);
    }

    /**
     * Adds beds numbered $from to $to (e.g. 1 to 24), skipping numbers already there.
     */
    public function addBeds(Dormitory $dormitory, int $from, int $to): int
    {
        if ($from < 1 || $to < $from || $to - $from >= 200) {
            throw ValidationException::withMessages(['beds' => 'Give the first and last bed numbers, e.g. 1 to 24 (at most 200 at a time).']);
        }

        return DB::transaction(function () use ($dormitory, $from, $to): int {
            $existing = Bed::where('dormitory_id', $dormitory->id)->pluck('label')->all();
            $added = 0;
            foreach (range($from, $to) as $number) {
                if (! in_array((string) $number, $existing, true)) {
                    Bed::create(['dormitory_id' => $dormitory->id, 'label' => (string) $number]);
                    $added++;
                }
            }

            return $added;
        });
    }

    public function removeBed(Bed $bed): void
    {
        if ($bed->currentAllocation()->exists() || BedAllocation::where('bed_id', $bed->id)->exists()) {
            throw ValidationException::withMessages(['beds' => "Bed {$bed->label} has been used, so it is kept for the record."]);
        }
        $bed->delete();
    }
}
