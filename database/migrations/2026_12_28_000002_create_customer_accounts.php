<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sengaja terpisah dari tabel users: akun customer tidak pernah bisa mengakses rute staf.
        Schema::create('customer_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('phone', 20)->unique();
            $table->string('password');
            $table->integer('points')->default(0);
            $table->timestamps();
        });

        Schema::create('customer_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::table('online_orders', function (Blueprint $table) {
            $table->foreignId('customer_account_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('discount', 12, 2)->default(0);
            $table->unsignedInteger('points_used')->default(0);
        });

        Schema::create('point_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_order_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // earn | redeem | refund
            $table->integer('points');
            $table->timestamps();
            $table->unique(['online_order_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('point_entries');
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_account_id');
            $table->dropColumn(['discount', 'points_used']);
        });
        Schema::dropIfExists('customer_tokens');
        Schema::dropIfExists('customer_accounts');
    }
};
