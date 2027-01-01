<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OnlineOrder;
use App\Services\MidtransService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

class PublicPaymentController extends Controller
{
    /** Status pesanan untuk customer. Butuh token karena nomor pesanan berurutan. */
    public function status(Request $request, string $code, MidtransService $midtrans)
    {
        $order = $this->findForCustomer($request, $code);

        // Cadangan bila callback terlambat/tidak sampai. Dibatasi sekali per 10 detik per pesanan.
        if ($order->payment_method === 'midtrans' && $order->payment_status === 'pending'
            && $order->payment_url && Cache::add("midtrans-sync:{$order->id}", true, 10)) {
            try {
                $midtrans->syncStatus($order);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return response()->json(['success' => true, 'data' => $order->toPublicArray()]);
    }

    /** Membuka kembali tagihan, atau membuatnya bila percobaan pertama gagal. */
    public function pay(Request $request, string $code, MidtransService $midtrans)
    {
        $order = $this->findForCustomer($request, $code);
        abort_unless($order->payment_method === 'midtrans' && $order->payment_status === 'pending', 422, 'Pesanan ini tidak bisa dibayar.');
        abort_if($order->status === 'dibatalkan', 422, 'Pesanan sudah dibatalkan.');

        if (! $order->payment_url) {
            $data = $request->validate(['email' => ['nullable', 'email', 'max:50']]);

            try {
                $invoice = $midtrans->createPayment($order, $data['email'] ?? null);
            } catch (Throwable $e) {
                report($e);
                abort(502, 'Gerbang pembayaran sedang bermasalah. Coba lagi sebentar.');
            }

            $order->update([
                'payment_reference' => $invoice['token'] ?? null,
                'payment_url' => $invoice['redirect_url'],
            ]);
        }

        return response()->json(['success' => true, 'data' => $order->toPublicArray()]);
    }

    /** Notifikasi server-ke-server dari Midtrans. */
    public function callback(Request $request, MidtransService $midtrans)
    {
        abort_unless($midtrans->validSignature($request->all()), 403, 'Signature tidak valid.');

        $order = OnlineOrder::where('code', (string) $request->input('order_id'))
            ->where('payment_method', 'midtrans')
            ->first();

        // Order tidak dikenal (misalnya notifikasi uji dari dashboard) cukup dijawab OK.
        // Status dicek ulang ke Midtrans; bila gagal, respons 500 membuat notifikasi dikirim ulang.
        if ($order) {
            $midtrans->syncStatus($order);
        }

        return response('OK');
    }

    private function findForCustomer(Request $request, string $code): OnlineOrder
    {
        $order = OnlineOrder::with('outlet')->where('code', $code)->first();
        $token = (string) ($request->query('token') ?? $request->input('token'));

        abort_unless($order && $order->payment_token && hash_equals($order->payment_token, $token), 404, 'Pesanan tidak ditemukan.');

        return $order;
    }
}
