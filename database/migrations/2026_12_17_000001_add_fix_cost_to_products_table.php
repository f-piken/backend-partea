<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'fix_cost')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('fix_cost', 15, 2)->default(0)->after('cost_price');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'fix_cost')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('fix_cost');
            });
        }
    }
};
