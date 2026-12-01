<?php

namespace App\Livewire\Analytics;

use App\Actions\Analytics\AttendanceFigures;
use App\Actions\Analytics\SetAbsenceThreshold;
use App\Enums\PermissionKey;
use App\Livewire\Analytics\Concerns\WithAnalyticsFilters;
use App\Models\User;
use App\Support\Settings\SchoolSettings;
use App\Support\Tenancy\CurrentSchool;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Attendance in detail (Sprint 13, step 3): the term's weekly trend, every class by week, late
 * arrivals and missing registers, and the pupils below the school's persistent-absence line,
 * searchable, sortable and paged.
 */
#[Title('Attendance analytics')]
class Attendance extends Component
{
    use WithAnalyticsFilters;

    public const PER_PAGE = 15;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'sort')]
    public string $sort = 'rate';

    #[Url(as: 'dir')]
    public string $direction = 'asc';

    #[Url(as: 'all')]
    public bool $everyone = false; // false: only pupils below the line

    public int $page = 1;

    public string $threshold = '';

    public function mount(): void
    {
        abort_unless($this->user()->can(PermissionKey::AnalyticsView->value), 403);
        $this->threshold = (string) $this->below();
    }

    public function below(): int
    {
        return (int) SchoolSettings::for(app(CurrentSchool::class)->require())->get('persistent_absence_below');
    }

    /**
     * @return array{school: list<array<string, mixed>>, streams: list<array<string, mixed>>, pupils: list<array<string, mixed>>}|null
     */
    public function figures(): ?array
    {
        $this->figuresAt = null;
        $term = $this->term();
        if ($term === null) {
            return null;
        }
        $class = $this->schoolClass()?->id;
        $f = app(AttendanceFigures::class);

        return [
            'school' => $this->figure("attendance:weeks:{$term->id}", fn () => $f->weekly($term)),
            'class' => $class === null ? null : $this->figure("attendance:weeks:{$term->id}:{$class}", fn () => $f->weekly($term, $class)),
            'streams' => $this->figure("attendance:streams:{$term->id}:{$class}", fn () => $f->byStream($term, $class)),
            'pupils' => $this->figure("attendance:pupils:{$term->id}:{$class}", fn () => $f->byPupil($term, $class)),
        ];
    }

    /**
     * The pupils list after search, the line, sorting and paging.
     *
     * @param  list<array<string, mixed>>  $pupils
     * @return array{rows: list<array<string, mixed>>, total: int, pages: int}
     */
    public function list(array $pupils): array
    {
        $below = $this->below();
        $needle = mb_strtolower(trim($this->search));
        $rows = array_values(array_filter($pupils, fn (array $p) => ($this->everyone || $p['rate'] < $below)
            && ($needle === '' || str_contains(mb_strtolower($p['name'].' '.$p['stream']), $needle))));
        $key = in_array($this->sort, ['name', 'stream', 'rate', 'absent', 'late', 'marked'], true) ? $this->sort : 'rate';
        usort($rows, fn ($a, $b) => ($this->direction === 'desc' ? -1 : 1) * ($a[$key] <=> $b[$key] ?: strcmp($a['name'], $b['name'])));
        $pages = max(1, (int) ceil(count($rows) / self::PER_PAGE));
        $this->page = max(1, min($this->page, $pages));

        return ['rows' => array_slice($rows, ($this->page - 1) * self::PER_PAGE, self::PER_PAGE), 'total' => count($rows), 'pages' => $pages];
    }

    public function sortBy(string $column): void
    {
        $this->direction = $this->sort === $column && $this->direction === 'asc' ? 'desc' : 'asc';
        $this->sort = $column;
        $this->page = 1;
    }

    public function updatedSearch(): void
    {
        $this->page = 1;
    }

    public function updatedEveryone(): void
    {
        $this->page = 1;
    }

    public function goTo(int $page): void
    {
        $this->page = $page;
    }

    public function saveThreshold(SetAbsenceThreshold $set): void
    {
        $this->resetErrorBag();
        try {
            $set->handle($this->user(), app(CurrentSchool::class)->require(), $this->threshold);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::toast(variant: 'success', text: __('Pupils below :n% are now flagged.', ['n' => $this->threshold]));
    }

    public function canSetThreshold(): bool
    {
        return $this->user()->can(PermissionKey::SettingsManage->value);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.analytics.attendance', ['figures' => $this->figures()]);
    }
}
