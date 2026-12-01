<?php

namespace App\Livewire\Reports;

use App\Actions\Paystack\ResolvePaystackAttention;
use App\Enums\PaystackTransactionStatus;
use App\Enums\PermissionKey;
use App\Models\Activity;
use App\Models\PaystackTransaction;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Reports → Paystack checks (finance.view): online payments the nightly check or the webhook
 * flagged, to resolve with a note; the last nightly check; and payments started but never
 * finished (for information: parents who gave up at Paystack's checkout).
 *
 * @property-read Collection<int, PaystackTransaction> $open
 * @property-read Collection<int, PaystackTransaction> $resolved
 * @property-read Collection<int, PaystackTransaction> $abandoned
 * @property-read Activity|null $lastCheck
 */
#[Title('Paystack checks')]
class Paystack extends Component
{
    /** @var array<int, string> */
    public array $notes = [];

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
     * @return Collection<int, PaystackTransaction>
     */
    #[Computed]
    public function open(): Collection
    {
        return ResolvePaystackAttention::open()->with(['student', 'payment', 'lines.student'])->latest('id')->get();
    }

    /**
     * @return Collection<int, PaystackTransaction>
     */
    #[Computed]
    public function resolved(): Collection
    {
        return PaystackTransaction::with(['student', 'lines.student'])->whereNotNull('resolved_at')->latest('resolved_at')->limit(20)->get();
    }

    /**
     * @return Collection<int, PaystackTransaction>
     */
    #[Computed]
    public function abandoned(): Collection
    {
        return PaystackTransaction::with(['student', 'lines.student'])->where('status', PaystackTransactionStatus::Pending->value)
            ->where('created_at', '<', now()->subDay())->where('created_at', '>=', now()->subDays(30))->latest('id')->limit(30)->get();
    }

    #[Computed]
    public function lastCheck(): ?Activity
    {
        return Activity::where('description', 'like', 'Paystack check%')->latest('id')->first();
    }

    public function canResolve(): bool
    {
        return $this->user()->can(PermissionKey::FeesManage->value) || $this->user()->can(PermissionKey::PaymentsRecord->value);
    }

    public function resolve(int $id, ResolvePaystackAttention $resolve): void
    {
        $this->resetErrorBag();
        try {
            $resolve->handle($this->user(), PaystackTransaction::findOrFail($id), $this->notes[$id] ?? '');
        } catch (ValidationException $e) {
            $this->addError("notes.{$id}", $e->getMessage());

            return;
        } catch (AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }
        unset($this->open, $this->resolved, $this->notes[$id]);
        Flux::toast(variant: 'success', text: __('Resolved and noted.'));
    }

    public function render(): View
    {
        return view('livewire.reports.paystack');
    }
}
