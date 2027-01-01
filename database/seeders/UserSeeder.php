<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $users = [
            [
                'username' => 'superadmin',
                'name' => 'Super Administrator',
                'role' => 'Super Admin',
                'outlet' => 'Semua Outlet',
                'password' => env('PARTEA_SUPER_ADMIN_PASSWORD', 'ChangeMe123!'),
            ],
            [
                'username' => 'budi',
                'name' => 'Budi Santoso',
                'role' => 'Pemilik',
                'outlet' => 'Semua Outlet',
                'password' => 'password123',
            ],
            [
                'username' => 'rina',
                'name' => 'Rina',
                'role' => 'Kasir',
                'outlet' => 'Outlet Pusat',
                'password' => 'password123',
            ],
            [
                'username' => 'andi',
                'name' => 'Andi',
                'role' => 'Kasir',
                'outlet' => 'Outlet Surabaya',
                'password' => 'password123',
            ],
        ];

        foreach ($users as $data) {
            $role = Role::where('name', $data['role'])
                ->where('guard_name', 'web')->first();

            if (!$role) {
                throw new \RuntimeException("Role {$data['role']} belum tersedia. Jalankan RoleSeeder terlebih dahulu.");
            }

            $user = User::firstOrNew(['username' => $data['username']]);
            $user->name = $data['name'];
            $user->outlet = $data['outlet'];
            $user->email = $data['username'] . '@partea.local';
            $user->password = Hash::make($data['password']);
            $user->is_active = true;
            $user->save();
            $user->syncRoles([$role]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
