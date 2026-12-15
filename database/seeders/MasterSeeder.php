<?php

namespace Database\Seeders;

use App\Models\{Category, Inventory, Outlet, Unit};
use Illuminate\Database\Seeder;

class MasterSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['PST' => 'Outlet Pusat', 'SBY' => 'Outlet Surabaya'] as $code => $name) {
            Outlet::firstOrCreate(['code' => $code], ['name' => $name]);
        }
        foreach (['Kopi', 'Non-Kopi', 'Makanan'] as $name) {
            Category::firstOrCreate(['name' => $name]);
        }
        foreach (['kg' => 'Kilogram', 'gr' => 'Gram', 'liter' => 'Liter', 'pcs' => 'Pieces'] as $abbr => $name) {
            Unit::firstOrCreate(['abbreviation' => $abbr], ['name' => $name]);
        }
        $stocks = [
            ['Biji Kopi Arabika', 'Kopi', 4.5, 2, 'kg', 1, 'Outlet Pusat'],
            ['Susu UHT Full Cream', 'Dairy', 6, 10, 'liter', 2, 'Outlet Pusat'],
            ['Gula Aren Cair', 'Pemanis', 1.2, 2, 'liter', 1, 'Outlet Surabaya'],
        ];
        foreach ($stocks as [$name, $category, $stock, $min, $unit, $step, $outlet]) {
            Inventory::firstOrCreate(compact('name', 'outlet'), compact('category', 'stock', 'min', 'unit', 'step'));
        }
    }
}
