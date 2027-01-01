<?php

namespace App\Services;

use App\Models\OnlineOrder;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class MidtransService
{
    public function isConfigured(): bool
    {
        foreach (['server_key', 'signature_key'] as $key) {
            if (blank(config("midtrans.{$key}"))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Membuat tagihan QRIS lewat Core API.
     * Mengembalikan ['token' => transaction_id, 'redirect_url' => isi QRIS (qr_string)].
     */
    public function createPayment(OnlineOrder $order, ?string $email): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Konfigurasi Midtrans belum lengkap.');
        }

        $items = $this->items($order);
        $customer = ['first_name' => mb_substr($order->customer_name, 0, 50), 'phone' => $order->phone];

        if ($email) {
            $customer['email'] = $email;
        }

        $host = config('midtrans.production') ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';

        $response = $this->client()->post($host . '/v2/charge', [
            'payment_type' => 'qris',
            'qris' => ['acquirer' => 'gopay'],
            'transaction_details' => [
                'order_id' => $order->code,
                'gross_amount' => $this->total($items),
            ],
            'item_details' => $items->all(),
            'customer_details' => $customer,
            'custom_expiry' => ['expiry_duration' => config('midtrans.expiry_minutes'), 'unit' => 'minute'],
        ]);

        $actions = collect($response->json('actions'))->pluck('url', 'name');
        $qrUrl = $actions->get('generate-qr-code-v2') ?? $actions->get('generate-qr-code');

        // Core API bisa membalas HTTP 200 walau gagal, jadi yang diperiksa adalah status_code.
        if ((string) $response->json('status_code') !== '201' || blank($response->json('qr_string'))) {
            Log::warning('Midtrans QRIS gagal', ['code' => $order->code, 'http' => $response->status(), 'body' => $response->body()]);
            throw new RuntimeException('Gagal membuat QRIS.');
        }

        // Untuk uji sandbox: URL ini yang dimasukkan ke simulator QRIS.
        if (! config('midtrans.production')) {
            Log::info('Midtrans QRIS sandbox', ['code' => $order->code, 'qr_url' => $qrUrl]);
        }

        return ['token' => $response->json('transaction_id'), 'redirect_url' => $response->json('qr_string')];
    }

    public function validSignature(array $data): bool
    {
        $secret = (string) config('midtrans.signature_key');
        $expected = hash('sha512', ($data['order_id'] ?? '') . ($data['status_code'] ?? '') . ($data['gross_amount'] ?? '') . $secret);

        return $secret !== '' && hash_equals($expected, (string) ($data['signature_key'] ?? ''));
    }

    /**
     * Menanyakan status ke Midtrans lalu memperbarui pesanan.
     * Ini satu-satunya jalan sebuah pesanan menjadi "paid".
     */
    public function syncStatus(OnlineOrder $order): void
    {
        // Dana yang sudah dikembalikan tidak boleh berubah jadi "lunas" lagi.
        if ($order->payment_status === 'refunded') {
            return;
        }

        $host = config('midtrans.production') ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
        $response = $this->client()->get($host . '/v2/' . rawurlencode($order->code) . '/status');
        $code = (string) $response->json('status_code');

        // 404: customer belum memilih metode bayar. Bila sudah lewat masa berlaku, anggap gagal.
        if ($code === '404') {
            $limit = $order->created_at?->copy()->addMinutes(config('midtrans.expiry_minutes') + 5);

            if ($order->payment_status === 'pending' && $limit?->isPast()) {
                $order->update(['payment_status' => 'expired']);
            }

            return;
        }

        $status = $response->json('transaction_status');

        if (! $response->successful() || blank($status)) {
            Log::warning('Midtrans cek status gagal', ['code' => $order->code, 'body' => $response->body()]);
            throw new RuntimeException('Gagal mengecek status pembayaran.');
        }

        $paid = $status === 'settlement'
            || ($status === 'capture' && $response->json('fraud_status') === 'accept');

        if ($paid) {
            if ((int) round((float) $response->json('gross_amount')) !== $this->total($this->items($order))) {
                Log::error('Midtrans: nominal tidak cocok', ['code' => $order->code, 'body' => $response->body()]);

                return;
            }

            $order->update(['payment_status' => 'paid', 'paid_at' => $order->paid_at ?? now()]);
        } elseif ($status === 'refund') {
            $order->update(['payment_status' => 'refunded', 'status' => 'dibatalkan']);
        } elseif (in_array($status, ['deny', 'cancel', 'expire', 'failure'], true) && $order->payment_status !== 'paid') {
            $order->update(['payment_status' => $status === 'expire' ? 'expired' : 'failed']);
        }
    }

    private function client(): PendingRequest
    {
        return Http::timeout(20)->acceptJson()->withBasicAuth((string) config('midtrans.server_key'), '');
    }

    private function items(OnlineOrder $order): Collection
    {
        $items = collect($order->items)->values()->map(fn (array $line, int $i) => [
            'id' => 'ITEM-' . ($i + 1),
            'name' => mb_substr($line['name'], 0, 50),
            'price' => (int) round($line['price']),
            'quantity' => (int) $line['qty'],
        ]);

        if ((float) $order->delivery_fee > 0) {
            $items->push(['id' => 'ONGKIR', 'name' => 'Ongkos kirim', 'price' => (int) round($order->delivery_fee), 'quantity' => 1]);
        }

        if ((float) $order->discount > 0) {
            $items->push(['id' => 'DISKON', 'name' => 'Potongan poin', 'price' => -(int) round($order->discount), 'quantity' => 1]);
        }

        return $items;
    }

    private function total(Collection $items): int
    {
        return (int) $items->sum(fn (array $i) => $i['price'] * $i['quantity']);
    }
}
