<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('inventories', function (Blueprint $table) {
            if (!Schema::hasColumn('inventories', 'user_id')) $table->foreignId('user_id')->nullable()->after('id')->constrained('users')->nullOnDelete();
            if (!Schema::hasColumn('inventories', 'cashier')) $table->string('cashier', 150)->nullable()->after('user_id');
        });
    }
    public function down(): void {
        Schema::table('inventories', function (Blueprint $table) {
            if (Schema::hasColumn('inventories', 'cashier')) $table->dropColumn('cashier');
            if (Schema::hasColumn('inventories', 'user_id')) $table->dropConstrainedForeignId('user_id');
        });
    }
};
