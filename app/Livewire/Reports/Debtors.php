<?php

namespace App\Livewire\Reports;

use App\Actions\Fees\FeeRules;
use App\Actions\Fees\SendFeeReminders;
use App\Actions\Reports\DebtorsReport;
use App\Enums\PermissionKey;
use App\Enums\Residence;
use App\Enums\SchoolLevel;
use App\Models\MessageCreditEntry;
use App\Models\SchoolClass;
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
 * Reports → Debtors (finance.view): who owes, how much is this term's and how much is from
 * earlier terms, and what is overdue; filters; the main contact's phone; and a fee reminder
 * (in-app and one SMS) to the families chosen.
 *
 * @property-read array<string, mixed> $report
 * @property-read Collection<int, SchoolClass> $classes
 */
#[Title('Debtors')]
class Debtors extends Component
{
    #[Url(except: '')]
    public string $class = '';

    #[Url(except: '')]
    public string $level = '';

    #[Url(except: '')]
    public string $residence = '';

    #[Url(except: '')]
    public string $min = '';

    #[Url(except: false)]
    public bool $overdueOnly = false;

    /** @var list<string> student ids chosen for a reminder */
    public array $selected = [];

    public function mount(): void
    {
        $this->authorize(PermissionKey::FinanceView->value);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return array{class_id: int|null, level: string, residence: string, min: int|null, overdue_only: bool}
     */
    public function filters(): array
    {
        $min = null;
        if (trim($this->min) !== '') {
            try {
                $min = FeeRules::amount($this->min, 'min')->pesewas;
            } catch (ValidationException) {
                $min = null;
            }
        }

        return ['class_id' => $this->class === '' ? null : (int) $this->class, 'level' => $this->level, 'residence' => $this->residence, 'min' => $min, 'overdue_only' => $this->overdueOnly];
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function report(): array
    {
        return app(DebtorsReport::class)->handle($this->filters());
    }

    /**
     * @return Collection<int, SchoolClass>
     */
    #[Computed]
    public function classes(): Collection
    {
        return SchoolClass::orderBy('sequence')->get();
    }

    public function updated(string $name): void
    {
        if ($name !== 'selected') {
            $this->selected = [];
        }
    }

    public function selectAll(): void
    {
        $this->selected = array_values(array_map(fn (array $r) => (string) $r['student']->id, $this->report['rows']));
    }

    public function canRemind(): bool
    {
        return $this->user()->can(PermissionKey::FeesManage->value) || $this->user()->can(PermissionKey::PaymentsRecord->value);
    }

    public function credit(): int
    {
        return MessageCreditEntry::balance();
    }

    public function remind(SendFeeReminders $reminders): void
    {
        try {
            $done = $reminders->handle($this->user(), array_map(intval(...), $this->selected));
        } catch (ValidationException|AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        $this->selected = [];
        Flux::modal('remind')->close();
        Flux::toast(variant: 'success', text: trans_choice(':count reminder sent.|:count reminders sent.', $done['sent'])
            .($done['skipped'] > 0 ? ' '.trans_choice(':count skipped (nothing owing, no parent with full access, or reminded in the last 3 days).|:count skipped (nothing owing, no parent with full access, or reminded in the last 3 days).', $done['skipped']) : ''));
    }

    /**
     * @return array<string, string>
     */
    public function exportQuery(): array
    {
        return array_filter(['class' => $this->class, 'level' => $this->level, 'residence' => $this->residence, 'min' => $this->min, 'overdue' => $this->overdueOnly ? '1' : '']);
    }

    /**
     * @return list<SchoolLevel>
     */
    public function levels(): array
    {
        return SchoolLevel::cases();
    }

    /**
     * @return list<Residence>
     */
    public function residences(): array
    {
        return Residence::cases();
    }

    public function render(): View
    {
        return view('livewire.reports.debtors');
    }
}
