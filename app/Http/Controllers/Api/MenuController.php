<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ActiveOutlet;
use App\Models\{Category, Outlet, Product, Unit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MenuController extends Controller
{
    public function index()
    {
        $activeOutlet = ActiveOutlet::resolve(request());
        $query = Product::with(['category', 'outlets']);
        if ($activeOutlet) {
            $query->whereHas('outlets', fn ($q) => $q->where('name', $activeOutlet));
        }
        $rows = $query->orderBy('sort_order')->oldest()->orderBy('id')->get()->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'category' => $p->category?->name,
            'price' => (float) (($activeOutlet ? $p->outlets->firstWhere('name', $activeOutlet) : $p->outlets->first())?->pivot->selling_price ?? 0),
            'cost' => (float) $p->cost_price,
            'fixCost' => (float) ($p->fix_cost ?? 0),
            'active' => $p->is_active,
            'img' => $this->publicImageUrl($p->image),
            'recipe' => $p->recipe ?? [],
            'staffConsumption' => (bool) $p->staff_consumption,
            'outlets' => $p->outlets->pluck('name'),
        ]);

        return response()->json(['data' => $rows]);
    }


    public function uploadImage(Request $request)
    {
        abort_unless(request()->user()?->can('menus.image') || request()->user()?->can('menus.manage'), 403, 'Tidak memiliki izin tindakan menu ini.');
        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $path = $request->file('image')->store('products', 'public');
        return response()->json([
            'path' => $path,
            'url' => Storage::disk('public')->url($path),
        ], 201);
    }

    private function publicImageUrl(?string $image): ?string
    {
        if (!$image) return null;
        if (filter_var($image, FILTER_VALIDATE_URL)) return $image;
        if (str_starts_with($image, '/storage/')) $image = substr($image, 9);
        if (str_starts_with($image, 'storage/')) $image = substr($image, 8);
        return Storage::disk('public')->url(ltrim($image, '/'));
    }

    public function reorder(Request $request)
    {
        abort_unless(request()->user()?->can('menus.reorder') || request()->user()?->can('menus.manage'), 403, 'Tidak memiliki izin tindakan menu ini.');
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer']);

        DB::transaction(function () use ($data) {
            foreach ($data['ids'] as $position => $id) {
                Product::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        return response()->json(['success' => true]);
    }

    public function save(Request $request, string $id)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'category' => 'required|exists:categories,name',
            'price' => 'required|numeric|min:0',
            'cost' => 'required|numeric|min:0',
            'fixCost' => 'nullable|numeric|min:0',
            'active' => 'required|boolean',
            'staffConsumption' => 'nullable|boolean',
            'img' => 'nullable|string|max:255',
            'outlets' => 'required|array|min:1',
            'outlets.*' => 'exists:outlets,name',
            'recipe' => 'nullable|array',
            'recipe.*.inventory_id' => 'required|integer|exists:inventories,id',
            'recipe.*.qty' => 'required|numeric|gt:0',
            'recipe.*.unit' => 'required|string|max:20',
            'recipe.*.staff_inventory_ids' => 'nullable|array|max:10',
            'recipe.*.staff_inventory_ids.*' => 'integer|min:0', // 0 = tumbler sendiri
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
                'fix_cost' => $data['fixCost'] ?? 0,
                'is_active' => $data['active'],
                'image' => $data['img'] ?? null,
                'recipe' => $data['recipe'] ?? [],
                'staff_consumption' => $data['staffConsumption'] ?? false,
            ])->save();

            $product->outlets()->sync(
                Outlet::whereIn('name', $data['outlets'])->pluck('id')->mapWithKeys(fn ($outletId) => [
                    $outletId => ['selling_price' => $data['price'], 'is_available' => $data['active']],
                ])->all()
            );
        });

        return response()->json(['success' => true]);
    }

    public function destroy(string $id)
    {
        Product::findOrFail($id)->delete();

        return response()->json(['success' => true]);
    }
}
