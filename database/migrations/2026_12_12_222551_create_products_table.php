<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();

            $table->foreignId('category_id')
                ->constrained('categories')
                ->restrictOnDelete();

            $table->foreignId('unit_id')
                ->constrained('units')
                ->restrictOnDelete();

            $table->string('sku', 50)->unique();
            $table->string('barcode', 100)->nullable()->unique();

            $table->string('name', 150);
            $table->text('description')->nullable();

            $table->decimal('cost_price', 15, 2)->default(0);

            $table->string('image')->nullable();

            // Bahan per porsi: [{inventory_id, qty, unit}]
            $table->json('recipe')->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();
            $table->softDeletes();

            $table->index('name');
            $table->index('category_id');
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};