<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{CustomerAccount, OnlineOrder, Outlet, Product};
use App\Services\LoyaltyService;
use App\Services\MidtransService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Endpoint publik (tanpa login) untuk halaman pemesanan customer.
 * Harga selalu dihitung ulang dari database, bukan dari data yang dikirim browser.
 */
class PublicOrderController extends Controller
{
    /** Ongkir tetap untuk pesanan Antar Kurir (rupiah). */
    private const DELIVERY_FEE = 10000;

    /**
     * Daftar outlet aktif + menu yang tersedia di outlet terpilih.
     */
    public function menu(Request $request)
    {
        $outlets = Outlet::where('is_active', true)->orderBy('name')->get(['id', 'name', 'phone', 'address', 'online_closed', 'map_location']);
        $outlet = $outlets->firstWhere('id', (int) $request->query('outlet')) ?? $outlets->first();

        abort_unless($outlet, 404, 'Belum ada outlet yang aktif.');

        $products = Product::with(['category', 'outlets' => fn ($q) => $q->where('outlets.id', $outlet->id)])
            ->where('is_active', true)
            ->whereHas('outlets', fn ($q) => $q
                ->where('outlets.id', $outlet->id)
                ->where('product_outlets.is_available', true))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'description' => $p->description,
                'category' => $p->category?->name ?? 'Lainnya',
                'price' => (float) ($p->outlets->first()?->pivot->selling_price ?? 0),
                'image' => $this->imageUrl($p->image),
            ])
            ->filter(fn (array $p) => $p['price'] > 0)
            ->values();

        return response()->json([
            'success' => true,
            'outlets' => $outlets,
            'outlet' => $outlet,
            'categories' => $products->pluck('category')->unique()->values(),
            'products' => $products,
            'delivery_fee' => self::DELIVERY_FEE,
            'ordering' => $outlet->orderingStatus(),
            'online_payment' => app(MidtransService::class)->isConfigured(),
        ]);
    }

    /**
     * Menyimpan pesanan dari customer.
     */
    public function store(Request $request, MidtransService $midtrans)
    {
        $request->merge([
            'phone' => preg_replace('/[^0-9+]/', '', (string) $request->input('phone')),
        ]);

        $data = $request->validate([
            'outlet_id' => ['required', 'integer'],
            'customer_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'regex:/^\+?[0-9]{8,15}$/'],
            'fulfillment' => ['required', 'in:pickup'], // hanya ambil di kedai
            'address' => ['required_if:fulfillment,delivery', 'nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:300'],
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'payment_method' => ['required', 'in:midtrans'], // hanya QRIS
            'email' => ['nullable', 'email', 'max:50'],
            'redeem' => ['nullable', 'boolean'],
        ], [
            'email.email' => 'Format email tidak valid.',
            'customer_name.required' => 'Nama pemesan wajib diisi.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'phone.regex' => 'Nomor telepon tidak valid (8–15 digit).',
            'address.required_if' => 'Alamat pengantaran wajib diisi.',
            'items.required' => 'Keranjang masih kosong.',
            'items.min' => 'Keranjang masih kosong.',
        ]);

        $outlet = Outlet::where('is_active', true)->find($data['outlet_id']);
        abort_unless($outlet, 422, 'Outlet yang dipilih tidak tersedia.');

        $ordering = $outlet->orderingStatus();
        abort_unless($ordering['open'], 422, (string) $ordering['message']);

        $products = Product::with(['outlets' => fn ($q) => $q->where('outlets.id', $outlet->id)])
            ->where('is_active', true)
            ->whereIn('id', collect($data['items'])->pluck('id'))
            ->get()
            ->keyBy('id');

        $lines = [];
        $subtotal = 0;
        foreach ($data['items'] as $item) {
            $product = $products->get($item['id']);
            $pivot = $product?->outlets->first()?->pivot;
            $price = (float) ($pivot->selling_price ?? 0);

            if (! $product || ! $pivot || ! $pivot->is_available || $price <= 0) {
                abort(422, 'Salah satu menu sudah tidak tersedia. Muat ulang halaman lalu coba lagi.');
            }

            $lines[] = [
                'id' => $product->id,
                'name' => $product->name,
                'qty' => (int) $item['qty'],
                'price' => $price,
            ];
            $subtotal += $price * $item['qty'];
        }

        $online = ($data['payment_method'] ?? 'cash') === 'midtrans';
        abort_if($online && ! $midtrans->isConfigured(), 422, 'Pembayaran online belum tersedia.');

        $deliveryFee = $data['fulfillment'] === 'delivery' ? self::DELIVERY_FEE : 0;

        // Tamu: null. Customer yang masuk: pesanan dicatat ke akunnya.
        $customer = CustomerAccount::fromRequest($request);
        $loyalty = app(LoyaltyService::class);
        $discount = 0;
        if ($request->boolean('redeem')) {
            abort_unless($customer, 422, 'Masuk terlebih dahulu untuk menukar poin.');
            $discount = $loyalty->discountFor($customer, (int) $subtotal);
        }

        $order = $this->createWithCode($outlet, fn (string $code) => tap(OnlineOrder::create([
            'code' => $code,
            'customer_account_id' => $customer?->id,
            'outlet_id' => $outlet->id,
            'customer_name' => trim($data['customer_name']),
            'phone' => $data['phone'],
            'fulfillment' => $data['fulfillment'],
            'address' => $data['fulfillment'] === 'delivery' ? trim((string) $data['address']) : null,
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
            'items' => $lines,
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'status' => 'baru',
            'payment_method' => $online ? 'midtrans' : 'cash',
            'payment_status' => $online ? 'pending' : 'unpaid',
            'payment_token' => Str::random(40),
        ]), fn (OnlineOrder $created) => $discount > 0 ? $loyalty->redeem($created, $discount) : null));

        // Pesanan tetap tersimpan bila Midtrans gagal; customer bisa mencoba bayar lagi.
        if ($online) {
            try {
                $invoice = $midtrans->createPayment($order, $data['email'] ?? null);
                $order->update([
                    'payment_reference' => $invoice['token'] ?? null,
                    'payment_url' => $invoice['redirect_url'],
                ]);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil dikirim.',
            'data' => $order->toPublicArray(),
        ], 201);
    }

    /**
     * Nomor pesanan: O{kode outlet}-YYMMDD-0001, berurutan per outlet per hari.
     */
    private function createWithCode(Outlet $outlet, callable $create): OnlineOrder
    {
        // Dibatasi agar muat di kolom code (30 karakter).
        $outletCode = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $outlet->code)), 0, 17);
        $prefix = 'O' . ($outletCode ?: $outlet->id) . '-' . now()->format('ymd') . '-';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                return DB::transaction(function () use ($prefix, $create) {
                    // Pesanan yang dihapus tetap dihitung agar nomornya tidak dipakai ulang.
                    $last = OnlineOrder::withTrashed()->where('code', 'like', $prefix . '%')
                        ->orderByRaw('length(code) desc')->orderByDesc('code')->value('code');
                    $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

                    return $create($prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT));
                });
            } catch (QueryException $e) {
                if ($attempt === 4) {
                    throw $e;
                }
            }
        }

        abort(500, 'Gagal membuat nomor pesanan.');
    }

    private function imageUrl(?string $image): ?string
    {
        if (! $image) {
            return null;
        }

        return filter_var($image, FILTER_VALIDATE_URL)
            ? $image
            : Storage::disk('public')->url(ltrim($image, '/'));
    }
}
