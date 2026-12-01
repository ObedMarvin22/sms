<?php

namespace App\Livewire\Analytics;

use App\Actions\Analytics\FeeFigures;
use App\Livewire\Analytics\Concerns\WithAnalyticsFilters;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Fees in detail (Sprint 13, step 4): money in against what was billed through the term, by
 * method and by class, what is owed by how long, and families on instalment plans. Every total
 * comes from the finance reports, which the panels link to.
 */
#[Title('Fee analytics')]
class Fees extends Component
{
    use WithAnalyticsFilters;

    public function mount(): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->can('view-fee-analytics'), 403);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function figures(): ?array
    {
        $this->figuresAt = null;
        $term = $this->term();
        if ($term === null) {
            return null;
        }
        $class = $this->schoolClass()?->id;

        return $this->figure("fees:detail:{$term->id}:{$class}", fn () => app(FeeFigures::class)->handle($term, $class));
    }

    public function render(): View
    {
        return view('livewire.analytics.fees', ['figures' => $this->figures()]);
    }
}
