<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stock extends Model
{
    protected $fillable = ['name', 'category', 'unit', 'total_stock', 'min', 'step', 'price'];
    protected $casts = ['total_stock' => 'float', 'min' => 'float', 'step' => 'float', 'price' => 'float'];

    public function details(): HasMany
    {
        return $this->hasMany(StockDetail::class);
    }
}
