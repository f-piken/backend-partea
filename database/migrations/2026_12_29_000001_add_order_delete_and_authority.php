<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = ['orders.cancel_processed', 'orders.refund', 'orders.delete'];

    public function up(): void
    {
        Schema::table('online_orders', fn (Blueprint $table) => $table->softDeletes());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach (Role::whereIn('name', ['Super Admin', 'Pemilik'])->where('guard_name', 'web')->get() as $role) {
            $role->givePermissionTo(self::PERMISSIONS);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('online_orders', fn (Blueprint $table) => $table->dropSoftDeletes());
        Permission::whereIn('name', self::PERMISSIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
