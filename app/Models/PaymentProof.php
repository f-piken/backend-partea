<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PaymentProof extends Model
{
    use HasUuids;

    protected $fillable = ['transaction_id', 'user_id', 'outlet', 'path', 'file_deleted_at'];

    protected $casts = ['file_deleted_at' => 'datetime'];
}
