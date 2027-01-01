<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        // Role atas mendapat semua aksi pengeluaran (catat, edit, batalkan, hapus).
        $roleIds = DB::table('roles')
            ->whereIn('name', ['Super Admin', 'Pemilik', 'Admin', 'Manager Outlet'])
            ->where('guard_name', 'web')
            ->pluck('id');

        foreach (['expenses.view', 'expenses.create', 'expenses.manage'] as $name) {
            $key = ['name' => $name, 'guard_name' => 'web'];
            if (! DB::table('permissions')->where($key)->exists()) {
                DB::table('permissions')->insert([...$key, 'created_at' => now(), 'updated_at' => now()]);
            }
            $permissionId = DB::table('permissions')->where($key)->value('id');
            foreach ($roleIds as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Sengaja dibiarkan: sebagian role mungkin sudah punya izin ini sebelumnya.
    }
};
