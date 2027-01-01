<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('payment_proofs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('transaction_id')->nullable()->index();
            $t->unsignedBigInteger('user_id');
            $t->string('outlet')->nullable();
            $t->string('path');
            $t->timestamp('file_deleted_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_proofs');
    }
};
