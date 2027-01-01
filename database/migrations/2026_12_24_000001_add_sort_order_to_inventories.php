<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('inventories', fn (Blueprint $t) => $t->unsignedInteger('sort_order')->default(0));

        // Urutan awal mengikuti urutan lama (berdasarkan nama).
        foreach (DB::table('inventories')->orderBy('name')->pluck('id') as $position => $id) {
            DB::table('inventories')->where('id', $id)->update(['sort_order' => $position + 1]);
        }
    }

    public function down(): void
    {
        Schema::table('inventories', fn (Blueprint $t) => $t->dropColumn('sort_order'));
    }
};
