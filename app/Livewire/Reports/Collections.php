<?php

namespace App\Livewire\Reports;

use App\Actions\Reports\CollectionsReport;
use App\Enums\PaymentMethod;
use App\Enums\PermissionKey;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Term;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Reports → Collections (finance.view): money received in a period, by method, day, class and
 * recorder (the cash-up), with every payment listed and Excel and PDF downloads.
 *
 * @property-read array<string, mixed>|null $report
 * @property-read LengthAwarePaginator<int, Payment> $payments
 * @property-read Collection<int, SchoolClass> $classes
 */
#[Title('Collections')]
class Collections extends Component
{
    use WithPagination;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url(except: '')]
    public string $method = '';

    #[Url(except: '')]
    public string $class = '';

    public function mount(): void
    {
        $this->authorize(PermissionKey::FinanceView->value);
        if ($this->from === '' || $this->to === '') {
            $this->range('term');
        }
    }

    /**
     * Quick periods: today, this week, this month, this term.
     */
    public function range(string $which): void
    {
        $today = today()->toImmutable();
        [$from, $to] = match ($which) {
            'today' => [$today, $today],
            'week' => [$today->startOfWeek(), $today],
            'month' => [$today->startOfMonth(), $today],
            default => [Term::current()->first()->starts_on ?? $today->startOfMonth(), $today],
        };
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
        $this->resetPage();
        unset($this->report, $this->payments);
    }

    public function updated(): void
    {
        $this->resetPage();
        $this->resetErrorBag();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function report(): ?array
    {
        try {
            return app(CollectionsReport::class)->handle($this->from, $this->to, $this->method, $this->class === '' ? null : (int) $this->class);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return null;
        }
    }

    /**
     * @return LengthAwarePaginator<int, Payment>
     */
    #[Computed]
    public function payments(): LengthAwarePaginator
    {
        return app(CollectionsReport::class)->payments($this->from, $this->to, $this->method, $this->class === '' ? null : (int) $this->class)->paginate(25);
    }

    /**
     * @return Collection<int, SchoolClass>
     */
    #[Computed]
    public function classes(): Collection
    {
        return SchoolClass::orderBy('sequence')->get();
    }

    /**
     * @return array<string, string>
     */
    public function exportQuery(): array
    {
        return array_filter(['from' => $this->from, 'to' => $this->to, 'method' => $this->method, 'class' => $this->class]);
    }

    /**
     * @return list<PaymentMethod>
     */
    public function methods(): array
    {
        return PaymentMethod::cases();
    }

    public function render(): View
    {
        return view('livewire.reports.collections');
    }
}
