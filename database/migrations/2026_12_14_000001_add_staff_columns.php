<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('username', 50)->nullable()->unique();
            $t->string('role', 30)->default('Kasir');
            $t->string('outlet', 150)->default('Outlet Pusat');
            $t->string('api_token', 64)->nullable()->unique();
        });
        Schema::table('expenses', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('cashier')->nullable();
            $t->string('outlet')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $t) {
            $t->dropConstrainedForeignId('user_id');
            $t->dropColumn(['cashier', 'outlet']);
        });
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['username', 'role', 'outlet', 'api_token']);
        });
    }
};
