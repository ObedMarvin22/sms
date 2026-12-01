<?php

namespace App\Livewire\Reports;

use App\Actions\Reports\FinanceDashboard;
use App\Enums\PermissionKey;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * The finance summary card group on the dashboard (finance.view). Loaded lazily so the
 * dashboard appears at once.
 *
 * @property-read array<string, mixed> $data
 */
#[Lazy]
class FinanceSummary extends Component
{
    public function mount(): void
    {
        $this->authorize(PermissionKey::FinanceView->value);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function data(): array
    {
        return app(FinanceDashboard::class)->handle();
    }

    public function placeholder(): string
    {
        return <<<'HTML'
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-hidden="true">
                <div class="h-24 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
                <div class="h-24 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
                <div class="h-24 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
                <div class="h-24 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
            </div>
            HTML;
    }

    public function render(): View
    {
        return view('livewire.reports.finance-summary');
    }
}
