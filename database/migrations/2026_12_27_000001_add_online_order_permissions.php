<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $view = Permission::findOrCreate('orders.view', 'web');
        $manage = Permission::findOrCreate('orders.manage', 'web');

        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name');
            $owner = in_array($role->name, ['Super Admin', 'Pemilik'], true);

            // Peran yang sudah memakai kasir otomatis bisa melihat dan memproses pesanan.
            if ($owner || $names->intersect(['kasir.view', 'kasir.create', 'transactions.create'])->isNotEmpty()) {
                $role->givePermissionTo($view);
                $role->givePermissionTo($manage);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', ['orders.view', 'orders.manage'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
