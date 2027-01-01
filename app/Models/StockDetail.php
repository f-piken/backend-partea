<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockDetail extends Model
{
    protected $fillable = ['stock_id', 'inventory_id', 'outlet', 'stock'];
    protected $casts = ['stock' => 'float'];

    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(Stock::class, 'stock_id');
    }

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }
}
