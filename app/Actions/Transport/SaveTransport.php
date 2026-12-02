<?php

namespace App\Actions\Transport;

use App\Enums\FeeCategory;
use App\Enums\PermissionKey;
use App\Enums\StaffStatus;
use App\Models\Bus;
use App\Models\BusRoute;
use App\Models\FeeItem;
use App\Models\RouteStop;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Buses and routes (Sprint 16, step 1), set by staff who manage transport. A route's stops are
 * kept in order with their morning pick-up and afternoon drop-off times; a stop pupils ride from
 * cannot be removed. A route may charge an optional Transport fee item (Obed's choice A).
 */
class SaveTransport
{
    /**
     * @param  array{name?: string, registration?: string, seats?: string|int, active?: bool}  $data
     */
    public function bus(User $by, array $data, ?Bus $bus = null): Bus
    {
        self::authorize($by);
        $name = trim((string) ($data['name'] ?? ''));
        $reg = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($data['registration'] ?? ''))) ?? '');
        $seats = (int) ($data['seats'] ?? 0);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 40) {
            throw ValidationException::withMessages(['name' => 'Give the bus a name, e.g. "Bus 1".']);
        }
        if (preg_match('/^[A-Z]{1,3}[ -]?\d{1,4}[ -]?\d{0,2}[A-Z]?$/', $reg) !== 1) {
            throw ValidationException::withMessages(['registration' => 'Enter the number plate, e.g. GR 2471-21.']);
        }
        if (Bus::where('registration', $reg)->when($bus !== null, fn ($q) => $q->whereKeyNot($bus?->id))->exists()) {
            throw ValidationException::withMessages(['registration' => 'There is already a bus with that number plate.']);
        }
        if ($seats < 1 || $seats > 120) {
            throw ValidationException::withMessages(['seats' => 'Give the number of seats for pupils, 1 to 120.']);
        }
        if ($bus !== null && $seats < ($riders = TransportRules::busRiders($bus))) {
            throw ValidationException::withMessages(['seats' => "{$riders} pupils ride one trip of this bus. Move some first."]);
        }
        $bus ??= new Bus;
        $bus->fill(['name' => $name, 'registration' => $reg, 'seats' => $seats, 'active' => (bool) ($data['active'] ?? true)])->save();

        return $bus;
    }

    /**
     * @param  array{name?: string, bus_id?: string|int|null, driver_staff_id?: string|int|null, attendant_staff_id?: string|int|null, fee_item_id?: string|int|null, active?: bool, stops?: list<array{id?: int|string|null, name?: string, morning_at?: string|null, afternoon_at?: string|null}>}  $data
     */
    public function route(User $by, array $data, ?BusRoute $route = null): BusRoute
    {
        self::authorize($by);
        $name = trim((string) ($data['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            throw ValidationException::withMessages(['name' => 'Give the route a name, e.g. "Adenta – East Legon".']);
        }
        if (BusRoute::where('name', $name)->when($route !== null, fn ($q) => $q->whereKeyNot($route?->id))->exists()) {
            throw ValidationException::withMessages(['name' => 'There is already a route with that name.']);
        }
        $id = fn (string $key) => ($data[$key] ?? '') === '' || $data[$key] === null ? null : (int) $data[$key];
        $busId = $id('bus_id');
        if ($busId !== null && ! Bus::whereKey($busId)->exists()) {
            throw ValidationException::withMessages(['bus_id' => 'Choose a bus.']);
        }
        foreach (['driver_staff_id' => 'driver', 'attendant_staff_id' => 'attendant'] as $key => $who) {
            if ($id($key) !== null && ! Staff::whereKey($id($key))->where('status', StaffStatus::Active->value)->exists()) {
                throw ValidationException::withMessages([$key => "Choose the {$who} from the staff."]);
            }
        }
        $feeItemId = $id('fee_item_id');
        if ($feeItemId !== null && ! FeeItem::whereKey($feeItemId)->where(['category' => FeeCategory::Transport->value, 'is_optional' => true])->exists()) {
            throw ValidationException::withMessages(['fee_item_id' => 'Choose an optional Transport fee item.']);
        }
        if ($feeItemId !== null && BusRoute::where('fee_item_id', $feeItemId)->when($route !== null, fn ($q) => $q->whereKeyNot($route?->id))->exists()) {
            throw ValidationException::withMessages(['fee_item_id' => 'Another route already charges that fee item.']);
        }

        $stops = [];
        foreach ((array) ($data['stops'] ?? []) as $row) {
            $stopName = trim((string) ($row['name'] ?? ''));
            if ($stopName === '') {
                continue;
            }
            $times = ['morning_at' => null, 'afternoon_at' => null];
            foreach (['morning_at', 'afternoon_at'] as $t) {
                $v = trim((string) ($row[$t] ?? ''));
                if ($v !== '' && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) !== 1) {
                    throw ValidationException::withMessages(['stops' => "Enter times like 06:45 for \"{$stopName}\"."]);
                }
                $times[$t] = $v === '' ? null : "{$v}:00";
            }
            $stops[] = ['id' => ($row['id'] ?? '') === '' ? null : (int) $row['id'], 'name' => mb_substr($stopName, 0, 80), ...$times];
        }
        if ($stops === []) {
            throw ValidationException::withMessages(['stops' => 'Give the route its stops, in the order the bus reaches them in the morning.']);
        }

        return DB::transaction(function () use ($route, $name, $busId, $id, $feeItemId, $data, $stops): BusRoute {
            $route ??= new BusRoute;
            $route->fill(['name' => $name, 'bus_id' => $busId, 'driver_staff_id' => $id('driver_staff_id'), 'attendant_staff_id' => $id('attendant_staff_id'),
                'fee_item_id' => $feeItemId, 'active' => (bool) ($data['active'] ?? true)])->save();
            $bus = $busId === null ? null : Bus::find($busId);
            if ($bus !== null && TransportRules::busRiders($bus) > $bus->seats) {
                throw ValidationException::withMessages(['bus_id' => "That bus has {$bus->seats} seats; more pupils ride one of its routes."]);
            }

            $kept = array_values(array_filter(array_column($stops, 'id')));
            foreach (RouteStop::where('bus_route_id', $route->id)->whereNotIn('id', $kept)->get() as $gone) {
                if (TransportRules::stopRiders($gone) > 0) {
                    throw ValidationException::withMessages(['stops' => "Pupils ride from \"{$gone->name}\". Move them to another stop first."]);
                }
                $gone->delete();
            }
            foreach ($stops as $i => $s) {
                $stop = $s['id'] === null ? new RouteStop(['bus_route_id' => $route->id]) : RouteStop::where('bus_route_id', $route->id)->findOrFail($s['id']);
                $stop->fill(['name' => $s['name'], 'sequence' => $i + 1, 'morning_at' => $s['morning_at'], 'afternoon_at' => $s['afternoon_at']])->save();
            }

            return $route;
        });
    }

    public static function authorize(User $user): void
    {
        if (! $user->can(PermissionKey::TransportManage->value)) {
            throw new AuthorizationException('Only staff who manage transport can change buses and routes.');
        }
    }
}
