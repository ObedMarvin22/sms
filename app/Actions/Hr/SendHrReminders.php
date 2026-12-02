<?php

namespace App\Actions\Hr;

use App\Enums\PermissionKey;
use App\Enums\StaffStatus;
use App\Models\HrReminder;
use App\Models\Staff;
use App\Models\StaffDocument;
use App\Models\User;
use App\Notifications\HrExpiring;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;

/**
 * The daily staff-dates reminder (Sprint 14, step 2; Obed's choice E): contracts, probations
 * and documents (licences, certificates) ending in the next DAYS_AHEAD days, or missed in the
 * last CATCH_UP days, for people still working here. Each date is reminded once (HrReminder),
 * in one message to every member of staff who manages HR.
 */
class SendHrReminders
{
    public const DAYS_AHEAD = 30;

    public const CATCH_UP = 7;

    public function __construct(private CurrentSchool $currentSchool) {}

    /**
     * @return int dates reminded
     */
    public function handle(): int
    {
        $today = CarbonImmutable::today();
        $from = $today->subDays(self::CATCH_UP)->toDateString();
        $to = $today->addDays(self::DAYS_AHEAD)->toDateString();

        $items = [];
        $staff = Staff::where('status', StaffStatus::Active->value)
            ->where(fn ($q) => $q->whereBetween('contract_ends_on', [$from, $to])->orWhereBetween('probation_ends_on', [$from, $to]))->get();
        foreach ($staff as $s) {
            if ($s->contract_ends_on !== null && $s->contract_ends_on->betweenIncluded($from, $to)) {
                $items["contract:{$s->id}:{$s->contract_ends_on->toDateString()}"] = $this->item($s, 'contract ends', $s->contract_ends_on);
            }
            if ($s->probation_ends_on !== null && $s->probation_ends_on->betweenIncluded($from, $to)) {
                $items["probation:{$s->id}:{$s->probation_ends_on->toDateString()}"] = $this->item($s, 'probation ends', $s->probation_ends_on);
            }
        }
        $documents = StaffDocument::with('staff')->whereBetween('expires_on', [$from, $to])
            ->whereHas('staff', fn ($q) => $q->where('status', StaffStatus::Active->value))->get();
        foreach ($documents as $d) {
            if ($d->expires_on !== null) {
                $items["document:{$d->id}:{$d->expires_on->toDateString()}"] = $this->item($d->staff, mb_strtolower($d->label).' expires', $d->expires_on);
            }
        }

        $sent = HrReminder::whereIn('key', array_keys($items))->pluck('key')->all();
        $new = array_diff_key($items, array_flip($sent));
        if ($new === []) {
            return 0;
        }
        foreach (array_keys($new) as $key) {
            HrReminder::create(['key' => $key, 'sent_at' => now()]); // first: a failure never sends twice
        }
        usort($new, fn ($a, $b) => [$a['sort'], $a['name']] <=> [$b['sort'], $b['name']]);
        $notice = new HrExpiring($this->currentSchool->require()->name, array_map(fn (array $i) => ['staff_id' => $i['staff_id'], 'name' => $i['name'], 'what' => $i['what'], 'on' => $i['on']], $new));
        foreach (User::where('school_id', $this->currentSchool->require()->id)->whereNull('deactivated_at')->get() as $user) {
            if ($user->can(PermissionKey::HrManage->value)) {
                $user->notify($notice);
            }
        }

        return count($new);
    }

    /**
     * @return array{staff_id: int, name: string, what: string, on: string, sort: string}
     */
    private function item(Staff $staff, string $what, CarbonImmutable $on): array
    {
        return ['staff_id' => $staff->id, 'name' => $staff->full_name, 'what' => $what, 'on' => $on->format('D j M Y'), 'sort' => $on->toDateString()];
    }
}
