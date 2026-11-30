<?php

namespace App\Actions\Pickup;

use App\Actions\ParentApp\FindParentChild;
use App\Enums\GuardianAccess;
use App\Enums\PickupPersonStatus;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\PickupPerson;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may manage pickup persons (Sprint 8): a guardian with full access to the child. Every
 * guardian who sees a child in the app also sees who may collect them, and is told of changes.
 */
final class PickupRules
{
    /**
     * Children this guardian may add or remove pickup persons for (full access).
     *
     * @return list<int>
     */
    public static function managedChildIds(Guardian $guardian): array
    {
        return array_values(array_map(intval(...), FindParentChild::visibleLinks($guardian)
            ->where('access_level', GuardianAccess::Full->value)->pluck('student_id')->all()));
    }

    /**
     * Pickup persons (not removed) for any child the guardian sees.
     *
     * @return Builder<PickupPerson>
     */
    public static function visibleTo(Guardian $guardian): Builder
    {
        return PickupPerson::with(['links.student', 'guardian'])
            ->where('status', '!=', PickupPersonStatus::Removed->value)
            ->whereHas('links', fn ($links) => $links->whereIn('student_id', FindParentChild::visibleLinks($guardian)->select('student_id')));
    }

    public static function mayManage(Guardian $guardian, PickupPerson $person): bool
    {
        return $person->links()->whereIn('student_id', self::managedChildIds($guardian))->exists();
    }

    /**
     * Every guardian (above contact only) of the given children: told of any pickup change.
     *
     * @param  list<int>  $studentIds
     * @return list<int> guardian ids
     */
    public static function guardiansOf(array $studentIds): array
    {
        return array_values(array_unique(array_map(intval(...), GuardianStudent::whereIn('student_id', $studentIds)
            ->where('access_level', '!=', GuardianAccess::None->value)->pluck('guardian_id')->all())));
    }
}
