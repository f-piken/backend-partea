<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    protected $fillable = ['data'];
    public $incrementing = false;
    protected $keyType = 'string';
    protected $casts = ['data' => 'array'];
}
