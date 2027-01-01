<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $t) {
            $t->string('status', 20)->default('Selesai');
            $t->string('cancelled_by')->nullable();
            $t->timestamp('cancelled_at')->nullable();
        });

        // Izinkan Kasir (serta Pemilik & Super Admin) melihat, mencatat, dan membatalkan pengeluaran.
        // Permission role lain tidak diubah.
        $roleIds = DB::table('roles')
            ->whereIn('name', ['Kasir', 'Pemilik', 'Super Admin'])
            ->where('guard_name', 'web')
            ->pluck('id');

        foreach (['expenses.view', 'expenses.create'] as $name) {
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
        Schema::table('expenses', function (Blueprint $t) {
            $t->dropColumn(['status', 'cancelled_by', 'cancelled_at']);
        });
    }
};
