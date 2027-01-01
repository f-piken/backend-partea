<?php

namespace App\Services;

use App\Models\{CustomerAccount, OnlineOrder};
use Illuminate\Support\Facades\DB;

class LoyaltyService
{
    public function discountFor(CustomerAccount $customer, int $subtotal): int
    {
        $value = (int) config('loyalty.redeem_value');

        abort_if($customer->points < (int) config('loyalty.redeem_points'), 422, 'Poin Anda belum cukup.');
        abort_if($subtotal <= $value, 422, 'Belanja harus lebih besar dari nilai potongan poin.');

        return $value;
    }

    /** Memotong poin saat pesanan dibuat. Dipanggil di dalam transaksi database. */
    public function redeem(OnlineOrder $order, int $discount): void
    {
        $customer = CustomerAccount::lockForUpdate()->findOrFail($order->customer_account_id);
        $points = (int) config('loyalty.redeem_points');
        abort_if($customer->points < $points, 422, 'Poin Anda belum cukup.');

        $order->update(['discount' => $discount, 'points_used' => $points]);
        $this->add($customer, $order, 'redeem', -$points);
    }

    /** Menyesuaikan poin mengikuti status pesanan. Aman dipanggil berulang. */
    public function sync(OnlineOrder $order): void
    {
        if (! $order->customer_account_id) {
            return;
        }

        DB::transaction(function () use ($order) {
            $customer = CustomerAccount::lockForUpdate()->find($order->customer_account_id);
            if (! $customer) {
                return;
            }

            $entries = DB::table('point_entries')->where('online_order_id', $order->id)->pluck('points', 'type');
            $void = $order->status === 'dibatalkan' || in_array($order->payment_status, ['failed', 'expired', 'refunded'], true);

            // Pesanan batal/gagal: kembalikan poin yang ditukar. Bila ternyata jadi dibayar, potong lagi.
            if ($order->points_used > 0 && $void && ! $entries->has('refund')) {
                $this->add($customer, $order, 'refund', $order->points_used);
            } elseif (! $void && $entries->has('refund')) {
                DB::table('point_entries')->where('online_order_id', $order->id)->where('type', 'refund')->delete();
                $customer->decrement('points', (int) $entries['refund']);
            }

            // Poin baru diberikan setelah pesanan selesai.
            $spent = (int) $order->subtotal - (int) $order->discount;
            if ($order->status === 'selesai' && ! $entries->has('earn') && $spent >= (int) config('loyalty.min_order')) {
                $earned = intdiv($spent, max(1, (int) config('loyalty.earn_per')));
                if ($earned > 0) {
                    $this->add($customer, $order, 'earn', $earned);
                }
            }
        });
    }

    private function add(CustomerAccount $customer, OnlineOrder $order, string $type, int $points): void
    {
        DB::table('point_entries')->insert([
            'customer_account_id' => $customer->id,
            'online_order_id' => $order->id,
            'type' => $type,
            'points' => $points,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $customer->increment('points', $points);
    }
}
