<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use App\Support\PermissionCatalog;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        // Seluruh izin berasal dari katalog terpusat agar UI dan backend konsisten.
        $permissions = PermissionCatalog::names();

        foreach (array_unique($permissions) as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $all = Permission::where('guard_name', 'web')->get();
        $byName = fn (array $names) => Permission::where('guard_name', 'web')
            ->whereIn('name', $names)->get();

        $definitions = [
            'Super Admin' => [
                'level' => 200, 'is_system' => true, 'permissions' => $all,
            ],
            'Pemilik' => [
                'level' => 100, 'is_system' => true, 'permissions' => $all,
            ],
            'Admin' => [
                'level' => 80, 'is_system' => true,
                'permissions' => $byName([
                    'dashboard.view', 'kasir.view', 'transactions.view', 'transactions.create',
                    'products.view', 'products.create', 'products.edit',
                    'categories.view', 'categories.create', 'categories.edit',
                    'units.view', 'units.create', 'units.edit',
                    'inventory.view', 'inventory.create', 'inventory.edit',
                    'expenses.view', 'expenses.create', 'expenses.edit', 'expenses.manage',
                    'reports.view', 'users.view',
                ]),
            ],
            'Manager Outlet' => [
                'level' => 60, 'is_system' => true,
                'permissions' => $byName([
                    'dashboard.view', 'kasir.view', 'transactions.view', 'transactions.create',
                    'products.view', 'categories.view', 'units.view',
                    'inventory.view', 'inventory.create', 'inventory.edit',
                    'expenses.view', 'expenses.create', 'expenses.manage', 'reports.view',
                ]),
            ],
            'Kasir' => [
                'level' => 30, 'is_system' => true,
                'permissions' => $byName([
                    'dashboard.view', 'kasir.view', 'kasir.create',
                    'transactions.view', 'transactions.create', 'inventory.view',
                    'expenses.view', 'expenses.create',
                ]),
            ],
            'Staff' => [
                'level' => 20, 'is_system' => true,
                'permissions' => $byName(['dashboard.view', 'inventory.view']),
            ],
        ];

        foreach ($definitions as $name => $config) {
            $role = Role::firstOrCreate([
                'name' => $name, 'guard_name' => 'web',
            ]);
            $role->forceFill([
                'level' => $config['level'],
                'is_system' => $config['is_system'],
            ])->save();
            $role->syncPermissions($config['permissions']);
        }

        // Role bawaan yang memiliki izin legacy manage tetap kompatibel dengan katalog granular.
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
        foreach ($definitions as $name => $config) {
            $role = Role::findByName($name, 'web');
            foreach ($aliases as $legacy => $granular) {
                if ($role->hasPermissionTo($legacy)) $role->givePermissionTo($granular);
            }
        }

        $registrar->forgetCachedPermissions();
    }
}
