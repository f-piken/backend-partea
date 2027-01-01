<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Outlet extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'phone',
        'address',
        'is_active',
        'online_closed',
        'map_location',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'online_closed' => 'boolean',
        ];
    }

    /** Apakah outlet sedang menerima pesanan dari halaman customer. */
    public function orderingStatus(): array
    {
        $open = (string) config('online_order.open', '09:00');
        $close = (string) config('online_order.close', '23:00');
        $now = now(config('online_order.timezone', 'Asia/Jakarta'))->format('H:i');
        $inHours = $now >= $open && $now < $close;

        return [
            'open' => $inHours && ! $this->online_closed,
            'hours' => "{$open} – {$close} WIB",
            'message' => match (true) {
                ! $inHours => "Pemesanan tutup. Buka setiap hari pukul {$open} – {$close} WIB.",
                (bool) $this->online_closed => 'Outlet ini sedang tidak menerima pesanan.',
                default => null,
            },
        ];
    }

    // Relasi ke produk
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(
            Product::class,
            'product_outlets'
        )->withPivot([
            'id',
            'selling_price',
            'is_available',
        ])->withTimestamps();
    }
}
