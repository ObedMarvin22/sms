<?php

namespace App\Livewire\Transport;

use App\Actions\Transport\SaveTransport;
use App\Actions\Transport\TransportRules;
use App\Enums\FeeCategory;
use App\Enums\PermissionKey;
use App\Enums\StaffStatus;
use App\Models\Bus;
use App\Models\BusRoute;
use App\Models\FeeItem;
use App\Models\Staff;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Routes and buses (Sprint 16, step 1): each route with its stops and times, bus, driver,
 * attendant and fee; and the school's buses.
 */
#[Title('Routes and buses')]
class Routes extends Component
{
    public ?int $busId = null;

    /** @var array<string, mixed> */
    public array $bus = [];

    public ?int $routeId = null;

    /** @var array<string, mixed> */
    public array $route = [];

    public function mount(): void
    {
        abort_unless($this->user()->can(PermissionKey::TransportManage->value), 403);
    }

    /**
     * @return Collection<int, BusRoute>
     */
    public function routes(): Collection
    {
        return BusRoute::with(['stops', 'bus', 'driver', 'attendant', 'feeItem'])->orderByDesc('active')->orderBy('name')->get()->toBase();
    }

    /**
     * @return Collection<int, Bus>
     */
    public function buses(): Collection
    {
        return Bus::orderByDesc('active')->orderBy('name')->get()->toBase();
    }

    /**
     * @return Collection<int, Staff>
     */
    public function staff(): Collection
    {
        return Staff::where('status', StaffStatus::Active->value)->orderBy('first_name')->get()->toBase();
    }

    /**
     * @return Collection<int, FeeItem>
     */
    public function feeItems(): Collection
    {
        return FeeItem::where(['category' => FeeCategory::Transport->value, 'is_optional' => true])->orderBy('name')->get()->toBase();
    }

    public function riders(BusRoute $route): int
    {
        return TransportRules::routeRiders($route);
    }

    public function startBus(?int $id = null): void
    {
        $b = $id === null ? null : Bus::findOrFail($id);
        $this->resetErrorBag();
        $this->busId = $b?->id;
        $this->bus = ['name' => $b->name ?? '', 'registration' => $b->registration ?? '', 'seats' => (string) ($b->seats ?? ''), 'active' => $b->active ?? true];
        Flux::modal('bus')->show();
    }

    public function saveBus(SaveTransport $save): void
    {
        try {
            $save->bus($this->user(), $this->bus, $this->busId === null ? null : Bus::findOrFail($this->busId));
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::modal('bus')->close();
        Flux::toast(variant: 'success', text: __('Bus saved.'));
    }

    public function startRoute(?int $id = null): void
    {
        $r = $id === null ? null : BusRoute::with('stops')->findOrFail($id);
        $this->resetErrorBag();
        $this->routeId = $r?->id;
        $stops = $r === null ? [] : $r->stops->map(fn ($s) => ['id' => $s->id, 'name' => $s->name,
            'morning_at' => $s->morning_at === null ? '' : substr($s->morning_at, 0, 5), 'afternoon_at' => $s->afternoon_at === null ? '' : substr($s->afternoon_at, 0, 5)])->all();
        $this->route = [
            'name' => $r->name ?? '', 'bus_id' => (string) ($r->bus_id ?? ''), 'driver_staff_id' => (string) ($r->driver_staff_id ?? ''),
            'attendant_staff_id' => (string) ($r->attendant_staff_id ?? ''), 'fee_item_id' => (string) ($r->fee_item_id ?? ''), 'active' => $r->active ?? true,
            'stops' => [...$stops, ['id' => '', 'name' => '', 'morning_at' => '', 'afternoon_at' => ''], ['id' => '', 'name' => '', 'morning_at' => '', 'afternoon_at' => '']],
        ];
        Flux::modal('route')->show();
    }

    public function addStop(): void
    {
        $this->route['stops'][] = ['id' => '', 'name' => '', 'morning_at' => '', 'afternoon_at' => ''];
    }

    public function moveStop(int $i, int $by): void
    {
        $stops = $this->route['stops'];
        $j = $i + $by;
        if (isset($stops[$i], $stops[$j])) {
            [$stops[$i], $stops[$j]] = [$stops[$j], $stops[$i]];
            $this->route['stops'] = $stops;
        }
    }

    public function saveRoute(SaveTransport $save): void
    {
        try {
            $save->route($this->user(), $this->route, $this->routeId === null ? null : BusRoute::findOrFail($this->routeId));
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::modal('route')->close();
        Flux::toast(variant: 'success', text: __('Route saved.'));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.transport.routes');
    }
}
