<?php

namespace App\Actions\Timetable;

use App\Enums\PeriodKind;
use App\Enums\PermissionKey;
use App\Models\BellPeriod;
use App\Models\BellSchedule;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\Timetable\DefaultBellSchedules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bell schedules (timetable step 1): saving one with its rows, removing one, choosing which
 * schedule a class follows, and setting up the usual two. Staff who manage settings may.
 *
 * A row passed with its id keeps that id, so lessons placed on it stay put. A lesson period
 * that lessons are placed on cannot be removed or turned into a break.
 */
class SaveBellSchedule
{
    public const MAX_ROWS = 16;

    /**
     * @param  array{name?: string, periods?: list<array{id?: int|string|null, kind?: string, label?: string, starts_at?: string, ends_at?: string}>}  $data
     */
    public function handle(User $by, array $data, ?BellSchedule $schedule = null): BellSchedule
    {
        self::authorize($by);

        $name = trim((string) ($data['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            throw ValidationException::withMessages(['name' => 'Give the schedule a name of up to 60 characters, e.g. Primary day.']);
        }
        if (BellSchedule::where('name', $name)->when($schedule !== null, fn ($q) => $q->whereKeyNot($schedule?->id))->exists()) {
            throw ValidationException::withMessages(['name' => 'Another schedule already has this name.']);
        }
        $rows = $this->rows($data['periods'] ?? []);

        return DB::transaction(function () use ($name, $rows, $schedule): BellSchedule {
            $schedule ??= new BellSchedule(['is_default' => ! BellSchedule::exists()]);
            $schedule->fill(['name' => $name])->save();

            $existing = BellPeriod::where('bell_schedule_id', $schedule->id)->get()->keyBy('id');
            $kept = [];
            foreach ($rows as $i => $row) {
                $period = $row['id'] !== null ? $existing->get($row['id']) : null;
                if ($row['id'] !== null && $period === null) {
                    throw ValidationException::withMessages(["periods.{$i}" => 'This row is not part of the schedule. Reload the page.']);
                }
                if ($period !== null && $period->kind === PeriodKind::Lesson && $row['kind'] !== PeriodKind::Lesson && TimetableRules::periodInUse($period->id)) {
                    throw ValidationException::withMessages(["periods.{$i}.kind" => "{$period->label} has lessons on the timetable. Move them before making it a {$row['kind']->label()}."]);
                }
                $period ??= new BellPeriod(['bell_schedule_id' => $schedule->id]);
                $period->fill(['sequence' => $i + 1, 'kind' => $row['kind'], 'label' => $row['label'], 'starts_at' => $row['starts_at'].':00', 'ends_at' => $row['ends_at'].':00'])->save();
                $kept[] = $period->id;
            }

            foreach ($existing->except($kept) as $removed) {
                if (TimetableRules::periodInUse($removed->id)) {
                    throw ValidationException::withMessages(['periods' => "{$removed->label} has lessons on the timetable. Move them before removing it."]);
                }
                $removed->delete();
            }

            activity('timetable')->performedOn($schedule)->event('periods_saved')
                ->withProperties(['periods' => array_map(fn ($r) => "{$r['label']} {$r['starts_at']}–{$r['ends_at']}", $rows)])->log('bell schedule saved');

            return $schedule->load('periods');
        });
    }

    /**
     * Removes a schedule nobody depends on: not the default, and no lessons placed on it.
     * Classes that followed it go back to the default.
     */
    public function delete(User $by, BellSchedule $schedule): void
    {
        self::authorize($by);
        if ($schedule->is_default) {
            throw ValidationException::withMessages(['schedule' => 'Make another schedule the default before removing this one.']);
        }
        foreach ($schedule->periods as $period) {
            if (TimetableRules::periodInUse($period->id)) {
                throw ValidationException::withMessages(['schedule' => 'Lessons are placed on this schedule. Move those classes to another schedule first.']);
            }
        }
        $schedule->delete();
    }

    public function makeDefault(User $by, BellSchedule $schedule): void
    {
        self::authorize($by);
        DB::transaction(function () use ($schedule): void {
            BellSchedule::whereKeyNot($schedule->id)->where('is_default', true)->get()->each(fn (BellSchedule $s) => $s->update(['is_default' => false]));
            $schedule->update(['is_default' => true]);
        });
    }

    /**
     * The schedule a class follows; null for the default. Refused once its timetable has lessons.
     */
    public function assign(User $by, SchoolClass $class, ?BellSchedule $schedule): void
    {
        self::authorize($by);
        if (TimetableRules::classHasLessons($class)) {
            throw ValidationException::withMessages(['schedule' => "{$class->name} has lessons on the timetable for this term. Clear them before changing its day."]);
        }
        $class->forceFill(['bell_schedule_id' => $schedule?->id])->save();
        activity('timetable')->performedOn($class)->event('bell_schedule_assigned')
            ->withProperties(['bell_schedule_id' => $schedule?->id])->log('class bell schedule changed');
    }

    /**
     * The usual Primary day and Secondary day, each class on the one for its level. Adds nothing
     * that is already there.
     */
    public function setUpDefaults(User $by): int
    {
        self::authorize($by);

        return DB::transaction(function () use ($by): int {
            $made = 0;
            $byName = [];
            foreach (DefaultBellSchedules::all() as $name => $rows) {
                $schedule = BellSchedule::where('name', $name)->first();
                if ($schedule === null) {
                    $schedule = $this->handle($by, ['name' => $name, 'periods' => $rows]);
                    $made++;
                }
                $byName[$name] = $schedule;
            }
            if (! BellSchedule::where('is_default', true)->exists()) {
                $byName[DefaultBellSchedules::PRIMARY]->update(['is_default' => true]);
            }
            foreach (SchoolClass::whereNull('bell_schedule_id')->get() as $class) {
                $class->forceFill(['bell_schedule_id' => $byName[DefaultBellSchedules::forLevel($class->level)]->id])->save();
            }

            return $made;
        });
    }

    /**
     * @return list<array{id: int|null, kind: PeriodKind, label: string, starts_at: string, ends_at: string}>
     */
    private function rows(mixed $periods): array
    {
        if (! is_array($periods) || $periods === []) {
            throw ValidationException::withMessages(['periods' => 'Add the day\'s periods and breaks.']);
        }
        if (count($periods) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['periods' => 'A day has at most '.self::MAX_ROWS.' rows.']);
        }

        $rows = [];
        $previousEnd = null;
        foreach (array_values($periods) as $i => $p) {
            $p = is_array($p) ? $p : [];
            $kind = PeriodKind::tryFrom((string) ($p['kind'] ?? '')) ?? throw ValidationException::withMessages(["periods.{$i}.kind" => 'Choose lesson, break or assembly.']);
            $label = trim((string) ($p['label'] ?? ''));
            if ($label === '' || mb_strlen($label) > 40) {
                throw ValidationException::withMessages(["periods.{$i}.label" => 'Give each row a name of up to 40 characters.']);
            }
            $start = trim((string) ($p['starts_at'] ?? ''));
            $end = trim((string) ($p['ends_at'] ?? ''));
            foreach (['starts_at' => $start, 'ends_at' => $end] as $field => $time) {
                if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
                    throw ValidationException::withMessages(["periods.{$i}.{$field}" => 'Enter a time like 08:15.']);
                }
            }
            if ($end <= $start) {
                throw ValidationException::withMessages(["periods.{$i}.ends_at" => "{$label} must end after it starts."]);
            }
            if ($previousEnd !== null && $start < $previousEnd) {
                throw ValidationException::withMessages(["periods.{$i}.starts_at" => "{$label} starts before the row above ends."]);
            }
            $previousEnd = $end;
            $id = $p['id'] ?? null;
            $rows[] = ['id' => is_numeric($id) ? (int) $id : null, 'kind' => $kind, 'label' => $label, 'starts_at' => $start, 'ends_at' => $end];
        }
        if (! in_array(PeriodKind::Lesson, array_column($rows, 'kind'), true)) {
            throw ValidationException::withMessages(['periods' => 'A day needs at least one lesson period.']);
        }

        return $rows;
    }

    public static function authorize(User $user): void
    {
        if (! $user->can(PermissionKey::SettingsManage->value)) {
            throw new AuthorizationException('Only staff who manage the school settings can change bell schedules.');
        }
    }
}
