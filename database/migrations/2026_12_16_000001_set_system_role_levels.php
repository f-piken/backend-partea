<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        $levels = ['Super Admin' => 200, 'Pemilik' => 100, 'Admin' => 80, 'Manager Outlet' => 60, 'Kasir' => 30, 'Staff' => 20];

        foreach ($levels as $name => $level) {
            DB::table(config('permission.table_names.roles', 'roles'))
                ->where('name', $name)->where('guard_name', 'web')
                ->update(['level' => $level, 'is_system' => true]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {}
};
