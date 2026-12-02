<?php

namespace App\Actions\Hr;

use App\Enums\PermissionKey;
use App\Models\Staff;
use App\Models\User;

/**
 * Who sees a staff file (Sprint 14, Obed's choices A and B): staff who manage HR or staff see
 * the file; only HR staff and the person themself see the private details and pay details.
 */
final class StaffFileAccess
{
    public static function canSeeFile(User $user, Staff $staff): bool
    {
        return self::isSelf($user, $staff) || $user->can(PermissionKey::HrManage->value) || $user->can(PermissionKey::StaffManage->value);
    }

    public static function canSeePrivate(User $user, Staff $staff): bool
    {
        return self::isSelf($user, $staff) || $user->can(PermissionKey::HrManage->value);
    }

    public static function canEdit(User $user): bool
    {
        return $user->can(PermissionKey::HrManage->value);
    }

    public static function isSelf(User $user, Staff $staff): bool
    {
        return $staff->user_id !== null && $staff->user_id === $user->id;
    }
}
