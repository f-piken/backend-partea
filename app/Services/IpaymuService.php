<?php

namespace App\Services;

use App\Models\OnlineOrder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class IpaymuService
{
    public function isConfigured(): bool
    {
        foreach (['va', 'api_key', 'notify_url', 'return_url'] as $key) {
            if (blank(config("ipaymu.{$key}"))) {
                return false;
            }
        }

        return true;
    }

    /** Membuat halaman pembayaran (redirect). Mengembalikan ['SessionID' => ..., 'Url' => ...]. */
    public function createPayment(OnlineOrder $order, ?string $email): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Konfigurasi iPaymu belum lengkap.');
        }

        $lines = collect($order->items)->map(fn (array $line) => [
            'name' => $line['name'],
            'qty' => (int) $line['qty'],
            'price' => (int) round($line['price']),
        ]);

        if ((float) $order->delivery_fee > 0) {
            $lines->push(['name' => 'Ongkos kirim', 'qty' => 1, 'price' => (int) round($order->delivery_fee)]);
        }

        $body = [
            'product' => $lines->pluck('name')->all(),
            'qty' => $lines->pluck('qty')->all(),
            'price' => $lines->pluck('price')->all(),
            'description' => $lines->pluck('name')->all(),
            'returnUrl' => config('ipaymu.return_url'),
            'cancelUrl' => config('ipaymu.return_url'),
            'notifyUrl' => config('ipaymu.notify_url'),
            'referenceId' => $order->code,
            'buyerName' => $order->customer_name,
            'buyerPhone' => $order->phone,
            'expired' => config('ipaymu.expiry_hours'),
            'feeDirection' => 'MERCHANT',
        ];

        if ($email) {
            $body['buyerEmail'] = $email;
        }

        $response = $this->post('/payment', $body);

        if (blank($response['Data']['Url'] ?? null)) {
            throw new RuntimeException('iPaymu tidak mengembalikan URL pembayaran.');
        }

        return $response['Data'];
    }

    /**
     * Menanyakan status sebuah transaksi ke iPaymu lalu memperbarui pesanan.
     * Ini satu-satunya jalan sebuah pesanan menjadi "paid".
     */
    public function syncStatus(OnlineOrder $order, string $transactionId): void
    {
        $data = $this->post('/transaction', ['transactionId' => $transactionId])['Data'] ?? [];

        // Pastikan transaksi ini memang milik pesanan tersebut.
        $belongs = ($data['ReferenceId'] ?? null) === $order->code
            || (filled($order->payment_reference)
                && strcasecmp((string) ($data['SessionId'] ?? ''), $order->payment_reference) === 0)
            || $order->payment_reference === $transactionId;

        if (! $belongs) {
            Log::warning('iPaymu: transaksi tidak cocok dengan pesanan', ['code' => $order->code, 'trx' => $transactionId]);

            return;
        }

        $order->payment_reference = $transactionId;
        $status = (int) ($data['Status'] ?? 0);

        // 1 = berhasil, 6 = berhasil (belum settlement), 7 = escrow.
        if (in_array($status, [1, 6, 7], true)) {
            $total = (int) round($order->subtotal) + (int) round($order->delivery_fee);

            if ((int) round($data['Amount'] ?? 0) < $total) {
                Log::error('iPaymu: nominal kurang', ['code' => $order->code, 'data' => $data]);
            } else {
                $order->payment_status = 'paid';
                $order->paid_at ??= now();
            }
        } elseif (in_array($status, [-2, 2, 5], true) && $order->payment_status !== 'paid') {
            $order->payment_status = 'failed';
        }

        $order->save();
    }

    private function post(string $path, array $body): array
    {
        $va = (string) config('ipaymu.va');
        $apiKey = (string) config('ipaymu.api_key');
        $base = config('ipaymu.production') ? 'https://my.ipaymu.com' : 'https://sandbox.ipaymu.com';

        // Signature dihitung dari string JSON yang persis sama dengan yang dikirim.
        $json = json_encode($body, JSON_UNESCAPED_SLASHES);
        $stringToSign = 'POST:' . $va . ':' . hash('sha256', $json) . ':' . $apiKey;

        $response = Http::timeout(20)
            ->acceptJson()
            ->withHeaders([
                'va' => $va,
                'signature' => hash_hmac('sha256', $stringToSign, $apiKey),
                'timestamp' => now('Asia/Jakarta')->format('YmdHis'),
            ])
            ->withBody($json, 'application/json')
            ->post($base . '/api/v2' . $path);

        if (! $response->successful() || (int) $response->json('Status') !== 200) {
            Log::warning('iPaymu gagal', ['path' => $path, 'http' => $response->status(), 'body' => $response->body()]);
            throw new RuntimeException('Permintaan ke iPaymu gagal.');
        }

        return $response->json();
    }
}
