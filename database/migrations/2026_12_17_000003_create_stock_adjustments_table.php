<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cashier', 150)->nullable();
            $table->foreignId('inventory_id')->nullable()->constrained('inventories')->nullOnDelete();
            $table->string('outlet', 150);
            $table->string('item', 150);
            $table->decimal('quantity', 12, 2);
            $table->string('unit', 20)->nullable();
            $table->text('note');
            $table->date('date');
            $table->timestamps();
            $table->index(['outlet', 'date']);
        });
    }
    public function down(): void { Schema::dropIfExists('stock_adjustments'); }
};
