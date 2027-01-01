<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryDetail extends Model
{
    protected $fillable = ['id_inventori', 'id_outlet', 'stok'];
    protected $casts = ['stok' => 'float'];

    public function inventory(): BelongsTo { return $this->belongsTo(Inventory::class, 'id_inventori'); }
    public function outlet(): BelongsTo { return $this->belongsTo(Outlet::class, 'id_outlet'); }
}
