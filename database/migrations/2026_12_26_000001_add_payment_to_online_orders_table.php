<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->string('payment_method', 10)->default('cash');   // cash | midtrans
            $table->string('payment_status', 10)->default('unpaid'); // unpaid | pending | paid | failed
            $table->string('payment_token', 40)->nullable();
            $table->string('payment_reference', 100)->nullable();
            $table->string('payment_url', 500)->nullable();
            $table->timestamp('paid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropColumn(['payment_method', 'payment_status', 'payment_token', 'payment_reference', 'payment_url', 'paid_at']);
        });
    }
};
