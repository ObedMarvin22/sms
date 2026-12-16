<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Inventory and stores (Sprint 17) adds `stores.manage` (items, stock, counter sales, issuing),
     * `stores.request` (asking the store for items) and `stores.approve` (approving those requests),
     * and the Storekeeper role. New schools get them through their default roles; this adds them
     * once to existing schools. Schools can change them under Roles.
     */
    private const GRANTS = [
        'stores.manage' => ['proprietor', 'administrator', 'bursar', 'storekeeper'],
        'stores.request' => ['proprietor', 'headteacher', 'administrator', 'bursar', 'class_teacher', 'subject_teacher', 'house_master', 'storekeeper'],
        'stores.approve' => ['proprietor', 'headteacher', 'administrator'],
    ];

    public function up(): void
    {
        foreach (DB::table('schools')->pluck('id') as $schoolId) {
            if (! DB::table('roles')->where(['name' => 'storekeeper', 'guard_name' => 'web', 'school_id' => $schoolId])->exists()) {
                DB::table('roles')->insert(['name' => 'storekeeper', 'guard_name' => 'web', 'school_id' => $schoolId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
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
        $roles = DB::table('roles')->where(['name' => 'storekeeper', 'guard_name' => 'web'])->pluck('id');
        DB::table('model_has_roles')->whereIn('role_id', $roles)->delete();
        DB::table('roles')->whereIn('id', $roles)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
