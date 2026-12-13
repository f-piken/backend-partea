<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Product;
use App\Models\Category;
use App\Models\Unit;
use App\Models\Outlet;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $outlets = Outlet::all();

        if ($outlets->isEmpty()) {
            $this->command->warn(
                'Belum ada outlet. Buat outlet terlebih dahulu.'
            );

            return;
        }

        $products = [
            [
                'sku' => 'PRD001',
                'barcode' => '8991002100010',
                'name' => 'Susu SGM',
                'description' => 'Susu formula',
                'category' => 'Minuman',
                'unit' => 'Pcs',
                'cost_price' => 12000,
                'selling_price' => 15000,
            ],
            [
                'sku' => 'PRD002',
                'barcode' => '8998866200010',
                'name' => 'Indomie Goreng',
                'description' => 'Mi instan goreng',
                'category' => 'Makanan',
                'unit' => 'Pcs',
                'cost_price' => 2800,
                'selling_price' => 3500,
            ],
            [
                'sku' => 'PRD003',
                'barcode' => '8996001600010',
                'name' => 'Air Mineral',
                'description' => 'Air mineral kemasan',
                'category' => 'Minuman',
                'unit' => 'Pcs',
                'cost_price' => 2500,
                'selling_price' => 4000,
            ],
        ];

        foreach ($products as $item) {

            $category = Category::firstOrCreate([
                'name' => $item['category'],
            ]);

            $unit = Unit::firstOrCreate([
                'name' => $item['unit'],
            ]);

            $product = Product::updateOrCreate(
                ['sku' => $item['sku']],
                [
                    'category_id' => $category->id,
                    'unit_id' => $unit->id,
                    'barcode' => $item['barcode'],
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'cost_price' => $item['cost_price'],
                    'is_active' => true,
                ]
            );

            foreach ($outlets as $outlet) {
                $product->outlets()->syncWithoutDetaching([
                    $outlet->id => [
                        'selling_price' => $item['selling_price'],
                        'is_available' => true,
                    ],
                ]);
            }
        }
    }
}
