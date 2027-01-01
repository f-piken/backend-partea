<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OutletQris extends Model
{
    protected $table = 'outlet_qris';

    protected $fillable = ['outlet_id', 'payload', 'merchant', 'city', 'updated_by'];
}
