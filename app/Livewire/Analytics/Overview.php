<?php

namespace App\Livewire\Analytics;

use App\Actions\Analytics\SchoolOverview;
use App\Enums\PermissionKey;
use App\Livewire\Analytics\Concerns\WithAnalyticsFilters;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Lazy;
use Livewire\Component;
use Throwable;

/**
 * The dashboard for heads and proprietors (Sprint 13, step 2): pupils, attendance, fees,
 * admissions and the PTA meeting for a term at a glance, each card opening its detail. Fee cards
 * show only to staff who can see finance. Loads after the page, with a skeleton meanwhile.
 */
#[Lazy]
class Overview extends Component
{
    use WithAnalyticsFilters;

    public function mount(): void
    {
        abort_unless($this->user()->can(PermissionKey::AnalyticsView->value), 403);
    }

    public function seesFinance(): bool
    {
        return $this->user()->can(PermissionKey::FinanceView->value);
    }

    /**
     * @return array{overview: array<string, mixed>|null, fees: array<string, mixed>|null, failed: bool}
     */
    public function figures(): array
    {
        $this->figuresAt = null; // the oldest figure on screen now, set again below
        $term = $this->term();
        if ($term === null) {
            return ['overview' => null, 'fees' => null, 'failed' => false];
        }
        try {
            $action = app(SchoolOverview::class);

            return [
                'overview' => $this->figure("overview:{$term->id}", fn () => $action->handle($term)),
                'fees' => $this->seesFinance() ? $this->figure("fees:{$term->id}", fn () => $action->fees($term)) : null,
                'failed' => false,
            ];
        } catch (Throwable $e) {
            report($e);

            return ['overview' => null, 'fees' => null, 'failed' => true];
        }
    }

    public function placeholder(): string
    {
        return <<<'HTML'
        <div class="flex flex-col gap-6" aria-busy="true" aria-label="Loading the dashboard">
            <div class="h-10 w-80 max-w-full animate-pulse rounded-lg bg-zinc-100 dark:bg-zinc-800"></div>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="h-32 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
                <div class="h-32 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
                <div class="h-32 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
                <div class="h-32 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
            </div>
            <div class="grid gap-4 lg:grid-cols-2">
                <div class="h-64 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
                <div class="h-64 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
            </div>
        </div>
        HTML;
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.analytics.overview', ['figures' => $this->figures()]);
    }
}
