<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ActiveOutlet;
use App\Models\{Category, Expense, Inventory, InventoryDetail, Outlet, PaymentProof, Product, StockAdjustment, Transaction, Unit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SyncController extends Controller
{
    private const MODELS = [
        'categories' => Category::class,
        'units' => Unit::class,
        'outlets' => Outlet::class,
        'expenses' => Expense::class,
        'inventory' => Inventory::class,
        'stock-adjustments' => StockAdjustment::class,
        'transactions' => Transaction::class,
    ];

    public function index(string $resource)
    {
        $reportScope = request()->query('scope') === 'reports';
        if ($reportScope) {
            abort_unless(in_array($resource, ['transactions', 'expenses', 'stock-adjustments'], true), 403, 'Cakupan laporan tidak tersedia untuk data ini.');
            $this->allow('reports.view');
        }
        $readPermission = match ($resource) {
            'transactions' => 'transactions.view',
            'expenses' => 'expenses.view',
            'inventory', 'stock-adjustments' => 'inventory.view',
            'categories' => 'categories.view',
            'units' => 'units.view',
            'outlets' => 'outlets.view',
            default => null,
        };
        if ($readPermission && ! $reportScope) {
            $operationPermissions = match ($resource) {
                'transactions' => ['transactions.view', 'transactions.create', 'transactions.edit', 'transactions.cancel', 'transactions.delete', 'transactions.manage'],
                'expenses' => ['expenses.view', 'expenses.create', 'expenses.edit', 'expenses.cancel', 'expenses.delete', 'expenses.manage'],
                'inventory', 'stock-adjustments' => ['inventory.view', 'inventory.create', 'inventory.edit', 'inventory.adjust', 'inventory.delete', 'inventory.manage'],
                'categories' => ['categories.view', 'categories.create', 'categories.edit', 'categories.delete', 'categories.manage'],
                'units' => ['units.view', 'units.create', 'units.edit', 'units.delete', 'units.manage'],
                'outlets' => ['outlets.view', 'outlets.create', 'outlets.edit', 'outlets.delete', 'outlets.manage'],
                default => [$readPermission],
            };
            // Halaman kasir perlu membaca kategori dan outlet (hanya baca).
            if (in_array($resource, ['categories', 'outlets'], true)) {
                array_push($operationPermissions, 'kasir.view', 'kasir.create', 'transactions.create');
            }
            $this->allow($operationPermissions);
        }
        if ($resource === 'inventory') {
            $user = request()->user();
            $activeOutlet = $user->can('outlets.all')
                ? ($user->can('inventory.filter.outlet') ? ActiveOutlet::resolve(request()) : null)
                : $user->outlet;
            $showDetails = $user->can('inventory.view.details');
            $rows = Inventory::with('details.outlet')->orderBy('sort_order')->orderBy('name')->get()->map(function (Inventory $item) use ($activeOutlet, $showDetails) {
                $details = $item->details
                    ->when($activeOutlet !== null, fn ($collection) => $collection->filter(fn ($detail) => $detail->outlet?->name === $activeOutlet))
                    ->map(fn($detail) => [
                    'id' => $detail->id,
                    'id_inventori' => $detail->id_inventori,
                    'id_outlet' => $detail->id_outlet,
                    'outlet' => $detail->outlet?->name,
                    'stock' => (float) $detail->stok,
                ]);
                $selectedDetail = $activeOutlet === null ? null : $details->firstWhere('outlet', $activeOutlet);
                $stock = $activeOutlet === null
                    ? (float) $details->sum('stock')
                    : (float) ($selectedDetail['stock'] ?? 0);
                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'category' => $item->category,
                    'unit' => $item->unit,
                    'stock' => $stock,
                    'min' => (float) $item->min,
                    'step' => (float) $item->step,
                    'price' => (float) $item->price,
                    'details' => $showDetails ? $details->values() : [],
                ];
            });
            return response()->json(['data' => $rows]);
        }

        $model = self::MODELS[$resource];
        // Master data: yang pertama dibuat tampil paling atas. Data transaksi tetap terbaru dulu.
        $query = in_array($resource, ['categories', 'units', 'outlets'])
            ? $model::oldest()->orderBy('id')
            : $model::latest();
        $outletFilterPermission = $reportScope ? 'reports.filter.outlet' : match ($resource) {
            'transactions' => 'transactions.filter.outlet',
            'expenses' => 'expenses.filter.outlet',
            'stock-adjustments', 'inventory' => 'inventory.filter.outlet',
            default => 'outlets.all',
        };
        $activeOutlet = in_array($resource, ['transactions', 'expenses', 'stock-adjustments'])
            ? (request()->user()->can('outlets.all')
                ? (request()->user()->can($outletFilterPermission) ? ActiveOutlet::resolve(request()) : null)
                : request()->user()->outlet)
            : null;
        if ($resource === 'outlets' && ! request()->user()->can('outlets.all')) {
            $query->where('name', request()->user()->outlet);
        }
        if ($activeOutlet !== null && in_array($resource, ['transactions', 'expenses', 'stock-adjustments'])) {
            $query->where($resource === 'transactions' ? 'data->outlet' : 'outlet', $activeOutlet);
        }

        // Tanpa izin kalender, API membatasi data ke hari ini (bukan sekadar menyembunyikan date picker).
        if ($resource === 'transactions' && ($reportScope ? ! request()->user()->can('reports.filter.date') : ! request()->user()->can('transactions.filter.date'))) {
            $query->where('data->date', $this->today());
        }
        if ($resource === 'expenses' && ($reportScope ? ! request()->user()->can('reports.filter.date') : ! request()->user()->can('expenses.filter.date'))) {
            $query->whereDate('date', $this->today());
        }
        if ($resource === 'stock-adjustments' && ($reportScope ? ! request()->user()->can('reports.filter.date') : ! request()->user()->can('logs.filter.date'))) {
            $query->whereDate('date', $this->today());
        }

        $rows = $query->get()->map(fn($m) => match ($resource) {
            'transactions' => $m->data,
            'units' => [...$m->toArray(), 'symbol' => $m->abbreviation],
            default => $m->toArray(),
        });

        return response()->json(['data' => $rows]);
    }

    public function reorderInventory(Request $request)
    {
        $this->allow(['inventory.edit', 'inventory.manage']);
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer|distinct']);

        DB::transaction(function () use ($data) {
            foreach ($data['ids'] as $position => $id) {
                Inventory::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        return response()->json(['success' => true]);
    }

    public function save(Request $request, string $resource, string $id)
    {
        $data = $request->validate($this->rules($resource, $id));
        if ($resource === 'inventory') {
            $exists = Inventory::whereKey($id)->exists();
            $this->allow($exists ? ['inventory.edit', 'inventory.manage'] : ['inventory.create', 'inventory.manage']);
            return DB::transaction(function () use ($request, $id, $data) {
                $item = Inventory::lockForUpdate()->find($id) ?? (new Inventory())->forceFill(['id' => $id]);
                $item->fill(collect($data)->only(['name', 'category', 'unit', 'min', 'step', 'price'])->all());
                // Bahan baru ditempatkan paling bawah.
                if (! $item->exists) $item->sort_order = ((int) Inventory::max('sort_order')) + 1;
                $item->save();
                $details = $request->input('details', []);
                $activeOutlet = $request->user()->can('outlets.all')
                    ? ($request->user()->can('inventory.filter.outlet') ? ActiveOutlet::resolve($request) : null)
                    : $request->user()->outlet;
                if ($activeOutlet !== null) {
                    $details = collect($details)->filter(fn($d) => ($d['outlet'] ?? null) === $activeOutlet)->all();
                    if (!$details && $request->has('stock')) $details = [['outlet' => $activeOutlet, 'stock' => $request->input('stock')]];
                }
                foreach ($details as $detail) {
                    $outlet = Outlet::where('name', $detail['outlet'] ?? '')->where('is_active', true)->first();
                    abort_unless($outlet, 422, 'Outlet stok tidak valid.');
                    InventoryDetail::updateOrCreate(
                        ['id_inventori' => $item->id, 'id_outlet' => $outlet->id],
                        ['stok' => max(0, (float) ($detail['stock'] ?? 0))]
                    );
                }
                return response()->json(['success' => true, 'id' => $item->id]);
            });
        }

        if ($resource === 'transactions') {
            $payment = (string) ($data['pay'] ?? '');
            if ($payment === 'Split Payment') $this->allow('kasir.split_payment');
            if ($payment === 'Karyawan') {
                $this->allow('kasir.staff_consumption');
                $productIds = collect($data['items'] ?? [])->reject(fn ($item) => ($item['isWithdrawal'] ?? false))->pluck('productId')->filter()->unique();
                abort_if($productIds->isEmpty() || Product::whereIn('id', $productIds)->where('staff_consumption', false)->exists(), 403, 'Konsumsi karyawan hanya berlaku untuk menu yang diizinkan.');
            }
            $hasWithdrawal = collect($data['items'] ?? [])->contains(fn ($item) => (bool) ($item['isWithdrawal'] ?? false));
            if ($hasWithdrawal || (float) ($data['cashWithdrawal'] ?? 0) > 0) $this->allow('kasir.cash_withdrawal');
        }

        if ($resource === 'stock-adjustments') {
            $this->allow(['inventory.adjust', 'inventory.manage']);
            return DB::transaction(function () use ($request, $id, $data) {
                $outletName = ($request->user()->can('outlets.all') && $request->user()->can('inventory.filter.outlet')) ? ActiveOutlet::resolve($request) : $request->user()->outlet;
                abort_if(blank($outletName), 422, 'Pilih satu outlet di Profil sebelum mengurangi stok.');
                $outlet = Outlet::where('name', $outletName)->where('is_active', true)->firstOrFail();
                $inventory = Inventory::with('details')->lockForUpdate()->findOrFail($data['inventory_id']);
                $detail = InventoryDetail::where('id_inventori', $inventory->id)->where('id_outlet', $outlet->id)->lockForUpdate()->first();
                abort_unless($detail, 422, 'Bahan belum memiliki catatan stok pada outlet ini.');
                $qty = (float) $data['quantity'];
                abort_if($qty > (float) $detail->stok, 422, 'Jumlah pengurangan melebihi stok outlet.');
                $detail->stok = (float) $detail->stok - $qty;
                $detail->save();
                $adjustment = StockAdjustment::create([
                    'user_id' => $request->user()->id,
                    'cashier' => $request->user()->name,
                    'inventory_id' => $inventory->id,
                    'outlet' => $outletName,
                    'item' => $inventory->name,
                    'quantity' => $qty,
                    'unit' => $data['unit'] ?? $inventory->unit,
                    'note' => $data['note'],
                    'date' => $data['date'],
                ]);
                return response()->json(['success' => true, 'id' => $adjustment->id]);
            });
        }

        return DB::transaction(function () use ($request, $resource, $id, $data) {
            if ($resource === 'units') {
                $data['abbreviation'] = $data['symbol'];
            }

            $model = self::MODELS[$resource];
            $row = $model::find($id) ?? (new $model)->forceFill(['id' => $id]);
            $isNew = ! $row->exists;
            // Perubahan transaksi lama harus lewat edit/batal agar stok ikut dihitung.
            abort_if($resource === 'transactions' && ! $isNew, 422, 'Transaksi sudah tersimpan. Gunakan aksi Edit atau Batalkan.');
            // Menambah pengeluaran cukup izin catat; mengubah yang sudah ada tetap butuh izin kelola.
            $permission = match ($resource) {
                'transactions' => $isNew ? ['transactions.create', 'kasir.create'] : 'transactions.edit',
                'expenses' => $isNew ? ['expenses.create', 'expenses.manage'] : ['expenses.edit', 'expenses.manage'],
                'categories' => $isNew ? ['categories.create', 'categories.manage'] : ['categories.edit', 'categories.manage'],
                'units' => $isNew ? ['units.create', 'units.manage'] : ['units.edit', 'units.manage'],
                'outlets' => $isNew ? ['outlets.create', 'outlets.manage'] : ['outlets.edit', 'outlets.manage'],
                default => "$resource.manage",
            };
            $this->allow($permission);
            if ($resource === 'expenses') {
                abort_if($row->status === 'Dibatalkan', 422, 'Pengeluaran yang dibatalkan tidak dapat diedit.');
            }

            if (in_array($resource, ['transactions', 'expenses', 'inventory', 'stock-adjustments'])) {
                $this->guardOutlet($resource, $row);
                $user = $request->user();
                $old = $resource === 'transactions' ? ($row->data ?? []) : $row->toArray();
                $outletPermission = match ($resource) {
                    'transactions' => 'kasir.select_outlet',
                    'expenses' => 'expenses.filter.outlet',
                    'inventory', 'stock-adjustments' => 'inventory.filter.outlet',
                    default => 'outlets.all',
                };
                $selectedOutlet = ($this->seesAll() && $request->user()->can($outletPermission))
                    ? ActiveOutlet::resolve($request) : $request->user()->outlet;
                if ($this->seesAll() && $request->user()->can($outletPermission) && ! $selectedOutlet) {
                    $bodyOutlet = $request->input('outlet');
                    $selectedOutlet = $bodyOutlet && $bodyOutlet !== 'Semua Outlet' ? $bodyOutlet : null;
                }

                if ($isNew) {
                    abort_if(blank($selectedOutlet) || $selectedOutlet === 'Semua Outlet', 422, 'Pilih outlet tujuan pencatatan.');
                    $outletQuery = Outlet::where('name', $selectedOutlet)->where('is_active', true);
                    $outlet = $resource === 'transactions'
                        ? $outletQuery->lockForUpdate()->first()
                        : $outletQuery->first();
                    abort_unless($outlet, 422, 'Outlet yang dipilih tidak valid atau tidak aktif.');
                }

                $stamp = $isNew
                    ? ['userId' => $user->id, 'cashier' => $user->name, 'outlet' => $selectedOutlet]
                    : ['userId' => $old['userId'] ?? $old['user_id'] ?? null, 'cashier' => $old['cashier'] ?? null, 'outlet' => $old['outlet'] ?? null];

                if ($resource === 'transactions') {
                    if ($isNew) {
                        // Serialize sequence generation by locking the outlet row.
                        // Format: OUTLET-YYMMDD-0001.
                        $outletCode = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $outlet->code));
                        abort_if($outletCode === '', 422, 'Kode outlet belum diatur. Lengkapi kode outlet terlebih dahulu.');
                        $datePart = Carbon::parse($request->input('date'))->format('ymd');
                        $prefix = "$outletCode-$datePart-";
                        $lastId = Transaction::where('id', 'like', $prefix . '%')
                            ->orderByDesc('id')
                            ->value('id');
                        $lastSequence = $lastId ? (int) substr($lastId, -4) : 0;
                        abort_if($lastSequence >= 9999, 422, 'Nomor urut transaksi harian sudah mencapai batas 9999.');
                        $generatedId = $prefix . str_pad((string) ($lastSequence + 1), 4, '0', STR_PAD_LEFT);
                        $row->setAttribute('id', $generatedId);
                    }

                    $dataPayload = [...$request->all(), ...$stamp, 'id' => $row->getKey()];
                    // Penanda foto hanya boleh diisi server.
                    unset($dataPayload['paymentProofId'], $dataPayload['paymentProof']);
                    if ($isNew && in_array($request->input('pay'), ['QRIS', 'Split Payment'], true)) {
                        $proof = PaymentProof::whereKey((string) $request->input('paymentProofId'))
                            ->where('user_id', $request->user()->id)
                            ->whereNull('transaction_id')->whereNull('file_deleted_at')
                            ->lockForUpdate()->first();
                        abort_unless($proof, 422, 'Foto bukti pembayaran wajib diambil.');
                        $proof->update(['transaction_id' => $row->getKey(), 'outlet' => $selectedOutlet]);
                        $dataPayload['paymentProof'] = true;
                    }
                    if ($isNew) {
                        if (($request->input('pay') ?? '') === 'Karyawan') {
                            $items = collect($request->input('items', []));
                            abort_if($items->isEmpty(), 422, 'Transaksi Karyawan harus memiliki menu.');
                            foreach ($items as $line) {
                                abort_if(!empty($line['isWithdrawal']) || empty($line['productId']), 422, 'Metode Karyawan hanya berlaku untuk menu.');
                                $product = Product::find($line['productId']);
                                abort_unless($product && $product->staff_consumption, 422, 'Terdapat menu yang tidak diizinkan untuk konsumsi pegawai.');
                            }
                            // Simpan harga asli pada tiap item untuk riwayat, tetapi tagihan Karyawan selalu Rp0.
                            $dataPayload['total'] = 0;
                            $dataPayload['pay'] = 'Karyawan';
                            $dataPayload['cashTendered'] = 0;
                            $dataPayload['paymentBreakdown'] = ['Karyawan' => 0];
                            $dataPayload['qrisAmount'] = 0;
                            $dataPayload['cashAmount'] = 0;
                            $dataPayload['cashWithdrawal'] = 0;
                            $dataPayload['change'] = 0;
                        }
                        // Penanda ikut disimpan agar edit/batal mengembalikan cup yang sama.
                        $staff = ($request->input('pay') ?? '') === 'Karyawan';
                        if ($staff) $dataPayload['staffCup'] = true;
                        else unset($dataPayload['staffCup']);
                        $items = $this->resolveStaffCups($request->input('items', []), $staff);
                        $dataPayload['items'] = $items;
                        $this->deductRecipeStocks($items, $outlet->id, 1, $staff);
                    }
                    $row->forceFill(['data' => $dataPayload]);
                    if ($isNew) {
                        // Snapshot modal ketika transaksi terjadi.
                        $row->forceFill(['cost' => DashboardController::costOf($request->input('items'))]);
                    }
                } else {
                    $row->forceFill(['user_id' => $stamp['userId'], 'cashier' => $stamp['cashier'], 'outlet' => $stamp['outlet']]);
                }
            }

            if ($resource !== 'transactions') {
                $row->fill($data);
            }
            $row->save();



            return response()->json(['success' => true, 'id' => $row->getKey()]);
        });
    }

    public function destroy(string $resource, string $id)
    {
        $deletePermission = match ($resource) {
            'transactions' => ['transactions.delete', 'transactions.manage'],
            'expenses' => ['expenses.delete', 'expenses.manage'],
            'inventory' => ['inventory.delete', 'inventory.manage'],
            'categories' => ['categories.delete', 'categories.manage'],
            'units' => ['units.delete', 'units.manage'],
            'outlets' => ['outlets.delete', 'outlets.manage'],
            'stock-adjustments' => ['inventory.adjust', 'inventory.manage'],
            default => "$resource.manage",
        };
        $this->allow($deletePermission);
        if ($resource === 'transactions') {
            return DB::transaction(function () use ($id) {
                $row = Transaction::lockForUpdate()->findOrFail($id);
                $this->guardOutlet('transactions', $row);
                if (($row->data['status'] ?? '') !== 'Dibatalkan') $this->restoreStocks($row);
                $row->delete();
                return response()->json(['success' => true]);
            });
        }
        if ($resource === 'inventory') {
            Inventory::findOrFail($id)->delete();
            return response()->json(['success' => true]);
        }
        $row = self::MODELS[$resource]::findOrFail($id);

        if (in_array($resource, ['categories', 'units', 'outlets']) && $row->products()->exists()) {
            return response()->json(['message' => 'Data masih digunakan oleh produk.'], 422);
        }
        if ($resource === 'units' && Unit::where('base_unit_id', $row->id)->exists()) {
            return response()->json(['message' => 'Satuan masih menjadi induk satuan lain.'], 422);
        }
        if (in_array($resource, ['transactions', 'expenses', 'inventory', 'stock-adjustments'])) {
            $this->guardOutlet($resource, $row);
        }
        $row->delete();

        return response()->json(['success' => true]);
    }

    public function cancel(Request $request, string $id)
    {
        $this->allow(['transactions.cancel', 'transactions.manage']);

        return DB::transaction(function () use ($request, $id) {
            $row = Transaction::lockForUpdate()->findOrFail($id);
            $this->guardOutlet('transactions', $row);
            $data = $row->data;
            abort_if(($data['status'] ?? '') === 'Dibatalkan', 422, 'Transaksi sudah dibatalkan.');
            $this->restoreStocks($row);
            $row->data = [...$data, 'status' => 'Dibatalkan', 'cancelledBy' => $request->user()->name, 'cancelledAt' => now()->toIso8601String()];
            $row->save();
            return response()->json(['success' => true, 'data' => $row->data]);
        });
    }

    public function cancelExpense(Request $request, string $id)
    {
        $this->allow(['expenses.cancel', 'expenses.manage']);

        return DB::transaction(function () use ($request, $id) {
            $row = Expense::lockForUpdate()->findOrFail($id);
            $this->guardOutlet('expenses', $row);
            abort_if($row->status === 'Dibatalkan', 422, 'Pengeluaran sudah dibatalkan.');
            $row->forceFill(['status' => 'Dibatalkan', 'cancelled_by' => $request->user()->name, 'cancelled_at' => now()])->save();
            return response()->json(['success' => true, 'data' => $row->toArray()]);
        });
    }

    public function edit(Request $request, string $id)
    {
        $this->allow(['transactions.edit', 'transactions.manage']);
        $input = $request->validate([
            'type' => 'required|string|max:50',
            'pay' => 'required|in:Tunai,QRIS,Split Payment,ShopeePay,GoPay,OVO,Karyawan',
            'qty' => 'required|array',
            'qty.*' => 'required|integer|min:0|max:9999',
            'cashTendered' => 'nullable|numeric|min:0',
            'splitCash' => 'nullable|numeric|min:0',
        ]);

        return DB::transaction(function () use ($request, $id, $input) {
            $row = Transaction::lockForUpdate()->findOrFail($id);
            $this->guardOutlet('transactions', $row);
            $data = $row->data;
            abort_if(($data['status'] ?? '') === 'Dibatalkan', 422, 'Transaksi yang dibatalkan tidak dapat diedit.');
            $pay = $input['pay'];
            abort_if(($pay === 'Karyawan') !== (($data['pay'] ?? '') === 'Karyawan'), 422, 'Metode Karyawan tidak dapat diubah.');

            // Harga diambil dari data tersimpan, hanya jumlah yang bisa diubah.
            $items = collect($data['items'])->map(function ($line, $i) use ($input) {
                if (empty($line['isWithdrawal'])) $line['qty'] = (int) ($input['qty'][$i] ?? $line['qty']);
                return $line;
            })->filter(fn ($line) => $line['qty'] > 0)->values();
            abort_if($items->isEmpty(), 422, 'Minimal satu item. Gunakan Batalkan jika seluruh pesanan batal.');

            $withdrawal = $items->filter(fn ($l) => ! empty($l['isWithdrawal']))->sum(fn ($l) => $l['price'] * $l['qty']);
            abort_if($withdrawal > 0 && $pay !== 'QRIS', 422, 'Transaksi dengan tarik tunai harus memakai QRIS.');
            $subtotal = $items->sum(fn ($l) => $l['price'] * $l['qty']);
            $total = $pay === 'Karyawan' ? 0 : $subtotal;
            $tendered = $pay === 'Tunai' ? (float) ($input['cashTendered'] ?? $total) : $total;
            abort_if($tendered < $total, 422, 'Uang diterima kurang dari total.');

            if ($pay === 'Split Payment') {
                $cash = (float) ($input['splitCash'] ?? 0);
                abort_if($cash <= 0 || $cash >= $total, 422, 'Bagian tunai harus lebih dari 0 dan kurang dari total.');
                $breakdown = ['QRIS' => $total - $cash, 'Tunai' => $cash];
            } else {
                $breakdown = [$pay => $total];
            }

            if ($items->all() != $data['items']) {
                $this->restoreStocks($row);
                $outletId = Outlet::where('name', $data['outlet'])->firstOrFail()->id;
                $this->deductRecipeStocks($items->all(), $outletId, 1, (bool) ($data['staffCup'] ?? false));
                $row->forceFill(['cost' => DashboardController::costOf($items->all())]);
            }

            $row->data = [...$data,
                'type' => $input['type'], 'pay' => $pay, 'items' => $items->all(),
                'subtotal' => $subtotal, 'total' => $total, 'cashTendered' => $tendered,
                'change' => $pay === 'Tunai' ? $tendered - $total : 0,
                'paymentBreakdown' => $breakdown,
                'qrisAmount' => $breakdown['QRIS'] ?? 0, 'cashAmount' => $breakdown['Tunai'] ?? 0,
                'cashWithdrawal' => $withdrawal,
                'editedBy' => $request->user()->name, 'editedAt' => now()->toIso8601String(),
            ];
            $row->save();
            return response()->json(['success' => true, 'data' => $row->data]);
        });
    }

    private function today(): string
    {
        return Carbon::now('Asia/Jakarta')->format('Y-m-d');
    }

    private function restoreStocks(Transaction $row): void
    {
        $outlet = Outlet::where('name', $row->data['outlet'] ?? '')->first();
        if ($outlet) $this->deductRecipeStocks($row->data['items'] ?? [], $outlet->id, -1, (bool) ($row->data['staffCup'] ?? false));
    }

    private function deductRecipeStocks(array $items, int $outletId, int $direction = 1, bool $staff = false): void
    {
        $units = Unit::all()->keyBy('abbreviation');
        $toRoot = function (string $symbol) use ($units) {
            $unit = $units->get($symbol);
            $factor = 1.0;
            $seen = [];
            while ($unit) {
                if (isset($seen[$unit->id])) throw new \RuntimeException('Rantai konversi satuan melingkar.');
                $seen[$unit->id] = true;
                if (!$unit->base_unit_id) return ['root' => $unit->id, 'factor' => $factor];
                $factor *= (float) ($unit->factor ?: 1);
                $unit = Unit::find($unit->base_unit_id);
            }
            return ['root' => $symbol, 'factor' => $factor];
        };

        foreach ($items as $line) {
            if (!empty($line['isWithdrawal']) || empty($line['productId'])) continue;
            $product = Product::find($line['productId']);
            if (!$product || empty($product->recipe)) continue;
            foreach ($product->recipe as $ingredient) {
                // [inventory_id, jumlah gelas]. Konsumsi karyawan memakai cup yang dipilih kasir.
                $baseId = (int) ($ingredient['inventory_id'] ?? 0);
                $glasses = (int) ($line['qty'] ?? 1);
                $usage = [$baseId => $glasses];
                if ($staff) {
                    $picks = array_map('intval', $line['staffCups'][$baseId] ?? []);
                    if ($picks) {
                        // Bila jumlah diedit, gelas tambahan mengikuti pilihan terakhir.
                        $picks = array_slice(array_pad($picks, $glasses, end($picks)), 0, $glasses);
                        $usage = array_count_values($picks);
                    } else {
                        $usage = [(StaffCupController::options($ingredient)[0] ?? $baseId) => $glasses];
                    }
                }
                foreach ($usage as $inventoryId => $count) {
                    if ($inventoryId === 0) continue; // tumbler sendiri
                    $inventory = Inventory::find($inventoryId);
                    if (!$inventory) continue;
                    $from = $toRoot((string) ($ingredient['unit'] ?? $inventory->unit));
                    $to = $toRoot((string) $inventory->unit);
                    abort_unless($from['root'] === $to['root'], 422, 'Satuan resep tidak kompatibel dengan satuan inventori: ' . $inventory->name);
                    $qty = ((float) $ingredient['qty'] * $from['factor'] / $to['factor']) * $count;
                    $detail = InventoryDetail::where('id_inventori', $inventory->id)->where('id_outlet', $outletId)->lockForUpdate()->first();
                    if (!$detail && $direction < 0) continue;
                    abort_unless($detail, 422, 'Stok bahan ' . $inventory->name . ' belum tersedia di outlet ini.');
                    abort_if($direction > 0 && $qty > (float) $detail->stok, 422, 'Stok ' . $inventory->name . ' tidak mencukupi.');
                    $detail->stok = (float) $detail->stok - $direction * $qty;
                    $detail->save();
                }
            }
        }
    }

    /** Memvalidasi dan mencatat cup karyawan per gelas, agar edit/batal mengembalikan cup yang sama. */
    private function resolveStaffCups(array $items, bool $staff): array
    {
        return array_map(function (array $line) use ($staff) {
            $sent = $line['staffCups'] ?? [];
            unset($line['staffCups']);
            if (! $staff || empty($line['productId'])) return $line;

            foreach (Product::find($line['productId'])?->recipe ?? [] as $ingredient) {
                $options = StaffCupController::options($ingredient);
                if (! $options) continue;
                $baseId = (int) $ingredient['inventory_id'];
                $glasses = (int) ($line['qty'] ?? 1);
                $picks = count($options) === 1
                    ? array_fill(0, $glasses, $options[0])
                    : array_map('intval', array_values((array) ($sent[$baseId] ?? [])));
                abort_unless(count($picks) === $glasses && ! array_diff($picks, $options), 422, 'Pilih cup karyawan untuk ' . ($line['name'] ?? 'menu') . '.');
                $line['staffCups'][$baseId] = $picks;
            }

            return $line;
        }, $items);
    }

    private function allow(string|array $permissions): void
    {
        $user = request()->user();

        $permissions = (array) $permissions;

        $allowed = collect($permissions)->contains(
            fn($permission) => $user && $user->can($permission)
        );

        abort_unless(
            $allowed,
            403,
            'Anda tidak punya izin untuk tindakan ini.'
        );
    }

    private function seesAll(): bool
    {
        return request()->user()->can('outlets.all');
    }

    private function guardOutlet(string $resource, $row): void
    {
        $outlet = $resource === 'transactions' ? ($row->data['outlet'] ?? null) : $row->outlet;
        $filterPermission = match ($resource) {
            'transactions' => 'transactions.filter.outlet',
            'expenses' => 'expenses.filter.outlet',
            'inventory', 'stock-adjustments' => 'inventory.filter.outlet',
            default => 'outlets.all',
        };
        $activeOutlet = request()->user()->can('outlets.all') && request()->user()->can($filterPermission)
            ? ActiveOutlet::resolve(request()) : null;

        if ($row->exists && $activeOutlet !== null) {
            abort_if($outlet !== $activeOutlet, 403, 'Data bukan milik outlet yang sedang dipilih.');
        } elseif ($row->exists && ! $this->seesAll()) {
            abort_if($outlet !== request()->user()->outlet, 403, 'Bukan data outlet Anda.');
        }
    }

    private function rules(string $resource, string $id): array
    {
        $req = 'required|string|max:150';
        $opt = 'nullable|string';
        $num = 'required|numeric|min:0';

        return match ($resource) {
            'categories' => ['name' => "$req|unique:categories,name,$id", 'description' => $opt],
            'units' => [
                'name' => "$req|unique:units,name,$id",
                'symbol' => "required|max:20|unique:units,abbreviation,$id",
                'description' => $opt,
                'base_unit_id' => 'nullable|integer',
                'factor' => 'nullable|required_with:base_unit_id|numeric|gt:0'
            ],
            'outlets' => ['name' => $req, 'code' => "required|max:30|unique:outlets,code,$id", 'address' => $opt, 'phone' => 'nullable|max:20', 'map_location' => 'nullable|string|max:500'],
            'expenses' => ['item' => $req, 'category' => $req, 'qty' => $opt, 'vendor' => $opt, 'source' => $req, 'date' => 'required|date', 'amount' => $num],
            'inventory' => ['name' => $req, 'category' => $req, 'min' => $num, 'unit' => $req, 'step' => $num, 'price' => $num, 'details' => 'nullable|array', 'details.*.outlet' => 'required_with:details|string|max:150', 'details.*.stock' => 'required_with:details|numeric|min:0', 'stock' => 'nullable|numeric|min:0'],
            'stock-adjustments' => ['inventory_id' => 'nullable|integer|exists:inventories,id', 'item' => $req, 'quantity' => 'required|numeric|gt:0', 'unit' => $opt, 'note' => 'required|string|max:2000', 'date' => 'required|date', 'outlet' => $req],
            'transactions' => ['items' => 'required|array|min:1', 'total' => $num, 'pay' => $req, 'status' => $req, 'date' => 'required|date', 'outlet' => $req],
        };
    }
}
