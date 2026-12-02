<?php

namespace App\Livewire\Hr;

use App\Actions\Hr\LeaveDays;
use App\Actions\Hr\RequestLeave;
use App\Enums\LeaveStatus;
use App\Enums\PermissionKey;
use App\Enums\StaffStatus;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Staff leave for those who decide or manage it (Sprint 14, step 4): requests waiting for a
 * decision, who is away in the next weeks, and every request (search, filter, pages). Staff who
 * manage HR can record leave for someone.
 */
#[Title('Leave')]
class Leave extends Component
{
    use WithPagination;

    #[Url(as: 'tab')]
    public string $tab = 'waiting';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'status')]
    public string $status = '';

    public ?int $deciding = null;

    public bool $approving = true;

    public string $note = '';

    /** @var array{staff_id: string, type_id: string, from: string, to: string, reason: string} */
    public array $record = ['staff_id' => '', 'type_id' => '', 'from' => '', 'to' => '', 'reason' => ''];

    public function mount(): void
    {
        abort_unless($this->canDecide() || $this->canManage(), 403);
    }

    public function canDecide(): bool
    {
        return $this->user()->can(PermissionKey::LeaveApprove->value);
    }

    public function canManage(): bool
    {
        return $this->user()->can(PermissionKey::HrManage->value);
    }

    /**
     * @return Collection<int, LeaveRequest>
     */
    public function waiting(): Collection
    {
        return LeaveRequest::with(['staff', 'type'])->where('status', LeaveStatus::Pending->value)->orderBy('starts_on')->get()->toBase();
    }

    /**
     * Approved leave in the next four weeks, by working day.
     *
     * @return array<string, Collection<int, LeaveRequest>> date => who is away
     */
    public function away(): array
    {
        $from = CarbonImmutable::today();
        $to = $from->addWeeks(4);
        $leave = LeaveRequest::with(['staff', 'type'])->where('status', LeaveStatus::Approved->value)
            ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->get();
        $days = [];
        foreach (LeaveDays::workingDays($from, $to) as $day) {
            $on = $leave->filter(fn (LeaveRequest $r) => CarbonImmutable::parse($day)->betweenIncluded($r->starts_on, $r->ends_on))->values()->toBase();
            if ($on->isNotEmpty()) {
                $days[$day] = $on;
            }
        }

        return $days;
    }

    /**
     * @return LengthAwarePaginator<int, LeaveRequest>
     */
    public function all(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return LeaveRequest::with(['staff', 'type', 'decider'])
            ->when($this->status !== '' && LeaveStatus::tryFrom($this->status) !== null, fn ($q) => $q->where('status', $this->status))
            ->when($search !== '', fn ($q) => $q->whereHas('staff', fn ($s) => $s->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")))
            ->orderByDesc('starts_on')->paginate(15);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function startDecision(int $id, bool $approve): void
    {
        abort_unless($this->canDecide(), 403);
        $this->resetErrorBag();
        $this->deciding = $id;
        $this->approving = $approve;
        $this->note = '';
        Flux::modal('decide')->show();
    }

    public function decide(RequestLeave $leave): void
    {
        if ($this->deciding === null) {
            return;
        }
        try {
            $r = $leave->decide($this->user(), LeaveRequest::findOrFail($this->deciding), $this->approving, $this->note);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        } catch (AuthorizationException $e) {
            $this->addError('note', $e->getMessage());

            return;
        }
        $this->deciding = null;
        Flux::modal('decide')->close();
        Flux::toast(variant: 'success', text: $this->approving ? __(':name\'s leave approved.', ['name' => $r->staff->first_name]) : __(':name\'s leave declined.', ['name' => $r->staff->first_name]));
    }

    /**
     * @return Collection<int, Staff>
     */
    public function staffList(): Collection
    {
        return Staff::where('status', StaffStatus::Active->value)->orderBy('first_name')->orderBy('last_name')->get()->toBase();
    }

    /**
     * @return Collection<int, LeaveType>
     */
    public function types(): Collection
    {
        return LeaveType::where('active', true)->orderBy('sequence')->get()->toBase();
    }

    public function startRecord(): void
    {
        abort_unless($this->canManage(), 403);
        $this->resetErrorBag();
        $this->record = ['staff_id' => '', 'type_id' => '', 'from' => '', 'to' => '', 'reason' => ''];
        Flux::modal('record')->show();
    }

    public function saveRecord(RequestLeave $leave): void
    {
        $staff = Staff::find((int) $this->record['staff_id']);
        if ($staff === null) {
            $this->addError('staff', __('Choose who the leave is for.'));

            return;
        }
        try {
            $leave->ask($this->user(), $staff, (int) $this->record['type_id'], $this->record['from'], $this->record['to'] ?: $this->record['from'], $this->record['reason']);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::modal('record')->close();
        Flux::toast(variant: 'success', text: __('Leave recorded and waiting for a decision.'));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.hr.leave');
    }
}
