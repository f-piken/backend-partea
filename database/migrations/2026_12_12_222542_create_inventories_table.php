<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventories', function (Blueprint $table) {
            $table->id();

            $table->string('name', 150);
            $table->string('category', 150);
            $table->string('outlet', 150);
            $table->string('unit', 20);

            $table->decimal('stock', 12, 2)->default(0);
            $table->decimal('min', 12, 2)->default(0);
            $table->decimal('step', 12, 2)->default(1);
            $table->decimal('price', 15, 2)->default(0); // harga per satuan

            $table->timestamps();

            $table->index('outlet');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventories');
    }
};