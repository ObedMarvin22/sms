<?php

namespace App\Livewire\Transport;

use App\Actions\Transport\TransportReports;
use App\Actions\Transport\TransportRules;
use App\Enums\PermissionKey;
use App\Enums\TripStatus;
use App\Models\BusRider;
use App\Models\BusRoute;
use App\Models\BusTrip;
use App\Models\BusTripMark;
use App\Models\User;
use App\Support\Analytics\Figure;
use App\Support\Reports\ReportTable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Transport reports (Sprint 16, step 5): riders by route, the trip register and hand-overs and
 * returns, with the figures for the period, each downloadable as Excel or PDF.
 */
#[Title('Transport reports')]
class Reports extends Component
{
    public const REPORTS = ['riders' => 'Riders', 'trips' => 'Trip register', 'handovers' => 'Hand-overs and returns'];

    #[Url]
    public string $report = 'riders';

    #[Url(except: '')]
    public string $route = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        abort_unless($this->user()->can(PermissionKey::TransportManage->value), 403);
        if (! array_key_exists($this->report, self::REPORTS)) {
            $this->report = 'riders';
        }
        $this->from = $this->from !== '' ? $this->from : today()->subDays(29)->toDateString();
        $this->to = $this->to !== '' ? $this->to : today()->toDateString();
    }

    /**
     * @return Collection<int, BusRoute>
     */
    public function routes(): Collection
    {
        return BusRoute::with('bus')->orderByDesc('active')->orderBy('name')->get()->toBase();
    }

    public function table(TransportReports $reports): ?ReportTable
    {
        $this->resetErrorBag();
        $route = $this->route === '' ? null : (int) $this->route;
        try {
            return match ($this->report) {
                'trips' => $reports->trips($this->from, $this->to, $route),
                'handovers' => $reports->handovers($this->from, $this->to),
                default => $reports->riders($route),
            };
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return null;
        }
    }

    /**
     * The headline figures: riders and seats now, and trips and returns in the period.
     *
     * @return array{riders: int, seats: int, filled: float|null, trips: int, rode: int, back: int, routes: list<array{label: string, value: float, note: string}>}
     */
    public function figures(): array
    {
        $routes = BusRoute::with('bus')->where('active', true)->orderBy('name')->get();
        $chart = [];
        $seats = 0;
        $used = 0;
        foreach ($routes as $r) {
            $full = TransportRules::routeRiders($r);
            if ($r->bus !== null) {
                $seats += $r->bus->seats;
                $used += $full;
                $chart[] = ['label' => $r->name, 'value' => (float) Figure::rate($full, $r->bus->seats), 'note' => "{$full} of {$r->bus->seats} seats"];
            }
        }
        try {
            [$start, $end] = TransportReports::period($this->from, $this->to);
        } catch (ValidationException) {
            [$start, $end] = [today()->toImmutable(), today()->toImmutable()];
        }
        $trips = BusTrip::whereBetween('date', [$start->toDateString(), $end->toDateString()])->pluck('id');
        $marks = BusTripMark::whereIn('bus_trip_id', $trips)->get();

        return [
            'riders' => BusRider::current()->whereIn('bus_route_id', $routes->modelKeys())->count(),
            'seats' => $seats,
            'filled' => Figure::rate($used, $seats),
            'trips' => $trips->count(),
            'rode' => $marks->whereIn('status', [TripStatus::OnBoard, TripStatus::DroppedOff, TripStatus::BackToSchool])->count(),
            'back' => $marks->where('status', TripStatus::BackToSchool)->count(),
            'routes' => $chart,
        ];
    }

    /**
     * The download link for the report as shown.
     */
    public function exportUrl(string $format): string
    {
        return route('transport.reports.export', ['report' => $this->report, 'format' => $format, 'route' => $this->route ?: null, 'from' => $this->from, 'to' => $this->to]);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(TransportReports $reports): View
    {
        return view('livewire.transport.reports', ['table' => $this->table($reports), 'figures' => $this->figures()]);
    }
}
