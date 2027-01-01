<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Inventory, InventoryDetail, Outlet, Product};
use Illuminate\Http\Request;

/** Pilihan cup karyawan yang ditampilkan kasir saat konfirmasi transaksi. */
class StaffCupController extends Controller
{
    /** Pilihan pengganti pada satu baris resep. 0 = tumbler sendiri (tidak mengurangi stok). */
    public static function options(array $ingredient): array
    {
        $ids = $ingredient['staff_inventory_ids']
            ?? (empty($ingredient['staff_inventory_id']) ? [] : [$ingredient['staff_inventory_id']]);

        return array_values(array_unique(array_map('intval', $ids)));
    }

    public function index(Request $request)
    {
        $data = $request->validate([
            'outlet' => ['required', 'string'],
            'products' => ['required', 'string', 'regex:/^\d+(,\d+)*$/'],
        ]);

        $name = $request->user()->can('outlets.all') ? $data['outlet'] : $request->user()->outlet;
        $outletId = Outlet::where('name', $name)->value('id');
        abort_unless($outletId, 422, 'Outlet tidak ditemukan.');

        $result = [];
        foreach (Product::whereIn('id', explode(',', $data['products']))->get() as $product) {
            foreach ($product->recipe ?? [] as $ingredient) {
                $options = self::options($ingredient);
                // Satu pilihan saja dipakai otomatis, tidak perlu ditanyakan.
                if (count($options) < 2) {
                    continue;
                }

                $result[] = [
                    'product_id' => $product->id,
                    'inventory_id' => (int) $ingredient['inventory_id'],
                    'options' => array_map(fn (int $id) => [
                        'id' => $id,
                        'name' => $id === 0 ? 'Tumbler sendiri' : (Inventory::find($id)?->name ?? 'Bahan terhapus'),
                        'stock' => $id === 0 ? null : (float) (InventoryDetail::where('id_inventori', $id)->where('id_outlet', $outletId)->value('stok') ?? 0),
                    ], $options),
                ];
            }
        }

        return response()->json(['data' => $result]);
    }
}
