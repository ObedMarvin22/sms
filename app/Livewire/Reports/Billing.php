<?php

namespace App\Livewire\Reports;

use App\Actions\Reports\BillingSummaryReport;
use App\Enums\PermissionKey;
use App\Models\Term;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Reports → Term billing (finance.view): a term's bills against what has been paid, by class,
 * by fee item, and the discounts and scholarships given.
 *
 * @property-read Collection<int, Term> $terms
 * @property-read Term|null $term
 * @property-read array<string, mixed>|null $report
 */
#[Title('Term billing')]
class Billing extends Component
{
    #[Url(as: 'term', except: '')]
    public string $termId = '';

    public function mount(): void
    {
        $this->authorize(PermissionKey::FinanceView->value);
        if ($this->termId === '') {
            $this->termId = (string) (Term::current()->value('id') ?? '');
        }
    }

    /**
     * @return Collection<int, Term>
     */
    #[Computed]
    public function terms(): Collection
    {
        return Term::with('academicYear')->orderByDesc('starts_on')->limit(12)->get();
    }

    #[Computed]
    public function term(): ?Term
    {
        return $this->termId === '' ? null : Term::with('academicYear')->find((int) $this->termId);
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function report(): ?array
    {
        return $this->term === null ? null : app(BillingSummaryReport::class)->handle($this->term);
    }

    public function render(): View
    {
        return view('livewire.reports.billing');
    }
}
