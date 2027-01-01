<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->string('item');
            $t->string('category');
            $t->string('qty')->nullable();
            $t->string('vendor')->nullable();
            $t->string('source');
            $t->date('date');
            $t->decimal('amount', 15, 2);
            $t->timestamps();
        });
        Schema::create('transactions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->json('data');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('transactions');
    }
};
