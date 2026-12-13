<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductOutlet extends Model
{
    protected $fillable = [
        'product_id',
        'outlet_id',
        'selling_price',
        'is_available',
    ];

    protected function casts(): array
    {
        return [
            'selling_price' => 'decimal:2',
            'is_available' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
