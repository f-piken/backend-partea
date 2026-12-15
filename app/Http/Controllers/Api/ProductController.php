<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Category, Outlet, Product, Unit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    public function index()
    {
        $rows = Product::with(['category', 'outlets'])->latest()->get()->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'category' => $p->category?->name,
            'price' => (float) ($p->outlets->first()?->pivot->selling_price ?? 0),
            'cost' => (float) $p->cost_price,
            'active' => $p->is_active,
            'img' => $this->publicImageUrl($p->image),
            'recipe' => $p->recipe ?? [],
            'outlets' => $p->outlets->pluck('name'),
        ]);

        return response()->json(['data' => $rows]);
    }

    public function save(Request $request, string $id)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'category' => 'required|exists:categories,name',
            'price' => 'required|numeric|min:0',
            'cost' => 'required|numeric|min:0',
            'active' => 'required|boolean',
            'img' => 'nullable|string|max:255',
            'outlets' => 'required|array|min:1',
            'outlets.*' => 'exists:outlets,name',
            'recipe' => 'nullable|array',
            'recipe.*.inventory_id' => 'required|integer|exists:inventories,id',
            'recipe.*.qty' => 'required|numeric|gt:0',
            'recipe.*.unit' => 'required|string|max:20',
        ]);

        DB::transaction(function () use ($data, $id) {
            $product = Product::find($id) ?? (new Product)->forceFill([
                'id' => $id,
                'sku' => "MNU-$id",
                'unit_id' => Unit::firstOrCreate(['abbreviation' => 'pcs'], ['name' => 'Pieces'])->id,
            ]);

            $product->fill([
                'name' => $data['name'],
                'category_id' => Category::where('name', $data['category'])->value('id'),
                'cost_price' => $data['cost'],
                'is_active' => $data['active'],
                'image' => $data['img'] ?? null,
                'recipe' => $data['recipe'] ?? [],
            ])->save();

            $product->outlets()->sync(
                Outlet::whereIn('name', $data['outlets'])->pluck('id')->mapWithKeys(fn ($outletId) => [
                    $outletId => ['selling_price' => $data['price'], 'is_available' => $data['active']],
                ])->all()
            );
        });

        return response()->json(['success' => true]);
    }

    private function publicImageUrl(?string $image): ?string
    {
        if (!$image) return null;
        if (filter_var($image, FILTER_VALIDATE_URL)) return $image;
        return Storage::disk('public')->url(ltrim($image, '/'));
    }

    public function destroy(string $id)
    {
        Product::findOrFail($id)->delete();

        return response()->json(['success' => true]);
    }
}