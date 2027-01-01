<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerAccount extends Model
{
    protected $fillable = ['name', 'phone', 'password'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'points' => 'integer'];
    }

    /** 0812..., +62812..., 62812... disimpan sebagai 0812... */
    public static function normalizePhone(string $phone): string
    {
        return preg_replace('/^62/', '0', preg_replace('/\D/', '', $phone));
    }

    /** Membuat token login (30 hari). Yang disimpan hanya hash-nya. */
    public function issueToken(): string
    {
        $token = Str::random(60);
        DB::table('customer_tokens')->insert([
            'customer_account_id' => $this->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(30),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $token;
    }

    /** null bila tanpa token (tamu). Token tidak sah menghasilkan 401. */
    public static function fromRequest(Request $request): ?self
    {
        $token = $request->bearerToken();

        if (! $token) {
            return null;
        }

        $id = DB::table('customer_tokens')
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->value('customer_account_id');

        $customer = $id ? self::find($id) : null;
        abort_unless($customer, 401, 'Sesi akun berakhir. Silakan masuk lagi.');

        return $customer;
    }
}
