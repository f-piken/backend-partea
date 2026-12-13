<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    // Menampilkan daftar produk
    public function index(Request $request)
    {
        $query = Product::with([
            'category',
            'unit',
            'outlets',
        ]);

        // Pencarian nama, SKU, atau barcode
        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%")
                  ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        // Filter kategori
        if ($request->filled('category_id')) {
            $query->where(
                'category_id',
                $request->category_id
            );
        }

        // Filter outlet
        if ($request->filled('outlet_id')) {
            $outletId = $request->outlet_id;

            $query->whereHas('outlets', function ($q) use ($outletId) {
                $q->where('outlets.id', $outletId)
                  ->where('product_outlets.is_available', true);
            });
        }

        // Filter status
        if ($request->has('is_active')) {
            $query->where(
                'is_active',
                $request->boolean('is_active')
            );
        }

        $products = $query
            ->latest()
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'success' => true,
            'message' => 'Data produk berhasil diambil',
            'data' => $products,
        ]);
    }

    // Menampilkan detail produk
    public function show($id)
    {
        $product = Product::with([
            'category',
            'unit',
            'outlets',
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $product,
        ]);
    }

    // Menambahkan produk
    public function store(Request $request)
    {
        $validated = $request->validate([
            'category_id' => [
                'required',
                'exists:categories,id',
            ],
            'unit_id' => [
                'required',
                'exists:units,id',
            ],
            'sku' => [
                'required',
                'string',
                'max:50',
                'unique:products,sku',
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:100',
                'unique:products,barcode',
            ],
            'name' => [
                'required',
                'string',
                'max:150',
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'cost_price' => [
                'required',
                'numeric',
                'min:0',
            ],
            'image' => [
                'nullable',
                'string',
                'max:255',
            ],
            'is_active' => [
                'sometimes',
                'boolean',
            ],
            'outlets' => [
                'required',
                'array',
                'min:1',
            ],
            'outlets.*.outlet_id' => [
                'required',
                'integer',
                'distinct',
                'exists:outlets,id',
            ],
            'outlets.*.selling_price' => [
                'required',
                'numeric',
                'min:0',
            ],
            'outlets.*.is_available' => [
                'sometimes',
                'boolean',
            ],
        ]);

        $product = DB::transaction(function () use ($validated) {

            $product = Product::create([
                'category_id' => $validated['category_id'],
                'unit_id' => $validated['unit_id'],
                'sku' => $validated['sku'],
                'barcode' => $validated['barcode'] ?? null,
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'cost_price' => $validated['cost_price'],
                'image' => $validated['image'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $outlets = [];

            foreach ($validated['outlets'] as $outlet) {
                $outlets[$outlet['outlet_id']] = [
                    'selling_price' => $outlet['selling_price'],
                    'is_available' => $outlet['is_available'] ?? true,
                ];
            }

            $product->outlets()->sync($outlets);

            return $product;
        });

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil ditambahkan',
            'data' => $product->load([
                'category',
                'unit',
                'outlets',
            ]),
        ], 201);
    }

    // Mengubah produk
    public function update(Request $request, $id)
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'category_id' => [
                'sometimes',
                'exists:categories,id',
            ],
            'unit_id' => [
                'sometimes',
                'exists:units,id',
            ],
            'sku' => [
                'sometimes',
                'string',
                'max:50',
                Rule::unique('products', 'sku')->ignore($product->id),
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('products', 'barcode')->ignore($product->id),
            ],
            'name' => [
                'sometimes',
                'string',
                'max:150',
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'cost_price' => [
                'sometimes',
                'numeric',
                'min:0',
            ],
            'image' => [
                'nullable',
                'string',
                'max:255',
            ],
            'is_active' => [
                'sometimes',
                'boolean',
            ],
            'outlets' => [
                'sometimes',
                'array',
                'min:1',
            ],
            'outlets.*.outlet_id' => [
                'required_with:outlets',
                'integer',
                'distinct',
                'exists:outlets,id',
            ],
            'outlets.*.selling_price' => [
                'required_with:outlets',
                'numeric',
                'min:0',
            ],
            'outlets.*.is_available' => [
                'sometimes',
                'boolean',
            ],
        ]);

        DB::transaction(function () use ($product, $validated) {

            $productData = collect($validated)
                ->except('outlets')
                ->all();

            $product->update($productData);

            if (array_key_exists('outlets', $validated)) {
                $outlets = [];

                foreach ($validated['outlets'] as $outlet) {
                    $outlets[$outlet['outlet_id']] = [
                        'selling_price' => $outlet['selling_price'],
                        'is_available' => $outlet['is_available'] ?? true,
                    ];
                }

                $product->outlets()->sync($outlets);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil diperbarui',
            'data' => $product->fresh()->load([
                'category',
                'unit',
                'outlets',
            ]),
        ]);
    }

    // Menghapus produk
    public function destroy($id)
    {
        $product = Product::findOrFail($id);

        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil dihapus',
        ]);
    }
}
