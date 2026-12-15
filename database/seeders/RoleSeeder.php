<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\{Permission, Role};
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = [
            'dashboard.view', 'reports.view', 'logs.view', 'settings.manage', 'users.manage', 'outlets.all', 'margin.view',
            'transactions.create', 'transactions.view', 'transactions.manage', 'expenses.manage',
            'menus.manage', 'categories.manage', 'units.manage', 'outlets.manage', 'inventory.manage',
        ];
        foreach ($all as $name) {
            Permission::findOrCreate($name, 'web');
        }

        $roles = [
            'Super Admin' => [100, $all],
            'Pemilik' => [100, $all],
            'Admin' => [80, array_diff($all, ['margin.view'])],
            'Manager Outlet' => [60, ['dashboard.view', 'reports.view', 'transactions.create', 'transactions.view', 'transactions.manage', 'expenses.manage', 'menus.manage', 'inventory.manage']],
            'Kasir' => [20, ['dashboard.view', 'transactions.create', 'transactions.view', 'expenses.manage']],
            'Staff' => [20, ['inventory.manage']],
        ];
        foreach ($roles as $name => [$level, $permissions]) {
            $role = Role::findOrCreate($name, 'web');
            $role->forceFill(['level' => $level, 'is_system' => true])->save();
            $role->syncPermissions($permissions);
        }

        $users = [
            ['budi', 'Budi Santoso', 'Pemilik', 'Semua Outlet'],
            ['rina', 'Rina', 'Kasir', 'Outlet Pusat'],
            ['andi', 'Andi', 'Kasir', 'Outlet Surabaya'],
        ];
        foreach ($users as [$username, $name, $role, $outlet]) {
            $user = User::where('username', $username)->first() ?? new User;
            $user->forceFill([
                'username' => $username, 'name' => $name, 'outlet' => $outlet,
                'email' => "$username@partea.local", 'password' => 'password123', // otomatis di-hash
            ])->save();
            $user->syncRoles($role);
        }
    }
}
