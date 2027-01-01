<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_orders', function (Blueprint $table) {
            $table->id();

            $table->string('code', 30)->unique();
            $table->foreignId('outlet_id')->constrained('outlets');

            $table->string('customer_name', 120);
            $table->string('phone', 20);
            $table->string('fulfillment', 10)->default('pickup'); // pickup | delivery
            $table->string('address', 500)->nullable();
            $table->string('note', 300)->nullable();

            // Salinan item saat dipesan: [{id, name, qty, price}]
            $table->json('items');
            $table->decimal('subtotal', 14, 2)->default(0);

            $table->string('status', 20)->default('baru'); // baru | diproses | selesai | dibatalkan

            $table->timestamps();

            $table->index('status');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_orders');
    }
};
