<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    protected $fillable = ['item','category','qty','vendor','source','date','amount'];
    protected $casts = ['amount' => 'float', 'date' => 'date:Y-m-d', 'cancelled_at' => 'datetime'];
}
