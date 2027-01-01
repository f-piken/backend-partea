<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    private function actor(Request $request): User
    {
        $actor = $request->user();
        $needed = match (request()->method()) { 'GET' => ['users.view', 'users.manage'], 'POST' => ['users.create', 'users.manage'], 'PUT', 'PATCH' => ['users.edit', 'users.status', 'users.assign_role', 'users.manage'], 'DELETE' => ['users.delete', 'users.manage'], default => ['users.manage'] };
        abort_unless($actor && ($actor->hasAnyRole(['Super Admin', 'Pemilik']) || collect($needed)->contains(fn ($p) => $actor->can($p))), 403, 'Anda tidak memiliki izin untuk tindakan pengguna ini.');
        return $actor;
    }

    private function rank(User $user): int
    {
        return (int) ($user->roles()->max('level') ?? 0);
    }

    private function isSuperAdmin(User $user): bool
    {
        return $user->hasRole('Super Admin');
    }

    private function assertCanManage(User $actor, User $target): void
    {
        abort_if($actor->is($target), 403, 'Anda tidak dapat mengubah akun sendiri melalui halaman ini.');

        // Akun Super Admin sepenuhnya tersembunyi dan tidak dapat disentuh Pemilik.
        if ($this->isSuperAdmin($target) && ! $this->isSuperAdmin($actor)) {
            abort(404);
        }

        abort_unless($this->rank($actor) > $this->rank($target), 403,
            'Anda hanya dapat mengelola pengguna dengan otoritas lebih rendah.');
    }

    private function allowedRoles(User $actor): array
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->where('level', '<', $this->rank($actor))
            ->when(! $this->isSuperAdmin($actor), fn ($q) => $q->where('name', '!=', 'Super Admin'))
            ->orderByDesc('level')
            ->pluck('name')->all();
    }

    public function index(Request $request)
    {
        $actor = $this->actor($request);
        $rank = $this->rank($actor);

        $query = User::with('roles')->orderBy('name');

        // Pemilik tidak menerima data Super Admin dari API sama sekali.
        if (! $this->isSuperAdmin($actor)) {
            $query->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin')->where('guard_name', 'web'));
        }

        $users = $query->get()->map(function (User $user) use ($actor, $rank) {
            $role = $user->getRoleNames()->first();
            $targetRank = $this->rank($user);

            return [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'phone' => $user->phone,
                'outlet' => $user->outlet,
                'role' => $role,
                'status' => $user->is_active ? 'Aktif' : 'Nonaktif',
                'is_active' => (bool) $user->is_active,
                'can_manage' => ! $actor->is($user)
                    && $rank > $targetRank
                    && ($this->isSuperAdmin($actor) || ! $user->hasRole('Super Admin')),
            ];
        });

        return response()->json([
            'data' => $users,
            'roles' => $this->allowedRoles($actor),
            'outlets' => \App\Models\Outlet::when(! $actor->can('outlets.all'), fn ($q) => $q->where('name', $actor->outlet))->orderBy('name')->pluck('name')->prepend($actor->can('outlets.all') ? 'Semua Outlet' : $actor->outlet)->values(),
        ]);
    }

    public function store(Request $request)
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('users.assign_role') || $actor->can('users.manage'), 403, 'Tidak memiliki izin memasangkan role ke pengguna.');
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'username' => 'required|string|max:50|alpha_dash|unique:users,username',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'required|string',
            'outlet' => 'required|string|max:150',
            'is_active' => 'sometimes|boolean',
        ]);

        abort_unless(in_array($data['role'], $this->allowedRoles($actor), true), 403,
            'Anda tidak dapat membuat pengguna dengan role setara atau lebih tinggi.');

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'outlet' => $data['outlet'],
                'is_active' => $data['is_active'] ?? true,
            ]);
            $user->syncRoles([$data['role']]);
            return $user;
        });

        return response()->json(['message' => 'Pengguna berhasil dibuat.', 'user' => $this->serialize($user)], 201);
    }

    public function update(Request $request, User $user)
    {
        $actor = $this->actor($request);
        $this->assertCanManage($actor, $user);
        $keys = array_keys($request->all());
        if ($request->filled('role') && $request->input('role') !== $user->getRoleNames()->first()) {
            abort_unless($actor->can('users.assign_role') || $actor->can('users.manage'), 403, 'Tidak memiliki izin memasangkan role ke pengguna.');
        }
        if (count($keys) === 1 && $keys[0] === 'is_active') {
            abort_unless($actor->can('users.status') || $actor->can('users.manage'), 403, 'Tidak memiliki izin mengubah status pengguna.');
        } elseif (count($keys) === 1 && $keys[0] === 'role') {
            abort_unless($actor->can('users.assign_role') || $actor->can('users.manage'), 403, 'Tidak memiliki izin memasangkan role.');
        } else {
            abort_unless($actor->can('users.edit') || $actor->can('users.manage'), 403, 'Tidak memiliki izin mengedit pengguna.');
        }

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:150',
            'username' => ['sometimes', 'required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => 'nullable|string|max:30',
            'outlet' => 'sometimes|required|string|max:150',
            'role' => 'sometimes|required|string',
            'is_active' => 'sometimes|boolean',
            'password' => 'nullable|string|min:8|confirmed',
        ]);

        if (isset($data['role'])) {
            abort_unless(in_array($data['role'], $this->allowedRoles($actor), true), 403,
                'Anda tidak dapat menetapkan role dengan otoritas setara atau lebih tinggi.');
        }

        DB::transaction(function () use ($user, $data) {
            $newRole = $data['role'] ?? null;
            unset($data['role']);

            if (!empty($data['password'])) {
                $data['password'] = Hash::make($data['password']);
                $user->tokens()->delete();
            } else {
                unset($data['password']);
            }

            $user->fill($data)->save();

            if ($newRole) {
                $user->syncRoles([$newRole]);
            }

            if (array_key_exists('is_active', $data) && ! $data['is_active']) {
                $user->tokens()->delete();
            }
        });

        return response()->json(['message' => 'Pengguna berhasil diperbarui.', 'user' => $this->serialize($user->fresh())]);
    }

    public function destroy(Request $request, User $user)
    {
        $actor = $this->actor($request);
        $this->assertCanManage($actor, $user);
        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => 'Pengguna berhasil dihapus.']);
    }

    private function serialize(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'phone' => $user->phone,
            'outlet' => $user->outlet,
            'role' => $user->getRoleNames()->first(),
            'status' => $user->is_active ? 'Aktif' : 'Nonaktif',
            'is_active' => (bool) $user->is_active,
        ];
    }
}
