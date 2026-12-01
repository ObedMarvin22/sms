<?php

namespace App\Livewire\Admissions;

use App\Actions\Admissions\AdmissionsSummary;
use App\Enums\ApplicationStatus;
use App\Models\AdmissionApplication;
use App\Models\AdmissionIntake;
use App\Support\Money\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Admissions → Applications (step 4): every application, filtered by class and status, with a
 * search by name, reference or phone, and a count per status. Open one to review it.
 *
 * @property-read Collection<int, AdmissionIntake> $intakes
 * @property-read array<string, int> $counts
 */
#[Title('Applications')]
class Applications extends Component
{
    use WithPagination;

    #[Url(as: 'class')]
    public string $intakeId = '';

    #[Url]
    public string $status = '';

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('view-applications');
    }

    /**
     * @return Collection<int, AdmissionIntake>
     */
    #[Computed]
    public function intakes(): Collection
    {
        return AdmissionIntake::with('schoolClass')->orderByDesc('entry_year')->get()
            ->sortBy(fn (AdmissionIntake $i) => [$i->entry_year, $i->schoolClass->sequence])->values();
    }

    /**
     * Each open class's numbers, for the summary at the top.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array{applied: int, admitted: int, fees: Money}}
     */
    #[Computed]
    public function summary(): array
    {
        return app(AdmissionsSummary::class)->handle();
    }

    /**
     * @return array<string, int> status => applications (for the chosen class and search)
     */
    #[Computed]
    public function counts(): array
    {
        return $this->filtered(withStatus: false)->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')
            ->map(fn ($n) => (int) $n)->all();
    }

    /**
     * @return LengthAwarePaginator<int, AdmissionApplication>
     */
    public function applications(): LengthAwarePaginator
    {
        return $this->filtered()->with('intake.schoolClass')->orderByDesc('submitted_at')->paginate(25);
    }

    /**
     * @return list<ApplicationStatus>
     */
    public function statuses(): array
    {
        return ApplicationStatus::cases();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['intakeId', 'status', 'search'], true)) {
            $this->resetPage();
            unset($this->counts);
        }
    }

    /**
     * @return Builder<AdmissionApplication>
     */
    private function filtered(bool $withStatus = true): Builder
    {
        $search = trim($this->search);
        // Phones are stored +233…, so "024 412 3456" is searched as "244123456".
        $digits = ltrim(preg_replace('/\D/', '', $search) ?? '', '0');

        return AdmissionApplication::query()
            ->when($this->intakeId !== '', fn ($q) => $q->where('admission_intake_id', (int) $this->intakeId))
            ->when($withStatus && $this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('reference', 'like', "%{$search}%")
                ->when(strlen($digits) >= 4, fn ($q) => $q->orWhere('phone', 'like', "%{$digits}%"))
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", ["%{$search}%"])
                ->orWhere('guardian_name', 'like', "%{$search}%")));
    }

    public function render(): View
    {
        return view('livewire.admissions.applications', ['applications' => $this->applications()]);
    }
}
