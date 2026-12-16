<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['username' => 'required|string', 'password' => 'required|string']);
        $user = User::where('username', $data['username'])->orWhere('email', $data['username'])->first();
        abort_unless($user && Hash::check($data['password'], $user->password) && $user->is_active, 422, 'Username atau password salah.');

        return response()->json([
            'token' => $user->createToken('pos', ['*'], now()->addHours(12))->plainTextToken,
            'user' => $this->profile($user),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['success' => true]);
    }

    private function profile(User $user): array
    {
        return [
            ...$user->only('id', 'name', 'outlet'),
            'role' => $user->getRoleNames()->first(),
            'permissions' => $user->hasRole('Super Admin') ? Permission::pluck('name') : $user->getAllPermissions()->pluck('name'),
        ];
    }
}
