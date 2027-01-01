<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerAccount;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    /** Satu pintu login: akun staf (username) atau akun customer (nomor WhatsApp). */
    public function login(Request $request)
    {
        $data = $request->validate(['username' => 'required|string', 'password' => 'required|string']);

        $user = User::where('username', $data['username'])->first();
        if ($user && Hash::check($data['password'], $user->password)) {
            abort_unless($user->is_active, 403, 'Akun Anda nonaktif. Hubungi administrator.');
            abort_unless($user->getRoleNames()->isNotEmpty(), 403, 'Akun Anda belum memiliki role. Hubungi administrator.');

            return response()->json([
                'type' => 'staff',
                'token' => $user->createToken('pos', ['*'], now()->addHours(12))->plainTextToken,
                'user' => $this->profile($user),
            ]);
        }

        $phone = CustomerAccount::normalizePhone($data['username']);
        $customer = $phone !== '' ? CustomerAccount::where('phone', $phone)->first() : null;
        abort_unless($customer && Hash::check($data['password'], $customer->password), 422, 'Username/nomor WhatsApp atau kata sandi salah.');

        return response()->json(['type' => 'customer', 'token' => $customer->issueToken()]);
    }

    public function user(Request $request)
    {
        return response()->json(['user' => $this->profile($request->user())]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->phone = $data['phone'] ?? null;
        if ($request->hasFile('avatar')) {
            if ($user->avatar_path) Storage::disk('local')->delete($user->avatar_path);
            $user->avatar_path = $request->file('avatar')->store('avatars', 'local');
        }
        $user->save();
        return response()->json(['message' => 'Profil berhasil diperbarui.', 'user' => $this->profile($user->fresh())]);
    }

    public function avatar(Request $request)
    {
        $path = $request->user()->avatar_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404, 'Foto profil belum tersedia.');
        return Storage::disk('local')->response($path);
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        abort_unless(Hash::check($data['current_password'], $request->user()->password), 422, 'Password saat ini tidak sesuai.');
        $request->user()->update(['password' => Hash::make($data['password'])]);
        return response()->json(['message' => 'Password berhasil diperbarui.']);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['success' => true]);
    }

    private function profile(User $user): array
    {
        return [
            ...$user->only('id', 'name', 'email', 'phone', 'outlet'),
            'avatar_version' => optional($user->updated_at)->timestamp,
            'avatar_url' => $user->avatar_path ? url('/api/profile/avatar') : null,
            'role' => $user->getRoleNames()->first(),
            'is_active' => (bool) $user->is_active,
            'permissions' => $user->hasAnyRole(['Super Admin', 'Pemilik'])
                ? \Spatie\Permission\Models\Permission::where('guard_name', 'web')->pluck('name')
                : $user->getAllPermissions()->pluck('name'),
        ];
    }
}
