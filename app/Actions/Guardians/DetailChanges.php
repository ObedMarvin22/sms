<?php

namespace App\Actions\Guardians;

use App\Actions\ParentApp\FindParentChild;
use App\Enums\GuardianAccess;
use App\Enums\PermissionKey;
use App\Models\DetailChangeRequest;
use App\Models\EmergencyContact;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Parents ask to update details and the school approves each change (parent backlog):
 * - "contact": the guardian's own email, other phone, occupation and address (the main phone is
 *   their sign-in, so the office changes it);
 * - "emergency": a child's emergency contacts, up to three;
 * - "medical": a child's allergies and medical notes.
 * Children's details need full access. One pending request per guardian, child and kind; a new
 * one replaces it. Approving applies it (logged); declining needs a note. Staff with
 * students.manage decide.
 */
class DetailChanges
{
    public const MAX_EMERGENCY = 3;

    public function __construct(private UpdateGuardian $updateGuardian) {}

    /**
     * @param  array<string, mixed>  $proposed
     */
    public function request(Guardian $guardian, string $kind, array $proposed, ?Student $student = null): DetailChangeRequest
    {
        if (! in_array($kind, DetailChangeRequest::KINDS, true)) {
            throw ValidationException::withMessages(['kind' => 'Choose what to update.']);
        }
        if ($kind === 'contact') {
            $studentId = null;
            [$clean, $current] = [$this->contact($proposed), self::currentContact($guardian)];
        } else {
            $link = $student === null ? null : FindParentChild::visibleLinks($guardian)->where('student_id', $student->id)->first();
            if ($student === null || $link === null || $link->access_level !== GuardianAccess::Full) {
                throw new AuthorizationException("Only a parent with full access can update a child's details.");
            }
            $studentId = $student->id;
            [$clean, $current] = $kind === 'emergency'
                ? [$this->emergency($proposed), self::currentEmergency($student)]
                : [$this->medical($proposed), self::currentMedical($student)];
        }
        if ($clean === $current) {
            throw ValidationException::withMessages(['kind' => 'Nothing has changed.']);
        }

        return DB::transaction(function () use ($guardian, $kind, $studentId, $clean, $current): DetailChangeRequest {
            DetailChangeRequest::where(['guardian_id' => $guardian->id, 'student_id' => $studentId, 'kind' => $kind, 'status' => 'pending'])
                ->get()->each(fn (DetailChangeRequest $old) => $old->forceFill(['status' => 'declined', 'note' => 'Replaced by a newer request.', 'decided_at' => now()])->save());

            return DetailChangeRequest::create([
                'guardian_id' => $guardian->id,
                'student_id' => $studentId,
                'kind' => $kind,
                'proposed' => $clean,
                'current' => $current,
                'status' => 'pending',
            ]);
        });
    }

