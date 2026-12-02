<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Payroll (Sprint 15) adds `payroll.manage` (the proprietor and bursar) and `payroll.approve`
     * (the proprietor). New schools get them through their default roles; this
     * grants them once to existing schools' roles (SeedDefaultRoles never changes an existing
     * role, because a school may have edited it). A school can change them under Roles.
     */
    private const GRANTS = [
        'payroll.manage' => ['proprietor', 'bursar'],
        'payroll.approve' => ['proprietor'],
    ];

    public function up(): void
    {
        foreach (self::GRANTS as $name => $roles) {
            $permissionId = DB::table('permissions')->where(['name' => $name, 'guard_name' => 'web'])->value('id')
                ?? DB::table('permissions')->insertGetId(['name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            foreach (DB::table('roles')->whereIn('name', $roles)->where('guard_name', 'web')->pluck('id') as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_keys(self::GRANTS) as $name) {
            $permissionId = DB::table('permissions')->where(['name' => $name, 'guard_name' => 'web'])->value('id');
            if ($permissionId !== null) {
                DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
                DB::table('permissions')->where('id', $permissionId)->delete();
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
