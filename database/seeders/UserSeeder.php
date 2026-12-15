<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['budi', 'Budi Santoso', 'Pemilik', 'Semua Outlet'],
            ['rina', 'Rina', 'Kasir', 'Outlet Pusat'],
            ['andi', 'Andi', 'Kasir', 'Outlet Surabaya'],
        ];
        foreach ($users as [$username, $name, $role, $outlet]) {
            $user = User::where('username', $username)->first() ?? new User;
            $user->forceFill([
                'username' => $username, 'name' => $name, 'role' => $role, 'outlet' => $outlet,
                'email' => "$username@partea.local", 'password' => Hash::make('password123'),
            ])->save();
        }
    }
}
