<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inventory extends Model
{
    protected $fillable = ['name', 'category', 'unit', 'min', 'step', 'price'];
    protected $casts = ['min' => 'float', 'step' => 'float', 'price' => 'float'];

    public function details(): HasMany
    {
        return $this->hasMany(InventoryDetail::class, 'id_inventori');
    }
}
