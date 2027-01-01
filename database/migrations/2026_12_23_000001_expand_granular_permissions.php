<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        foreach (PermissionCatalog::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        // Pemilik dan Super Admin dapat melihat serta mendelegasikan seluruh izin baru.
        $allPermissions = Permission::where('guard_name', 'web')->get();
        foreach (\Spatie\Permission\Models\Role::whereIn('name', ['Super Admin', 'Pemilik'])->where('guard_name', 'web')->get() as $ownerRole) {
            $ownerRole->givePermissionTo($allPermissions);
        }

        // Kompatibilitas: role yang sebelumnya memegang izin manage tetap berfungsi.
        $aliases = [
            'kasir.view' => ['menus.view'],
            'kasir.create' => ['transactions.create'],
            'transactions.create' => ['transactions.cancel'],
            'expenses.create' => ['expenses.cancel'],
            'products.view' => ['menus.view'],
            'products.create' => ['menus.create'],
            'products.edit' => ['menus.edit','menus.price','menus.recipe','menus.image','menus.outlets','menus.status','menus.reorder'],
            'products.delete' => ['menus.delete'],
            'reports.view' => ['reports.filter.date'],
            'dashboard.view' => ['dashboard.filter.date'],
            'menus.manage' => ['menus.view','menus.create','menus.edit','menus.delete','menus.status','menus.price','menus.recipe','menus.image','menus.outlets','menus.reorder'],
            'categories.manage' => ['categories.view','categories.create','categories.edit','categories.delete'],
            'units.manage' => ['units.view','units.create','units.edit','units.delete'],
            'inventory.manage' => ['inventory.view','inventory.create','inventory.edit','inventory.delete','inventory.adjust','inventory.view.details'],
            'expenses.manage' => ['expenses.view','expenses.edit','expenses.cancel','expenses.delete','expenses.filter.date','expenses.filter.outlet'],
            'transactions.manage' => ['transactions.edit','transactions.cancel','transactions.delete','transactions.filter.date','transactions.filter.outlet','transactions.print'],
            'outlets.manage' => ['outlets.view','outlets.create','outlets.edit','outlets.delete'],
            'users.manage' => ['users.view','users.create','users.edit','users.delete','users.status','users.assign_role','roles.view','roles.create','roles.edit','roles.delete'],
            'settings.manage' => ['settings.view'],
        ];
        foreach ($aliases as $legacy => $granular) {
            $permission = Permission::where('name', $legacy)->where('guard_name', 'web')->first();
            if (!$permission) continue;
            $grants = Permission::whereIn('name', $granular)->where('guard_name', 'web')->get();
            foreach (\Spatie\Permission\Models\Role::where('guard_name', 'web')->get() as $role) {
                if ($role->hasPermissionTo($permission)) $role->givePermissionTo($grants);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Permission sengaja tidak dihapus agar rollback tidak mencabut hak role yang sudah dipakai.
    }
};
