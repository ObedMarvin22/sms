<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Online admissions (Sprint 11) add the `admissions.manage` permission. New schools get it
     * through their default roles; this grants it once to existing schools' proprietor,
     * headteacher and administrator roles (SeedDefaultRoles never changes an existing role,
     * because a school may have edited it). A school can take it away again under Roles.
     */
    public function up(): void
    {
        $permissionId = DB::table('permissions')->where(['name' => 'admissions.manage', 'guard_name' => 'web'])->value('id')
            ?? DB::table('permissions')->insertGetId(['name' => 'admissions.manage', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);

        $roles = DB::table('roles')->whereIn('name', ['proprietor', 'headteacher', 'administrator'])->where('guard_name', 'web')->pluck('id');
        foreach ($roles as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $permissionId = DB::table('permissions')->where(['name' => 'admissions.manage', 'guard_name' => 'web'])->value('id');
        if ($permissionId !== null) {
            DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
