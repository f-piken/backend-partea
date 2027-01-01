<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { if (!Schema::hasColumn('products','staff_consumption')) Schema::table('products', fn(Blueprint $table) => $table->boolean('staff_consumption')->default(false)->after('recipe')); }
 public function down(): void { if (Schema::hasColumn('products','staff_consumption')) Schema::table('products', fn(Blueprint $table) => $table->dropColumn('staff_consumption')); }
};
