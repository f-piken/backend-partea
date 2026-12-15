<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'abbreviation',
        'description',
        'is_active',
        'base_unit_id',
        'factor',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'factor' => 'float',
        ];
    }

    // Relasi ke produk
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}