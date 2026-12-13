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
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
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

    // Relasi ke inventaris
    public function inventories(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

    // Relasi ke transaksi
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
