<?php

namespace App\Livewire\Boarding;

use App\Actions\Boarding\DecideExeat;
use App\Actions\Boarding\ExeatRules;
use App\Enums\ExeatStatus;
use App\Enums\PermissionKey;
use App\Models\Exeat;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Boarding → Exeats (exeat.approve): house masters see their house's boarders, heads everyone.
 * Approve or decline requests (a reason is needed to decline), see who is out (overdue first),
 * and record returns.
 *
 * @property-read Collection<int, Exeat> $exeats
 * @property-read array<string, int> $counts
 */
#[Title('Exeats')]
class Exeats extends Component
{
    #[Url(except: 'pending')]
    public string $show = 'pending';

    /** @var array<int, string> exeat id => note */
    public array $notes = [];

    public function mount(): void
    {
        $this->authorize(PermissionKey::ExeatApprove->value);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return list<ExeatStatus>
     */
    private function statuses(): array
    {
        return match ($this->show) {
            'approved' => [ExeatStatus::Approved],
            'out' => [ExeatStatus::Out],
            'past' => [ExeatStatus::Returned, ExeatStatus::Declined, ExeatStatus::Cancelled],
            default => [ExeatStatus::Pending],
        };
    }

    /**
     * @return Collection<int, Exeat>
     */
    #[Computed]
    public function exeats(): Collection
    {
        $students = ExeatRules::studentIdsFor($this->user());

        return Exeat::with(['student.currentEnrolment.stream.schoolClass', 'guardian', 'decider'])
            ->when($students !== null, fn ($q) => $q->whereIn('student_id', $students))
            ->whereIn('status', array_map(fn (ExeatStatus $s) => $s->value, $this->statuses()))
            ->when($this->show === 'out', fn ($q) => $q->orderBy('returns_at'), fn ($q) => $q->orderBy('leaves_at'))
            ->when($this->show === 'past', fn ($q) => $q->reorder()->latest('updated_at'))
            ->limit(100)->get();
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        $students = ExeatRules::studentIdsFor($this->user());
        $rows = Exeat::query()->when($students !== null, fn ($q) => $q->whereIn('student_id', $students))
            ->whereIn('status', ['pending', 'approved', 'out'])
            ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->toBase()->get();

        $counts = ['pending' => 0, 'approved' => 0, 'out' => 0];
        foreach ($rows as $row) {
            $counts[(string) $row->status] = (int) $row->n;
        }

        return $counts;
    }

    public function decide(int $id, bool $approve, DecideExeat $decide): void
    {
        $this->resetErrorBag();
        try {
            $exeat = $decide->handle($this->user(), Exeat::findOrFail($id), $approve, $this->notes[$id] ?? '');
        } catch (ValidationException $e) {
            $this->addError("notes.{$id}", $e->getMessage());

            return;
        } catch (AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        unset($this->exeats, $this->counts, $this->notes[$id]);
        Flux::toast(variant: 'success', text: $approve
            ? __('Approved. :name may leave with :collector; the parents have been told.', ['name' => $exeat->student->first_name, 'collector' => $exeat->collector_name])
            : __('Declined. The parents have been told.'));
    }

    public function returned(int $id, DecideExeat $decide): void
    {
        try {
            $exeat = $decide->recordReturn($this->user(), Exeat::findOrFail($id));
        } catch (ValidationException|AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }
        unset($this->exeats, $this->counts);
        Flux::toast(variant: 'success', text: __(':name is back at school.', ['name' => $exeat->student->first_name]));
    }

    public function render(): View
    {
        return view('livewire.boarding.exeats');
    }
}