    public function decide(User $user, DetailChangeRequest $request, bool $approve, string $note = ''): DetailChangeRequest
    {
        if (! $user->can(PermissionKey::StudentsManage->value)) {
            throw new AuthorizationException('Only the school office decides change requests.');
        }
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages(['request' => 'This request has already been decided.']);
        }
        if (! $approve && trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'Say why, so the parent knows.']);
        }

        return DB::transaction(function () use ($user, $request, $approve, $note): DetailChangeRequest {
            if ($approve) {
                $this->apply($request);
            }
            $request->forceFill([
                'status' => $approve ? 'approved' : 'declined',
                'decided_by' => $user->id,
                'decided_at' => now(),
                'note' => trim($note) === '' ? null : mb_substr(trim($note), 0, 300),
            ])->save();

            return $request;
        });
    }

    /**
     * @return array<string, string|null>
     */
    public static function currentContact(Guardian $guardian): array
    {
        return ['email' => $guardian->email, 'alt_phone' => $guardian->alt_phone, 'occupation' => $guardian->occupation, 'address' => $guardian->address];
    }

    /**
     * @return array{contacts: list<array{name: string, phone: string, relationship: string}>}
     */
    public static function currentEmergency(Student $student): array
    {
        return ['contacts' => array_values(EmergencyContact::where('student_id', $student->id)->orderBy('position')->get()
            ->map(fn (EmergencyContact $c) => ['name' => $c->name, 'phone' => $c->phone, 'relationship' => $c->relationship])->all())];
    }

    /**
     * @return array{allergies: string|null, medical_notes: string|null}
     */
    public static function currentMedical(Student $student): array
    {
        return ['allergies' => $student->allergies, 'medical_notes' => $student->medical_notes];
    }

    private function apply(DetailChangeRequest $request): void
    {
        $proposed = $request->proposed;
        if ($request->kind === 'contact') {
            $guardian = $request->guardian;
            $this->updateGuardian->handle($guardian, ['name' => $guardian->name, 'phone' => $guardian->phone, ...$proposed]);

            return;
        }

        $student = $request->student ?? throw ValidationException::withMessages(['request' => 'The child is no longer on file.']);
        if ($request->kind === 'medical') {
            $student->forceFill(['allergies' => $proposed['allergies'] ?? null, 'medical_notes' => $proposed['medical_notes'] ?? null])->save();

            return;
        }

        EmergencyContact::where('student_id', $student->id)->get()->each->delete();
        foreach (array_values((array) ($proposed['contacts'] ?? [])) as $i => $contact) {
            EmergencyContact::create(['student_id' => $student->id, ...$contact, 'position' => $i + 1]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string|null>
     */
    private function contact(array $input): array
    {
        $text = fn (string $key, int $max) => ($v = trim((string) ($input[$key] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
        $email = $text('email', 255);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['email' => 'Give a valid email address, or leave it empty.']);
        }
        $alt = trim((string) ($input['alt_phone'] ?? ''));
        $altPhone = $alt === '' ? null : (Phone::normalise($alt) ?? throw ValidationException::withMessages(['alt_phone' => 'Give a Ghana phone number, or leave it empty.']));

        return ['email' => $email, 'alt_phone' => $altPhone, 'occupation' => $text('occupation', 100), 'address' => $text('address', 255)];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{contacts: list<array{name: string, phone: string, relationship: string}>}
     */
    private function emergency(array $input): array
    {
        $contacts = [];
        foreach (array_values((array) ($input['contacts'] ?? [])) as $i => $row) {
            $row = (array) $row;
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '' && trim((string) ($row['phone'] ?? '')) === '') {
                continue;
            }
            $phone = Phone::normalise((string) ($row['phone'] ?? ''));
            $relationship = trim((string) ($row['relationship'] ?? ''));
            if (mb_strlen($name) < 2 || $phone === null || mb_strlen($relationship) < 2) {
                throw ValidationException::withMessages(["contacts.{$i}" => 'Give each contact a name, a Ghana phone number and how they are related.']);
            }
            $contacts[] = ['name' => mb_substr($name, 0, 120), 'phone' => $phone, 'relationship' => mb_substr($relationship, 0, 60)];
        }
        if (count($contacts) > self::MAX_EMERGENCY) {
            throw ValidationException::withMessages(['contacts' => 'Give at most three emergency contacts.']);
        }

        return ['contacts' => $contacts];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{allergies: string|null, medical_notes: string|null}
     */
    private function medical(array $input): array
    {
        $allergies = trim((string) ($input['allergies'] ?? ''));
        $notes = trim((string) ($input['medical_notes'] ?? ''));
        if (mb_strlen($allergies) > 255 || mb_strlen($notes) > 2000) {
            throw ValidationException::withMessages(['medical_notes' => 'Keep allergies under 255 characters and notes under 2,000.']);
        }

        return ['allergies' => $allergies === '' ? null : $allergies, 'medical_notes' => $notes === '' ? null : $notes];
    }
}
