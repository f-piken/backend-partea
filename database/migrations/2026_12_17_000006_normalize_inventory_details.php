<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_inventori')->constrained('inventories')->cascadeOnDelete();
            $table->foreignId('id_outlet')->constrained('outlets')->cascadeOnDelete();
            $table->decimal('stok', 14, 3)->default(0);
            $table->timestamps();
            $table->unique(['id_inventori', 'id_outlet'], 'inventory_details_item_outlet_unique');
            $table->index('id_outlet');
        });

        // Convert legacy rows (one row per outlet) into one master inventory + outlet details.
        $groups = DB::table('inventories')->orderBy('id')->get()->groupBy(fn ($r) => mb_strtolower(trim($r->name)).'|'.mb_strtolower(trim($r->category)).'|'.mb_strtolower(trim($r->unit)));
        foreach ($groups as $rows) {
            $master = $rows->first();
            foreach ($rows as $old) {
                $outletId = DB::table('outlets')->where('name', $old->outlet)->value('id');
                if (!$outletId) {
                    throw new \RuntimeException('Outlet pada data inventori lama tidak ditemukan di tabel outlets: ' . $old->outlet . '. Migrasi dihentikan agar stok tidak hilang.');
                }
                if ($outletId) {
                    DB::table('inventory_details')->updateOrInsert(
                        ['id_inventori' => $master->id, 'id_outlet' => $outletId],
                        ['stok' => (float) (DB::table('inventory_details')->where('id_inventori', $master->id)->where('id_outlet', $outletId)->value('stok') ?? 0) + (float) $old->stock, 'created_at' => now(), 'updated_at' => now()]
                    );
                }
                if ($old->id != $master->id) {
                    DB::table('stock_adjustments')->where('inventory_id', $old->id)->update(['inventory_id' => $master->id]);
                    foreach (DB::table('products')->select('id', 'recipe')->get() as $product) {
                        $recipe = is_array($product->recipe) ? $product->recipe : json_decode($product->recipe ?? '[]', true);
                        if (!is_array($recipe)) continue;
                        $changed = false;
                        foreach ($recipe as &$line) {
                            if ((string) ($line['inventory_id'] ?? '') === (string) $old->id) {
                                $line['inventory_id'] = $master->id;
                                $changed = true;
                            }
                        }
                        unset($line);
                        if ($changed) DB::table('products')->where('id', $product->id)->update(['recipe' => json_encode($recipe)]);
                    }
                    DB::table('inventories')->where('id', $old->id)->delete();
                }
            }
            DB::table('inventories')->where('id', $master->id)->update([
                'min' => $master->min, 'step' => $master->step, 'price' => $master->price,
            ]);
        }

        // Drop obsolete parallel stock tables from the earlier implementation.
        Schema::dropIfExists('stock_details');
        Schema::dropIfExists('stocks');
        Schema::table('inventories', function (Blueprint $table) {
            if (Schema::hasColumn('inventories', 'outlet')) $table->dropIndex(['outlet']);
            $drop = array_values(array_filter(['outlet', 'stock'], fn ($c) => Schema::hasColumn('inventories', $c)));
            if ($drop) $table->dropColumn($drop);
        });
    }

    public function down(): void
    {
        Schema::table('inventories', function (Blueprint $table) {
            $table->string('outlet', 150)->nullable();
            $table->decimal('stock', 12, 2)->default(0);
        });
        foreach (DB::table('inventory_details')->get() as $detail) {
            $outlet = DB::table('outlets')->where('id', $detail->id_outlet)->value('name');
            DB::table('inventories')->where('id', $detail->id_inventori)->update(['outlet' => $outlet, 'stock' => $detail->stok]);
        }
        Schema::dropIfExists('inventory_details');
    }
};
