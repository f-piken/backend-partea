<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Category, Expense, Inventory, Outlet, Transaction, Unit};
use Illuminate\Http\Request;

class SyncController extends Controller
{
    private const MODELS = [
        'categories' => Category::class, 'units' => Unit::class, 'outlets' => Outlet::class,
        'expenses' => Expense::class, 'inventory' => Inventory::class, 'transactions' => Transaction::class,
    ];

    public function index(string $resource)
    {
        if (in_array($resource, ['transactions', 'expenses'])) {
            $this->allow($resource === 'transactions' ? 'transactions.view' : 'expenses.manage');
        }
        $model = self::MODELS[$resource];
        $query = $model::latest();
        $user = request()->user();
        if (! $this->seesAll() && in_array($resource, ['transactions', 'expenses'])) {
            $query->where($resource === 'transactions' ? 'data->outlet' : 'outlet', $user->outlet);
        }
        $rows = $query->get()->map(fn ($m) => match ($resource) {
            'transactions' => $m->data,
            'units' => [...$m->toArray(), 'symbol' => $m->abbreviation],
            default => $m->toArray(),
        });

        return response()->json(['data' => $rows]);
    }

    public function save(Request $request, string $resource, string $id)
    {
        $data = $request->validate($this->rules($resource, $id));

        if ($resource === 'units') {
            $data['abbreviation'] = $data['symbol'];
        }

        $model = self::MODELS[$resource];
        $row = $model::find($id) ?? (new $model)->forceFill(['id' => $id]);
        $this->allow($resource === 'transactions' && ! $row->exists ? 'transactions.create' : "$resource.manage");
        // Petugas dan outlet ditentukan server, tidak bisa diubah dari frontend
        if (in_array($resource, ['transactions', 'expenses'])) {
            $this->guardOutlet($resource, $row);
            $user = $request->user();
            $old = $resource === 'transactions' ? ($row->data ?? []) : $row->toArray();
            $selectedOutlet = $this->seesAll()
                ? $request->input('outlet')
                : $user->outlet;

            if (! $row->exists) {
                abort_if(blank($selectedOutlet) || $selectedOutlet === 'Semua Outlet', 422, 'Pilih outlet tujuan pencatatan.');
                abort_unless(Outlet::where('name', $selectedOutlet)->where('is_active', true)->exists(), 422, 'Outlet yang dipilih tidak valid atau tidak aktif.');
            }

            $stamp = $row->exists
                ? ['userId' => $old['userId'] ?? $old['user_id'] ?? null, 'cashier' => $old['cashier'] ?? null, 'outlet' => $old['outlet'] ?? null]
                : ['userId' => $user->id, 'cashier' => $user->name, 'outlet' => $selectedOutlet];

            if ($resource === 'transactions') {
                $data = ['data' => [...$request->all(), ...$stamp, 'id' => $id]];
                if (! $row->exists) {
                    // Simpan modal saat terjual, tidak pernah dikirim ke frontend
                    $row->forceFill(['cost' => DashboardController::costOf($request->input('items'))]);
                }
            } else {
                $row->forceFill(['user_id' => $stamp['userId'], 'cashier' => $stamp['cashier'], 'outlet' => $stamp['outlet']]);
            }
        }
        $row->fill($data)->save();

        return response()->json(['success' => true]);
    }

    public function destroy(string $resource, string $id)
    {
        $this->allow("$resource.manage");
        $row = self::MODELS[$resource]::findOrFail($id);

        if (in_array($resource, ['categories', 'units', 'outlets']) && $row->products()->exists()) {
            return response()->json(['message' => 'Data masih digunakan oleh produk.'], 422);
        }
        if ($resource === 'units' && Unit::where('base_unit_id', $row->id)->exists()) {
            return response()->json(['message' => 'Satuan masih menjadi induk satuan lain.'], 422);
        }
        if (in_array($resource, ['transactions', 'expenses'])) {
            $this->guardOutlet($resource, $row);
        }
        $row->delete();

        return response()->json(['success' => true]);
    }

    private function allow(string $permission): void
    {
        abort_unless(request()->user()->can($permission), 403, 'Anda tidak punya izin untuk tindakan ini.');
    }

    private function seesAll(): bool
    {
        return request()->user()->can('outlets.all');
    }

    private function guardOutlet(string $resource, $row): void
    {
        $outlet = $resource === 'transactions' ? ($row->data['outlet'] ?? null) : $row->outlet;
        abort_if($row->exists && ! $this->seesAll() && $outlet !== request()->user()->outlet, 403, 'Bukan data outlet Anda.');
    }

    private function rules(string $resource, string $id): array
    {
        $req = 'required|string|max:150';
        $opt = 'nullable|string';
        $num = 'required|numeric|min:0';

        return match ($resource) {
            'categories' => ['name' => "$req|unique:categories,name,$id", 'description' => $opt],
            'units' => ['name' => "$req|unique:units,name,$id", 'symbol' => "required|max:20|unique:units,abbreviation,$id", 'description' => $opt,
                'base_unit_id' => 'nullable|integer', 'factor' => 'nullable|required_with:base_unit_id|numeric|gt:0'],
            'outlets' => ['name' => $req, 'code' => "required|max:30|unique:outlets,code,$id", 'address' => $opt, 'phone' => 'nullable|max:20'],
            'expenses' => ['item' => $req, 'category' => $req, 'qty' => $opt, 'vendor' => $opt, 'source' => $req, 'date' => 'required|date', 'amount' => $num],
            'inventory' => ['name' => $req, 'category' => $req, 'stock' => $num, 'min' => $num, 'unit' => $req, 'step' => $num, 'price' => $num, 'outlet' => $req],
            'transactions' => ['items' => 'required|array|min:1', 'total' => $num, 'pay' => $req, 'status' => $req, 'date' => 'required|date', 'outlet' => $req],
        };
    }
}
