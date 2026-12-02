<?php

namespace App\Livewire\Analytics;

use App\Actions\Analytics\PeopleFigures;
use App\Enums\PermissionKey;
use App\Livewire\Analytics\Concerns\WithAnalyticsFilters;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Pupils and families (Sprint 13, step 6): pupils on roll by class and gender, who joined and
 * left this term, where this year's applications stand, and PTA meeting turnout.
 */
#[Title('Pupils and families')]
class People extends Component
{
    use WithAnalyticsFilters;

    public function mount(): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->can(PermissionKey::AnalyticsView->value), 403);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function figures(): ?array
    {
        $this->figuresAt = null;
        $term = $this->term();

        return $term === null ? null : $this->figure("people:{$term->id}", fn () => app(PeopleFigures::class)->handle($term));
    }

    public function render(): View
    {
        return view('livewire.analytics.people', ['figures' => $this->figures()]);
    }
}
