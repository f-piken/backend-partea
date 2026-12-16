<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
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
            'Super Admin' => $all,
            'Pemilik' => $all,
            'Admin' => array_diff($all, ['users.manage', 'margin.view']),
            'Manager Outlet' => ['dashboard.view', 'reports.view', 'transactions.create', 'transactions.view', 'transactions.manage', 'expenses.manage', 'menus.manage', 'inventory.manage'],
            'Kasir' => ['dashboard.view', 'transactions.create', 'transactions.view', 'expenses.manage'],
            'Staff' => ['inventory.manage'],
        ];
        foreach ($roles as $name => $permissions) {
            Role::findOrCreate($name, 'web')->syncPermissions($permissions);
        }

        // Satu-satunya user awal. Password hanya dibuat saat akun belum ada.
        $username = env('SUPER_ADMIN_USERNAME', 'superadmin');
        $user = User::where('username', $username)->first();
        if (! $user) {
            $password = env('SUPER_ADMIN_PASSWORD') ?: Str::password(16, symbols: false);
            $user = (new User)->forceFill([
                'username' => $username,
                'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
                'email' => env('SUPER_ADMIN_EMAIL', "$username@partea.local"),
                'outlet' => 'Semua Outlet',
                'password' => $password, // otomatis di-hash
            ]);
            $user->save();
            $this->command?->warn("Super admin dibuat. Username: $username | Password: $password (catat dan segera ganti)");
        }
        $user->syncRoles('Super Admin');
    }
}
