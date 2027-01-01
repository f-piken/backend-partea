<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ActiveOutlet;
use App\Models\{Category, Outlet, Product, Unit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    public function index()
    {
        $hasAny = fn (array $permissions) => collect($permissions)->contains(fn ($p) => request()->user()?->can($p));
        $canManageMenu = $hasAny(['menus.view','menus.create','menus.edit','menus.delete','menus.status','menus.price','menus.recipe','menus.image','menus.outlets','menus.reorder','menus.manage']);
        // Kasir boleh membaca daftar produk tanpa akses ke halaman Produk & Menu.
        abort_unless($canManageMenu || $hasAny(['kasir.view','kasir.create','transactions.create']), 403, 'Tidak memiliki izin melihat menu.');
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

        // Modal dan resep tidak dikirim ke user yang hanya punya akses kasir.
        if (! $canManageMenu) {
            $rows = $rows->map(fn (array $row) => collect($row)->except(['cost', 'fixCost', 'recipe'])->all());
        }

        return response()->json(['data' => $rows]);
    }

    public function save(Request $request, string $id)
    {
        $exists = Product::whereKey($id)->exists();
        $permission = $exists ? ['menus.edit', 'menus.price', 'menus.recipe', 'menus.image', 'menus.outlets', 'menus.manage'] : ['menus.create', 'menus.manage'];
        abort_unless(collect($permission)->contains(fn ($p) => $request->user()?->can($p)), 403, 'Tidak memiliki izin menyimpan menu.');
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

        $user = $request->user();

        if ($exists) {
            $current = Product::with('outlets')->findOrFail($id);
            $currentOutletNames = $current->outlets->pluck('name')->sort()->values()->all();
            $requestedOutletNames = collect($data['outlets'])->sort()->values()->all();
            if (! $user->can('outlets.all')) {
                abort_unless($currentOutletNames === $requestedOutletNames, 403, 'Anda tidak dapat mengubah pemasangan outlet menu.');
            }
            $can = fn (string $permission) => $request->user()?->can($permission) || $request->user()?->can('menus.manage');
            $baseChanged = $current->name !== $data['name']
                || (string) $current->category?->name !== (string) $data['category']
                || (float) $current->cost_price !== (float) $data['cost']
                || (float) ($current->fix_cost ?? 0) !== (float) ($data['fixCost'] ?? 0)
                || (bool) $current->staff_consumption !== (bool) ($data['staffConsumption'] ?? false);
            abort_unless(! $baseChanged || $can('menus.edit'), 403, 'Tidak memiliki izin mengedit data dasar menu.');
            $activeOutletName = $request->user()->can('outlets.all') ? ActiveOutlet::resolve($request) : $request->user()->outlet;
            $currentPrice = (float) (($activeOutletName ? $current->outlets->firstWhere('name', $activeOutletName) : $current->outlets->first())?->pivot->selling_price ?? 0);
            abort_unless($currentPrice === (float) $data['price'] || $can('menus.price'), 403, 'Tidak memiliki izin mengubah harga menu.');
            abort_unless(($current->recipe ?? []) == ($data['recipe'] ?? []) || $can('menus.recipe'), 403, 'Tidak memiliki izin mengubah resep menu.');
            abort_unless(($current->image ?? null) === ($data['img'] ?? null) || $can('menus.image'), 403, 'Tidak memiliki izin mengubah gambar menu.');
            abort_unless($current->outlets->pluck('name')->sort()->values()->all() === collect($data['outlets'])->sort()->values()->all() || $can('menus.outlets'), 403, 'Tidak memiliki izin mengubah outlet menu.');
            abort_unless((bool) $current->is_active === (bool) $data['active'] || $can('menus.status'), 403, 'Tidak memiliki izin mengubah status menu.');
        } else {
            $allowedOutlet = ActiveOutlet::resolve($request) ?? $user->outlet;
            if (! $user->can('menus.outlets') && ! $user->can('menus.manage')) {
                abort_unless(count(array_diff($data['outlets'], [$allowedOutlet])) === 0, 403, 'Izin Anda hanya dapat membuat menu pada outlet aktif.');
            } elseif (! $user->can('outlets.all')) {
                abort_unless(count(array_diff($data['outlets'], [$user->outlet])) === 0, 403, 'Anda hanya dapat memasangkan menu ke outlet akun Anda.');
            }
        }

        DB::transaction(function () use ($data, $id, $request) {
            $product = Product::find($id) ?? (new Product)->forceFill([
                'id' => $id,
                'sku' => "MNU-$id",
                'unit_id' => Unit::firstOrCreate(['abbreviation' => 'pcs'], ['name' => 'Pieces'])->id,
            ]);

            // Menu baru ditempatkan paling bawah agar urutan tetap berdasarkan yang pertama masuk.
            if (! $product->exists) {
                $product->sort_order = ((int) Product::max('sort_order')) + 1;
            }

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

            $user = $request->user();
            if (! $product->wasRecentlyCreated && ! $user->can('menus.outlets') && ! $user->can('menus.manage')) {
                // Perubahan harga oleh petugas outlet hanya menyentuh outlet yang ditugaskan.
                if ($user->can('menus.price') || $user->can('menus.manage')) {
                    $selectedOutletName = $user->can('outlets.all') ? ActiveOutlet::resolve($request) : $user->outlet;
                    $outlet = Outlet::where('name', $selectedOutletName)->where('is_active', true)->first();
                    if ($outlet) $product->outlets()->updateExistingPivot($outlet->id, ['selling_price' => $data['price']]);
                    else abort_unless((float) ($product->outlets->first()?->pivot->selling_price ?? 0) === (float) $data['price'], 422, 'Pilih satu outlet untuk mengubah harga menu.');
                }
            } else {
                $existingOutlets = $product->outlets()->get()->keyBy('id');
                $sync = [];
                foreach (Outlet::whereIn('name', $data['outlets'])->where('is_active', true)->get() as $outlet) {
                    $existing = $existingOutlets->get($outlet->id);
                    $sync[$outlet->id] = [
                        'selling_price' => ($product->wasRecentlyCreated || $user->can('menus.price') || $user->can('menus.manage'))
                            ? (float) $data['price'] : (float) ($existing?->pivot->selling_price ?? $data['price']),
                        'is_available' => $existing ? (bool) $existing->pivot->is_available : (bool) $data['active'],
                    ];
                }
                $product->outlets()->sync($sync);
            }
        });

        return response()->json(['success' => true]);
    }


    public function updateStatus(Request $request, string $id)
    {
        abort_unless($request->user()?->can('menus.status') || $request->user()?->can('menus.manage'), 403, 'Tidak memiliki izin mengubah status menu.');
        $data = $request->validate(['active' => 'required|boolean']);
        $product = Product::findOrFail($id);
        if ($request->user()->can('outlets.all')) {
            $product->is_active = $data['active'];
            $product->save();
            foreach ($product->outlets as $outlet) {
                $product->outlets()->updateExistingPivot($outlet->id, ['is_available' => $data['active']]);
            }
        } else {
            $outlet = Outlet::where('name', ActiveOutlet::resolve($request))->where('is_active', true)->firstOrFail();
            abort_unless($product->outlets()->where('outlets.id', $outlet->id)->exists(), 403, 'Menu tidak tersedia pada outlet akun Anda.');
            $product->outlets()->updateExistingPivot($outlet->id, ['is_available' => $data['active']]);
        }
        return response()->json(['success' => true]);
    }

    public function bulkUpdateOutlets(Request $request)
    {
        abort_unless($request->user()?->can('menus.outlets') || $request->user()?->can('menus.manage'), 403, 'Tidak memiliki izin mengatur outlet menu.');
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'required|integer|distinct|exists:products,id',
            'outlets' => 'required|array|min:1',
            'outlets.*' => 'required|string|distinct|exists:outlets,name',
        ]);

        $user = $request->user();
        if (! $user->can('outlets.all')) {
            abort_unless(
                count(array_diff($data['outlets'], [$user->outlet])) === 0,
                403,
                'Kamu hanya dapat mengatur outlet akunmu.'
            );
        }

        $outletIds = Outlet::whereIn('name', $data['outlets'])
            ->where('is_active', true)
            ->pluck('id');

        abort_unless($outletIds->count() === count($data['outlets']), 422, 'Salah satu outlet tidak aktif atau tidak ditemukan.');

        DB::transaction(function () use ($data, $outletIds, $user) {
            $productsQuery = Product::with('outlets')->whereIn('id', $data['ids']);
            if (! request()->user()->can('outlets.all')) {
                $productsQuery->whereHas('outlets', fn ($q) => $q->where('name', request()->user()->outlet));
            }
            $products = $productsQuery->get();
            abort_unless($products->count() === count($data['ids']), 404, 'Sebagian menu tidak ditemukan.');

            foreach ($products as $product) {
                $existing = $product->outlets->keyBy('id');
                $fallbackPrice = (float) ($product->outlets->first()?->pivot->selling_price ?? 0);
                $sync = [];

                foreach ($outletIds as $outletId) {
                    $current = $existing->get($outletId);
                    $sync[$outletId] = [
                        'selling_price' => $current
                            ? (float) $current->pivot->selling_price
                            : $fallbackPrice,
                        'is_available' => $current
                            ? (bool) $current->pivot->is_available
                            : (bool) $product->is_active,
                    ];
                }

                if ($user->can('outlets.all')) $product->outlets()->sync($sync);
                else $product->outlets()->syncWithoutDetaching($sync);
            }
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
        abort_unless(request()->user()?->can('menus.delete') || request()->user()?->can('menus.manage'), 403, 'Tidak memiliki izin menghapus menu.');
        Product::findOrFail($id)->delete();

        return response()->json(['success' => true]);
    }
}