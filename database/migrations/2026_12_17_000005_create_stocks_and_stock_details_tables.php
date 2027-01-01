<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('category', 150)->default('Tambahan');
            $table->string('unit', 20);
            $table->decimal('total_stock', 14, 2)->default(0);
            $table->decimal('min', 12, 2)->default(0);
            $table->decimal('step', 12, 2)->default(1);
            $table->decimal('price', 15, 2)->default(0);
            $table->timestamps();
            $table->unique(['name', 'category', 'unit'], 'stocks_name_category_unit_unique');
        });

        Schema::create('stock_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_id')->constrained('stocks')->cascadeOnDelete();
            // Keep the existing inventory row as a compatibility reference for recipes and adjustments.
            $table->foreignId('inventory_id')->unique()->constrained('inventories')->cascadeOnDelete();
            $table->string('outlet', 150);
            $table->decimal('stock', 14, 2)->default(0);
            $table->timestamps();
            $table->index('outlet');
        });

        // Migrate existing per-outlet inventory rows into the normalized parent/detail structure.
        DB::table('inventories')->orderBy('id')->chunk(200, function ($rows) {
            foreach ($rows as $inventory) {
                $stockId = DB::table('stocks')->where('name', $inventory->name)
                    ->where('category', $inventory->category)->where('unit', $inventory->unit)->value('id');
                if (!$stockId) {
                    $stockId = DB::table('stocks')->insertGetId([
                        'name' => $inventory->name, 'category' => $inventory->category, 'unit' => $inventory->unit,
                        'total_stock' => 0, 'min' => $inventory->min, 'step' => $inventory->step,
                        'price' => $inventory->price, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                DB::table('stock_details')->insert([
                    'stock_id' => $stockId, 'inventory_id' => $inventory->id, 'outlet' => $inventory->outlet,
                    'stock' => $inventory->stock, 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('stocks')->where('id', $stockId)->increment('total_stock', $inventory->stock);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_details');
        Schema::dropIfExists('stocks');
    }
};
