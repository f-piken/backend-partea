<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id',
        'unit_id',
        'sku',
        'barcode',
        'name',
        'description',
        'cost_price',
        'fix_cost',
        'image',
        'is_active',
        'recipe',
        'staff_consumption',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'fix_cost' => 'decimal:2',
            'is_active' => 'boolean',
            'recipe' => 'array',
            'staff_consumption' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function outlets(): BelongsToMany
    {
        return $this->belongsToMany(
            Outlet::class,
            'product_outlets'
        )
        ->withPivot([
            'id',
            'selling_price',
            'is_available',
        ])
        ->withTimestamps();
    }

    public function productOutlets(): HasMany
    {
        return $this->hasMany(ProductOutlet::class);
    }
}