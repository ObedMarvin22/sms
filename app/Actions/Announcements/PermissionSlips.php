<?php

namespace App\Actions\Announcements;

use App\Actions\Fees\FeeRules;
use App\Actions\ParentApp\FindParentChild;
use App\Actions\Payments\AdjustBalance;
use App\Enums\GuardianAccess;
use App\Models\Enrolment;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\PermissionSlip;
use App\Models\PermissionSlipAnswer;
use App\Models\Student;
use App\Models\User;
use App\Notifications\PermissionSlipSent;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Permission slips (parent backlog): sent, like announcements, by class teachers to their own
 * streams and by heads to any (AnnouncementRules); guardians of the children in those streams
 * are told. One answer per child, given by a guardian with full access, final once given.
 * Agreeing to a slip with a cost charges it to the child's fee account through AdjustBalance
 * (an append-only ledger adjustment), so it is paid like any fee. Withdrawn, never deleted.
 */
class PermissionSlips
{
    public function __construct(private AdjustBalance $adjustBalance) {}

    /**
     * @param  array{title?: string, details?: string, stream_ids?: list<int|string>, answer_by?: string, cost?: string|null}  $data
     */
    public function send(User $user, array $data): PermissionSlip
    {
        $streamIds = array_values(array_unique(array_map(intval(...), $data['stream_ids'] ?? [])));
        $allowed = AnnouncementRules::streamsFor($user)->modelKeys();
        if ($streamIds === []) {
            throw ValidationException::withMessages(['stream_ids' => 'Choose the classes this slip is for.']);
        }
        if (array_diff($streamIds, $allowed) !== []) {
            throw new AuthorizationException('You can only send permission slips to the classes you teach.');
        }

        $title = trim((string) ($data['title'] ?? ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 120) {
            throw ValidationException::withMessages(['title' => 'Give the slip a title, e.g. "Trip to the Accra Zoo".']);
        }
        $details = trim((string) ($data['details'] ?? ''));
        if (mb_strlen($details) < 5 || mb_strlen($details) > 3000) {
            throw ValidationException::withMessages(['details' => 'Say what it is, when, and what to bring.']);
        }
        $answerBy = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($data['answer_by'] ?? '')) ?: null;
        if ($answerBy === null || $answerBy->lt(today())) {
            throw ValidationException::withMessages(['answer_by' => 'Give the last day for answers (today or later).']);
        }
        $cost = trim((string) ($data['cost'] ?? ''));
        $money = $cost === '' ? null : FeeRules::amount($cost, 'cost');

        $slip = PermissionSlip::create([
            'title' => $title, 'details' => $details, 'stream_ids' => $streamIds, 'answer_by' => $answerBy,
            'cost_pesewas' => $money?->pesewas ?: null, 'created_by' => $user->id,
        ]);

        foreach (Guardian::whereIn('id', self::audience($slip)->select('guardian_id'))->get() as $guardian) {
            $guardian->notify(new PermissionSlipSent($slip));
        }

        return $slip;
    }

    public function answer(Guardian $guardian, PermissionSlip $slip, Student $student, bool $agreed): PermissionSlipAnswer
    {
        $link = FindParentChild::visibleLinks($guardian)->where('student_id', $student->id)->first();
        if ($link === null || $link->access_level !== GuardianAccess::Full) {
            throw new AuthorizationException('Only a parent with full access to the child can answer.');
        }
        if (! self::concerns($slip, $student)) {
            throw new AuthorizationException('This slip is not for this child.');
        }
        if (! $slip->isOpen()) {
            throw ValidationException::withMessages(['slip' => 'This slip is closed. Please contact the school.']);
        }

        return DB::transaction(function () use ($guardian, $slip, $student, $agreed): PermissionSlipAnswer {
            PermissionSlip::whereKey($slip->id)->lockForUpdate()->first();
            if (PermissionSlipAnswer::where('permission_slip_id', $slip->id)->where('student_id', $student->id)->exists()) {
                throw ValidationException::withMessages(['slip' => "{$student->first_name}'s answer has already been given."]);
            }

            $entryId = null;
            if ($agreed && $slip->cost_pesewas !== null) {
                $entryId = $this->adjustBalance->handle(
                    $slip->creator, $student, 'charge', Money::pesewas($slip->cost_pesewas)->plain(), mb_substr("Permission slip: {$slip->title}", 0, 140),
                )->id;
            }

            return PermissionSlipAnswer::create([
                'permission_slip_id' => $slip->id, 'student_id' => $student->id, 'guardian_id' => $guardian->id,
                'agreed' => $agreed, 'ledger_entry_id' => $entryId,
            ]);
        });
    }

    public function withdraw(User $user, PermissionSlip $slip): PermissionSlip
    {
        if ($slip->created_by !== $user->id && ! AnnouncementRules::canSendToSchool($user)) {
            throw new AuthorizationException('Only the sender or a head can withdraw this slip.');
        }
        $slip->forceFill(['withdrawn_at' => now()])->save();

        return $slip;
    }

    public static function concerns(PermissionSlip $slip, Student $student): bool
    {
        return Enrolment::current()->where('student_id', $student->id)->whereIn('stream_id', $slip->stream_ids)->exists();
    }

    /**
     * Guardian links (above contact only) of the children the slip is for.
     *
     * @return Builder<GuardianStudent>
     */
    public static function audience(PermissionSlip $slip): Builder
    {
        return GuardianStudent::where('access_level', '!=', GuardianAccess::None->value)
            ->whereIn('student_id', Enrolment::current()->whereIn('stream_id', $slip->stream_ids)->select('student_id'));
    }
}
