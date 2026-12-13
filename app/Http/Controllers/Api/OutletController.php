<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OutletController extends Controller
{
    /**
     * Menampilkan daftar outlet.
     */
    public function index(Request $request)
    {
        $query = Outlet::query();

        // Pencarian berdasarkan kode, nama, atau alamat
        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
        }

        // Filter status aktif
        if ($request->has('is_active')) {
            $query->where(
                'is_active',
                filter_var(
                    $request->is_active,
                    FILTER_VALIDATE_BOOLEAN
                )
            );
        }

        $outlets = $query
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Data outlet berhasil diambil.',
            'data' => $outlets,
        ]);
    }

    /**
     * Menambahkan outlet baru.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:50',
                'unique:outlets,code',
            ],
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'phone' => [
                'nullable',
                'string',
                'max:30',
            ],
            'address' => [
                'nullable',
                'string',
            ],
            'is_active' => [
                'sometimes',
                'boolean',
            ],
        ]);

        $outlet = Outlet::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Outlet berhasil ditambahkan.',
            'data' => $outlet,
        ], 201);
    }

    /**
     * Menampilkan detail outlet.
     */
    public function show(Outlet $outlet)
    {
        return response()->json([
            'success' => true,
            'message' => 'Detail outlet berhasil diambil.',
            'data' => $outlet,
        ]);
    }

    /**
     * Memperbarui outlet.
     */
    public function update(Request $request, Outlet $outlet)
    {
        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('outlets', 'code')
                    ->ignore($outlet->id),
            ],
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'phone' => [
                'nullable',
                'string',
                'max:30',
            ],
            'address' => [
                'nullable',
                'string',
            ],
            'is_active' => [
                'sometimes',
                'boolean',
            ],
        ]);

        $outlet->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Outlet berhasil diperbarui.',
            'data' => $outlet->fresh(),
        ]);
    }

    /**
     * Menghapus outlet.
     */
    public function destroy(Outlet $outlet)
    {
        // Cegah penghapusan outlet yang masih memiliki produk
        if ($outlet->products()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Outlet tidak dapat dihapus karena masih digunakan oleh produk.',
            ], 422);
        }

        // Cegah penghapusan outlet yang sudah memiliki transaksi
        if ($outlet->transactions()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Outlet tidak dapat dihapus karena sudah memiliki transaksi.',
            ], 422);
        }

        $outlet->delete();

        return response()->json([
            'success' => true,
            'message' => 'Outlet berhasil dihapus.',
        ]);
    }
}
