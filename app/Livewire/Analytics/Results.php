<?php

namespace App\Livewire\Analytics;

use App\Actions\Analytics\ResultFigures;
use App\Enums\PermissionKey;
use App\Livewire\Analytics\Concerns\WithAnalyticsFilters;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Results in detail (Sprint 13, step 5): averages and pass rates by class and subject, how
 * results spread across score bands, this term against last, pupils whose average fell, and
 * each teacher's results (for heads; Obed's choice D).
 */
#[Title('Results analytics')]
class Results extends Component
{
    use WithAnalyticsFilters;

    #[Url(as: 'tsort')]
    public string $teacherSort = 'name';

    public bool $allFalling = false;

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
        if ($term === null) {
            return null;
        }
        $class = $this->schoolClass()?->id;

        return $this->figure("results:{$term->id}:{$class}", fn () => app(ResultFigures::class)->handle($term, $class));
    }

    /**
     * @param  list<array<string, mixed>>  $teachers
     * @return list<array<string, mixed>>
     */
    public function sortedTeachers(array $teachers): array
    {
        $key = in_array($this->teacherSort, ['name', 'average', 'pass', 'count'], true) ? $this->teacherSort : 'name';
        usort($teachers, fn ($a, $b) => $key === 'name' ? strcmp($a['name'], $b['name']) : ($b[$key] <=> $a[$key] ?: strcmp($a['name'], $b['name'])));

        return $teachers;
    }

    public function render(): View
    {
        return view('livewire.analytics.results', ['figures' => $this->figures()]);
    }
}
