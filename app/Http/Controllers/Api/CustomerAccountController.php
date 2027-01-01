<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{CustomerAccount, OnlineOrder};
use App\Services\MidtransService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Akun customer (terpisah dari akun staf). */
class CustomerAccountController extends Controller
{
    public function register(Request $request)
    {
        $this->normalize($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'digits_between:9,15', 'unique:customer_accounts,phone'],
            'password' => ['required', 'string', 'min:8', 'max:72'],
        ], [
            'phone.unique' => 'Nomor ini sudah terdaftar.',
            'phone.digits_between' => 'Nomor WhatsApp tidak valid.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        $customer = CustomerAccount::create($data);

        return response()->json(['token' => $customer->issueToken()], 201);
    }

    public function login(Request $request)
    {
        $this->normalize($request);
        $data = $request->validate(['phone' => ['required', 'string'], 'password' => ['required', 'string']]);
        $customer = CustomerAccount::where('phone', $data['phone'])->first();

        abort_unless($customer && Hash::check($data['password'], $customer->password), 422, 'Nomor atau kata sandi salah.');

        return response()->json(['token' => $customer->issueToken()]);
    }

    public function me(Request $request)
    {
        $customer = $this->current($request);
        $orders = OnlineOrder::with('outlet')->where('customer_account_id', $customer->id)->latest('id')->limit(20)->get();

        return response()->json([
            'data' => [
                'name' => $customer->name,
                'has_avatar' => (bool) $customer->avatar_path,
                'phone' => $customer->phone,
                'points' => (int) $customer->points,
                'rules' => config('loyalty'),
                'orders' => $orders->map(fn (OnlineOrder $o) => [
                    'code' => $o->code,
                    'outlet' => $o->outlet?->name,
                    'items' => $o->items,
                    'total' => (float) $o->subtotal + (float) $o->delivery_fee - (float) $o->discount,
                    'status' => $o->status,
                    'payment_status' => $o->payment_status,
                    'stage' => $o->stage(),
                    'can_cancel' => $o->cancellableByCustomer(),
                    'created_at' => $o->created_at?->toIso8601String(),
                ]),
                'point_history' => DB::table('point_entries')
                    ->join('online_orders', 'online_orders.id', '=', 'point_entries.online_order_id')
                    ->where('point_entries.customer_account_id', $customer->id)
                    ->orderByDesc('point_entries.id')->limit(20)
                    ->get(['point_entries.id', 'point_entries.type', 'point_entries.points', 'online_orders.code']),
            ],
        ]);
    }

    /** Batalkan pesanan milik sendiri selama belum diproses. */
    public function cancel(Request $request, string $code, MidtransService $midtrans)
    {
        $customer = $this->current($request);
        $mine = fn () => OnlineOrder::where('customer_account_id', $customer->id)->where('code', $code);

        // Cek pembayaran terbaru dulu agar status refund tidak keliru.
        $order = $mine()->firstOrFail();
        if ($order->payment_status === 'pending' && $order->payment_url) {
            try {
                $midtrans->syncStatus($order);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $order = DB::transaction(function () use ($mine) {
            $order = $mine()->lockForUpdate()->firstOrFail();
            abort_unless($order->cancellableByCustomer(), 422, 'Pesanan sudah diproses atau selesai, tidak bisa dibatalkan.');
            $order->update(['status' => 'dibatalkan']);

            return $order;
        });

        return response()->json(['stage' => $order->stage()]);
    }

    /** Foto disimpan di disk privat; hanya pemilik akun yang bisa mengambilnya. */
    public function avatar(Request $request)
    {
        $path = $this->current($request)->avatar_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404, 'Foto profil belum tersedia.');

        return Storage::disk('local')->response($path);
    }

    public function updateAvatar(Request $request)
    {
        $customer = $this->current($request);
        $request->validate(['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']], [
            'avatar.*' => 'Foto harus JPG, PNG, atau WebP, maksimal 2 MB.',
        ]);

        $path = $request->file('avatar')->store('customer-avatars', 'local');
        abort_unless($path, 500, 'Foto gagal disimpan.');
        $this->replaceAvatar($customer, $path);

        return response()->json(['success' => true]);
    }

    public function deleteAvatar(Request $request)
    {
        $this->replaceAvatar($this->current($request), null);

        return response()->json(['success' => true]);
    }

    private function replaceAvatar(CustomerAccount $customer, ?string $path): void
    {
        $old = $customer->avatar_path;
        $customer->forceFill(['avatar_path' => $path])->save();
        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }

    public function update(Request $request)
    {
        $customer = $this->current($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'current_password' => ['nullable', 'required_with:password', 'string'],
            'password' => ['nullable', 'string', 'min:8', 'max:72'],
        ], [
            'current_password.required_with' => 'Isi kata sandi saat ini.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        $customer->name = $data['name'];

        if (! empty($data['password'])) {
            abort_unless(Hash::check($data['current_password'], $customer->password), 422, 'Kata sandi saat ini salah.');
            $customer->password = $data['password'];
            // Keluarkan perangkat lain.
            DB::table('customer_tokens')->where('customer_account_id', $customer->id)
                ->where('token_hash', '!=', hash('sha256', $request->bearerToken()))->delete();
        }

        $customer->save();

        return response()->json(['success' => true]);
    }

    public function logout(Request $request)
    {
        DB::table('customer_tokens')->where('token_hash', hash('sha256', (string) $request->bearerToken()))->delete();

        return response()->json(['success' => true]);
    }

    private function current(Request $request): CustomerAccount
    {
        $customer = CustomerAccount::fromRequest($request);
        abort_unless($customer, 401, 'Silakan masuk.');

        return $customer;
    }

    private function normalize(Request $request): void
    {
        $request->merge(['phone' => CustomerAccount::normalizePhone((string) $request->input('phone'))]);
    }
}
