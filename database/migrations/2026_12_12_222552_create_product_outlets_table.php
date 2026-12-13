
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_outlets', function (Blueprint $table) {
            $table->id();

            $table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();

            $table->foreignId('outlet_id')
                ->constrained('outlets')
                ->restrictOnDelete();

            $table->decimal('selling_price', 15, 2);

            $table->boolean('is_available')->default(true);

            $table->timestamps();

            $table->unique(
                ['product_id', 'outlet_id'],
                'product_outlet_unique'
            );

            $table->index('outlet_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_outlets');
    }
};
