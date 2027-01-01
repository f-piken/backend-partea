<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StockAdjustment extends Model {
    protected $fillable = ['user_id','cashier','inventory_id','outlet','item','quantity','unit','note','date'];
    protected $casts = ['quantity' => 'float', 'date' => 'date:Y-m-d'];
}
