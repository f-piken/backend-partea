<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Inventory extends Model
{
    protected $fillable = ['name','category','stock','min','unit','step','outlet', 'price'];
    protected $casts = ['stock' => 'float', 'min' => 'float', 'step' => 'float', 'price' => 'float'];
}