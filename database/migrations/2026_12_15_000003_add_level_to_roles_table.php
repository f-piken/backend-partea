<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table(config('permission.table_names.roles', 'roles'), function (Blueprint $table) {
            $table->unsignedSmallInteger('level')->default(10)->after('name')->index();
            $table->boolean('is_system')->default(false)->after('level');
        });
    }

    public function down(): void
    {
        Schema::table(config('permission.table_names.roles', 'roles'), function (Blueprint $table) {
            $table->dropIndex(['level']);
            $table->dropColumn(['level', 'is_system']);
        });
    }
};
