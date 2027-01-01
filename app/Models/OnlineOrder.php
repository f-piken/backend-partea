<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnlineOrder extends Model
{
    use SoftDeletes;

    /** Tahap yang ditampilkan: gabungan status pesanan dan status pembayaran. */
    public const STAGES = [
        'menunggu_pembayaran', 'lunas', 'baru', 'diproses', 'selesai',
        'dibatalkan', 'menunggu_refund', 'dana_dikembalikan', 'gagal', 'kedaluwarsa',
    ];

    /** Tahap akhir yang boleh dihapus. */
    public const DELETABLE = ['selesai', 'dibatalkan', 'dana_dikembalikan', 'gagal', 'kedaluwarsa'];

    public static function stageOf(string $status, string $payment): string
    {
        if ($status === 'dibatalkan') {
            return match ($payment) {
                'paid' => 'menunggu_refund',
                'refunded' => 'dana_dikembalikan',
                default => 'dibatalkan',
            };
        }

        return match (true) {
            $payment === 'failed' => 'gagal',
            $payment === 'expired' => 'kedaluwarsa',
            $payment === 'pending' => 'menunggu_pembayaran',
            $status !== 'baru' => $status,
            $payment === 'paid' => 'lunas',
            default => 'baru',
        };
    }

    public function stage(): string
    {
        return self::stageOf($this->status, $this->payment_status);
    }

    /** Customer hanya bisa membatalkan sebelum pesanan diproses. */
    public function cancellableByCustomer(): bool
    {
        return in_array($this->stage(), ['menunggu_pembayaran', 'lunas', 'baru'], true);
    }

    public function scopeStage(Builder $query, string $stage): Builder
    {
        $alive = fn (string $payment) => $query->where('status', 'baru')->where('payment_status', $payment);

        return match ($stage) {
            'menunggu_pembayaran' => $alive('pending'),
            'lunas' => $alive('paid'),
            'baru' => $alive('unpaid'),
            'gagal' => $query->where('status', '!=', 'dibatalkan')->where('payment_status', 'failed'),
            'kedaluwarsa' => $query->where('status', '!=', 'dibatalkan')->where('payment_status', 'expired'),
            'diproses', 'selesai' => $query->where('status', $stage)->whereIn('payment_status', ['paid', 'unpaid']),
            'menunggu_refund' => $query->where('status', 'dibatalkan')->where('payment_status', 'paid'),
            'dana_dikembalikan' => $query->where('status', 'dibatalkan')->where('payment_status', 'refunded'),
            'dibatalkan' => $query->where('status', 'dibatalkan')->whereNotIn('payment_status', ['paid', 'refunded']),
        };
    }

    protected $fillable = [
        'code',
        'outlet_id',
        'customer_name',
        'phone',
        'fulfillment',
        'address',
        'note',
        'items',
        'subtotal',
        'delivery_fee',
        'status',
        'payment_method',
        'payment_status',
        'payment_token',
        'payment_reference',
        'payment_url',
        'paid_at',
        'payment_expires_at',
        'customer_account_id',
        'discount',
        'points_used',
    ];

    protected static function booted(): void
    {
        // Poin customer mengikuti perubahan status pesanan dan pembayaran.
        static::updated(function (self $order) {
            if ($order->wasChanged(['status', 'payment_status'])) {
                app(\App\Services\LoyaltyService::class)->sync($order);
            }
        });

        // Batas waktu mulai dihitung saat QRIS dibuat.
        static::saving(function (self $order) {
            if ($order->payment_url && $order->isDirty('payment_url')) {
                $order->payment_expires_at = now()->addMinutes(config('midtrans.expiry_minutes'));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'subtotal' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'paid_at' => 'datetime',
            'payment_expires_at' => 'datetime',
        ];
    }

    /** Data yang aman dikirim ke halaman customer. */
    public function toPublicArray(): array
    {
        return [
            'code' => $this->code,
            'token' => $this->payment_token,
            'customer_name' => $this->customer_name,
            'fulfillment' => $this->fulfillment,
            'address' => $this->address,
            'items' => $this->items,
            'subtotal' => (float) $this->subtotal,
            'delivery_fee' => (float) $this->delivery_fee,
            'discount' => (float) $this->discount,
            'total' => (float) $this->subtotal + (float) $this->delivery_fee - (float) $this->discount,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'status' => $this->status,
            'stage' => $this->stage(),
            'payment_url' => $this->stage() === 'menunggu_pembayaran' ? $this->payment_url : null,
            // Sisa detik, bukan jam, agar tidak bergantung pada jam perangkat customer.
            'expires_in' => $this->payment_status === 'pending' && $this->payment_expires_at
                ? max(0, $this->payment_expires_at->getTimestamp() - now()->getTimestamp())
                : null,
            'outlet' => ['name' => $this->outlet?->name, 'phone' => $this->outlet?->phone],
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
