<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    private const SUPER = 'Super Admin';

    private function isSuper(Request $request): bool
    {
        return $request->user()->hasRole(self::SUPER);
    }

    // Super Admin dianggap tidak ada bagi pengguna lain
    private function visible(Request $request, User $user): void
    {
        abort_if($user->hasRole(self::SUPER) && ! $this->isSuper($request), 404);
    }

    private function needsAnotherSuper(User $user, string $message): void
    {
        abort_if(
            $user->hasRole(self::SUPER)
            && ! User::role(self::SUPER)->where('is_active', true)->where('id', '!=', $user->id)->exists(),
            422,
            $message
        );
    }

    public function index(Request $request)
    {
        $users = User::with('roles')
            ->when(! $this->isSuper($request), fn ($q) => $q->whereDoesntHave('roles', fn ($r) => $r->where('name', self::SUPER)))
            ->orderBy('name')->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'role' => $u->getRoleNames()->first(),
                'outlet' => $u->outlet,
                'status' => $u->is_active ? 'Aktif' : 'Nonaktif',
            ]);

        return response()->json(['data' => $users]);
    }

    public function roles(Request $request)
    {
        $roles = Role::when(! $this->isSuper($request), fn ($q) => $q->where('name', '!=', self::SUPER))
            ->orderBy('id')->pluck('name');

        return response()->json(['data' => $roles]);
    }

    public function save(Request $request, string $id)
    {
        $user = User::find($id);
        if ($user) {
            $this->visible($request, $user);
        }

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'username' => ['required', 'string', 'max:50', Rule::unique('users', 'username')->ignore($id)],
            'password' => ($user ? 'nullable' : 'required').'|string|min:8',
            'role' => ['required', Rule::exists('roles', 'name')],
            'outlet' => 'required|string|max:150',
            'status' => 'required|in:Aktif,Nonaktif',
        ]);

        abort_if($data['role'] === self::SUPER && ! $this->isSuper($request), 403, 'Peran tidak tersedia.');
        if ($user && ($data['role'] !== self::SUPER || $data['status'] === 'Nonaktif')) {
            $this->needsAnotherSuper($user, 'Harus ada minimal satu Super Admin aktif.');
        }
        abort_if($user && $user->id === $request->user()->id && $data['status'] === 'Nonaktif', 422, 'Anda tidak bisa menonaktifkan akun sendiri.');

        $user ??= (new User)->forceFill(['id' => $id, 'email' => $data['username'].'@partea.local']);
        $user->forceFill([
            'name' => $data['name'],
            'username' => $data['username'],
            'outlet' => $data['outlet'],
            'is_active' => $data['status'] === 'Aktif',
        ]);
        if (! empty($data['password'])) {
            $user->password = $data['password']; // otomatis di-hash
        }
        $user->save();
        $user->syncRoles($data['role']);

        // Perubahan peran, outlet, atau password berlaku di login berikutnya
        if ($user->id !== $request->user()->id) {
            $user->tokens()->delete();
        }

        return response()->json(['success' => true]);
    }

    public function destroy(Request $request, string $id)
    {
        $user = User::findOrFail($id);
        $this->visible($request, $user);
        abort_if($user->id === $request->user()->id, 422, 'Anda tidak bisa menghapus akun sendiri.');
        $this->needsAnotherSuper($user, 'Harus ada minimal satu Super Admin aktif.');

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['success' => true]);
    }
}
