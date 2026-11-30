<?php

namespace App\Livewire\Guardians;

use App\Actions\Guardians\DetailChanges;
use App\Enums\PermissionKey;
use App\Models\DetailChangeRequest;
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
 * People → Change requests (students.manage): parents' requests to update their contact details
 * or a child's emergency contacts and medical notes, with what is on file now and what they
 * asked for. Approve applies the change; decline needs a note.
 *
 * @property-read Collection<int, DetailChangeRequest> $requests
 */
#[Title('Change requests')]
class ChangeRequests extends Component
{
    public bool $showDecided = false;

    /** @var array<int, string> */
    public array $notes = [];

    public function mount(): void
    {
        $this->authorize(PermissionKey::StudentsManage->value);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return Collection<int, DetailChangeRequest>
     */
    #[Computed]
    public function requests(): Collection
    {
        return DetailChangeRequest::with(['guardian', 'student', 'decider'])
            ->when(! $this->showDecided, fn ($q) => $q->where('status', 'pending'))
            ->latest('id')->limit(100)->get();
    }

    public function decide(int $id, bool $approve, DetailChanges $changes): void
    {
        $this->resetErrorBag();
        try {
            $changes->decide($this->user(), DetailChangeRequest::findOrFail($id), $approve, $this->notes[$id] ?? '');
        } catch (ValidationException $e) {
            $this->addError("notes.{$id}", $e->getMessage());

            return;
        } catch (AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }
        unset($this->requests, $this->notes[$id]);
        Flux::toast(variant: 'success', text: $approve ? __('Approved and updated.') : __('Declined.'));
    }

    /**
     * The fields of a request as label => [now, asked], for showing side by side.
     *
     * @return array<string, array{string, string}>
     */
    public function rows(DetailChangeRequest $request): array
    {
        $labels = ['email' => __('Email'), 'alt_phone' => __('Other phone'), 'occupation' => __('Occupation'), 'address' => __('Address'),
            'allergies' => __('Allergies'), 'medical_notes' => __('Medical notes')];
        $show = fn (mixed $v): string => $v === null || $v === '' ? '—' : (string) $v;

        if ($request->kind === 'emergency') {
            $list = function (array $data): string {
                $lines = [];
                foreach ((array) ($data['contacts'] ?? []) as $contact) {
                    $contact = (array) $contact;
                    $lines[] = sprintf('%s (%s) %s', $contact['name'] ?? '', $contact['relationship'] ?? '', $contact['phone'] ?? '');
                }

                return $lines === [] ? '—' : implode("\n", $lines);
            };

            return [__('Emergency contacts') => [$list($request->current), $list($request->proposed)]];
        }

        $rows = [];
        foreach ($request->proposed as $key => $value) {
            if (($request->current[$key] ?? null) !== $value) {
                $rows[$labels[$key] ?? $key] = [$show($request->current[$key] ?? null), $show($value)];
            }
        }

        return $rows;
    }

    public function render(): View
    {
        return view('livewire.guardians.change-requests');
    }
}
