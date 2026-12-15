<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Spatie melarang kolom bernama "role"; token sekarang dikelola Sanctum.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['api_token']);
            $t->dropColumn(['role', 'api_token']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 30)->default('Kasir');
            $t->string('api_token', 64)->nullable()->unique();
        });
    }
};
