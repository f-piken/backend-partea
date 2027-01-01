<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{OnlineOrder, Outlet};
use App\Services\MidtransService;
use App\Support\ActiveOutlet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Menu Pesanan di POS: daftar dan proses pesanan dari halaman customer. */
class OnlineOrderController extends Controller
{
    /** Perpindahan status yang diizinkan. */
    private const FLOW = [
        'baru' => ['diproses', 'dibatalkan'],
        'diproses' => ['selesai', 'dibatalkan'],
        'selesai' => [],
        'dibatalkan' => [],
    ];

    public function index(Request $request)
    {
        $filter = $request->validate([
            'stage' => ['nullable', 'in:' . implode(',', OnlineOrder::STAGES)],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = $this->scoped($request)
            ->when($filter['date'] ?? null, fn ($q, $v) => $q->whereDate('created_at', $v))
            ->when($filter['search'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('code', 'like', "%{$v}%")
                ->orWhere('customer_name', 'like', "%{$v}%")
                ->orWhere('phone', 'like', "%{$v}%")));

        // Jumlah per status untuk tab, mengikuti filter lain.
        $counts = [];
        foreach ((clone $query)->toBase()->selectRaw('status, payment_status, count(*) as total')->groupBy('status', 'payment_status')->get() as $row) {
            $stage = OnlineOrder::stageOf($row->status, $row->payment_status);
            $counts[$stage] = ($counts[$stage] ?? 0) + $row->total;
        }

        $page = $query
            ->when($filter['stage'] ?? null, fn ($q, $v) => $q->stage($v))
            ->with('outlet')
            ->latest('id')
            ->paginate(30);

        return response()->json([
            'data' => collect($page->items())->map(fn (OnlineOrder $o) => $this->present($o)),
            'counts' => $counts,
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function updateStatus(Request $request, int $id)
    {
        $data = $request->validate(['status' => ['required', 'in:diproses,selesai,dibatalkan']]);

        $order = DB::transaction(function () use ($request, $id, $data) {
            $order = $this->scoped($request)->lockForUpdate()->findOrFail($id);

            abort_unless(in_array($data['status'], self::FLOW[$order->status] ?? [], true), 422, 'Status pesanan sudah berubah. Muat ulang daftar.');
            abort_if(
                $data['status'] === 'dibatalkan' && $order->status === 'diproses' && ! $request->user()->can('orders.cancel_processed'),
                403,
                'Pesanan sudah diproses. Hanya pengguna berotoritas tinggi yang bisa membatalkan.'
            );
            abort_if(
                $data['status'] !== 'dibatalkan' && $order->payment_method !== 'cash' && $order->payment_status !== 'paid',
                422,
                'Pesanan belum dibayar, belum bisa diproses.'
            );

            $order->update(['status' => $data['status']]);

            return $order;
        });

        return response()->json(['data' => $this->present($order)]);
    }

    /** Menandai dana sudah dikembalikan. Transfernya dilakukan manual di luar aplikasi. */
    public function refund(Request $request, int $id)
    {
        $order = DB::transaction(function () use ($request, $id) {
            $order = $this->scoped($request)->lockForUpdate()->findOrFail($id);
            abort_unless($order->stage() === 'menunggu_refund', 422, 'Pesanan ini tidak menunggu pengembalian dana.');
            $order->update(['payment_status' => 'refunded']);

            return $order;
        });

        return response()->json(['data' => $this->present($order)]);
    }

    /** Hapus (soft delete) pesanan yang sudah berakhir. */
    public function destroy(Request $request, int $id)
    {
        DB::transaction(function () use ($request, $id) {
            $order = $this->scoped($request)->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($order->stage(), OnlineOrder::DELETABLE, true), 422, 'Pesanan yang masih berjalan atau belum direfund tidak bisa dihapus.');
            $order->delete();
        });

        return response()->json(['success' => true]);
    }

    /** Daftar outlet yang boleh diakses petugas beserta status buka/tutupnya. */
    public function outlets(Request $request)
    {
        return response()->json([
            'data' => $this->scopedOutlets($request)->orderBy('name')->get()->map(fn (Outlet $o) => $this->presentOutlet($o)),
        ]);
    }

    /** Tutup atau buka kembali pemesanan online sebuah outlet. */
    public function updateOutlet(Request $request, int $id)
    {
        abort_unless($request->user()->can('outlets.all'), 403, 'Hanya pengguna dengan akses semua outlet yang bisa membuka/menutup pesanan.');
        $data = $request->validate(['closed' => ['required', 'boolean']]);
        $outlet = $this->scopedOutlets($request)->findOrFail($id);
        $outlet->update(['online_closed' => (bool) $data['closed']]);

        return response()->json(['data' => $this->presentOutlet($outlet)]);
    }

    private function scopedOutlets(Request $request): Builder
    {
        $query = Outlet::query()->where('is_active', true);
        $name = ActiveOutlet::resolve($request);

        if ($name !== null) {
            $query->where('name', $name);
        } elseif (! $request->user()->can('outlets.all')) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    private function presentOutlet(Outlet $o): array
    {
        return ['id' => $o->id, 'name' => $o->name, 'closed' => (bool) $o->online_closed] + $o->orderingStatus();
    }

    /** Cek ulang pembayaran ke Midtrans, berguna bila notifikasi belum masuk. */
    public function syncPayment(Request $request, int $id, MidtransService $midtrans)
    {
        $order = $this->scoped($request)->findOrFail($id);
        abort_unless($order->payment_method === 'midtrans', 422, 'Pesanan ini tidak dibayar lewat Midtrans.');

        try {
            $midtrans->syncStatus($order);
        } catch (Throwable $e) {
            report($e);
            abort(502, 'Gagal mengecek ke Midtrans. Coba lagi sebentar.');
        }

        return response()->json(['data' => $this->present($order->fresh())]);
    }

    /** Petugas hanya melihat pesanan outlet yang boleh ia akses. */
    private function scoped(Request $request): Builder
    {
        $query = OnlineOrder::query();
        $outlet = ActiveOutlet::resolve($request);

        if ($outlet !== null) {
            $query->where('outlet_id', Outlet::where('name', $outlet)->value('id') ?? 0);
        } elseif (! $request->user()->can('outlets.all')) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    private function present(OnlineOrder $o): array
    {
        return [
            'id' => $o->id,
            'code' => $o->code,
            'outlet' => $o->outlet?->name,
            'customer_name' => $o->customer_name,
            'phone' => $o->phone,
            'fulfillment' => $o->fulfillment,
            'address' => $o->address,
            'note' => $o->note,
            'items' => $o->items,
            'total' => (float) $o->subtotal + (float) $o->delivery_fee - (float) $o->discount,
            'discount' => (float) $o->discount,
            'delivery_fee' => (float) $o->delivery_fee,
            'status' => $o->status,
            'payment_method' => $o->payment_method,
            'payment_status' => $o->payment_status,
            'stage' => $o->stage(),
            'deletable' => in_array($o->stage(), OnlineOrder::DELETABLE, true),
            'paid_at' => $o->paid_at?->toIso8601String(),
            'created_at' => $o->created_at?->toIso8601String(),
        ];
    }
}
