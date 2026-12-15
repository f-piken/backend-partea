<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    private function actor(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor && $actor->can('users.manage'), 403, 'Anda tidak memiliki izin mengelola role.');
        return $actor;
    }

    private function actorLevel($actor): int
    {
        return (int) $actor->roles()->max('level');
    }

    private function isCoreRole(Role $role): bool
    {
        return in_array($role->name, ['Super Admin', 'Pemilik'], true);
    }

    private function canManageRole($actor, Role $role): bool
    {
        $actorLevel = $this->actorLevel($actor);
        if ($this->isCoreRole($role) || (int) $role->level >= $actorLevel) return false;
        // Owner/Pemilik (level 100) may configure seeded subordinate roles too.
        return ! $role->is_system || $actorLevel >= 100;
    }

    private function manageableRole($actor, Role $role): void
    {
        abort_unless($this->canManageRole($actor, $role), 403, 'Role ini dilindungi atau berada pada tingkat otoritas yang tidak dapat Anda kelola.');
    }

    private function permissionCatalog(): array
    {
        return [
            'Dashboard' => ['dashboard.view' => 'Lihat dashboard'],
            'Kasir & Transaksi' => ['transactions.create' => 'Buat transaksi', 'transactions.view' => 'Lihat transaksi', 'transactions.manage' => 'Kelola transaksi'],
            'Operasional' => ['expenses.manage' => 'Kelola pengeluaran', 'menus.manage' => 'Kelola produk & menu', 'categories.manage' => 'Kelola kategori', 'units.manage' => 'Kelola satuan', 'inventory.manage' => 'Kelola inventaris & stok'],
            'Outlet' => ['outlets.manage' => 'Kelola outlet', 'outlets.all' => 'Akses semua outlet'],
            'Analisis & Sistem' => ['reports.view' => 'Lihat laporan', 'logs.view' => 'Lihat log', 'margin.view' => 'Lihat margin', 'settings.manage' => 'Kelola pengaturan', 'users.manage' => 'Kelola pengguna & role'],
        ];
    }

    public function index(Request $request)
    {
        $actor = $this->actor($request);
        $level = $this->actorLevel($actor);
        $roles = Role::query()->with('permissions')->orderByDesc('level')->get()->map(function (Role $role) use ($actor, $level) {
            return [
                'id' => $role->id,
                'name' => $role->name,
                'level' => (int) $role->level,
                'is_system' => (bool) $role->is_system,
                'permissions' => $role->permissions->pluck('name')->values(),
                'users_count' => DB::table('model_has_roles')->where('role_id', $role->id)->count(),
                'can_manage' => $this->canManageRole($actor, $role),
            ];
        });
        $actorPermissions = $actor->getAllPermissions()->pluck('name')->all();
        $catalog = collect($this->permissionCatalog())->map(fn ($items) => collect($items)->filter(fn ($label, $name) => in_array($name, $actorPermissions, true))->all())->filter()->all();

        return response()->json(['data' => $roles, 'permission_groups' => $catalog, 'actor_level' => $level]);
    }

    public function store(Request $request)
    {
        $actor = $this->actor($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9 _.-]+$/', Rule::unique('roles', 'name')->where('guard_name', 'web')],
            'level' => ['required', 'integer', 'min:1', 'max:99'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);
        abort_unless((int) $data['level'] < $this->actorLevel($actor), 403, 'Tingkat role baru harus lebih rendah dari otoritas Anda.');
        $allowed = $actor->getAllPermissions()->pluck('name')->all();
        $permissions = array_values(array_unique($data['permissions'] ?? []));
        abort_unless(empty(array_diff($permissions, $allowed)), 403, 'Anda tidak dapat memberikan hak akses yang tidak Anda miliki.');

        $role = DB::transaction(function () use ($data, $permissions) {
            $role = new Role();
            $role->forceFill(['name' => $data['name'], 'guard_name' => 'web', 'level' => $data['level'], 'is_system' => false])->save();
            $role->syncPermissions($permissions);
            return $role->load('permissions');
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return response()->json(['message' => 'Role berhasil dibuat.', 'data' => $this->serialize($role)], 201);
    }

    public function update(Request $request, Role $role)
    {
        $actor = $this->actor($request);
        $this->manageableRole($actor, $role);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100', 'regex:/^[A-Za-z0-9 _.-]+$/', Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($role->id)],
            'level' => ['sometimes', 'required', 'integer', 'min:1', 'max:99'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);
        $newLevel = (int) ($data['level'] ?? $role->level);
        abort_unless($newLevel < $this->actorLevel($actor), 403, 'Tingkat role harus tetap lebih rendah dari otoritas Anda.');
        $permissions = array_values(array_unique($data['permissions'] ?? $role->permissions->pluck('name')->all()));
        $allowed = $actor->getAllPermissions()->pluck('name')->all();
        abort_unless(empty(array_diff($permissions, $allowed)), 403, 'Anda tidak dapat memberikan hak akses yang tidak Anda miliki.');

        DB::transaction(function () use ($role, $data, $newLevel, $permissions) {
            $role->forceFill(['name' => $data['name'] ?? $role->name, 'level' => $newLevel])->save();
            $role->syncPermissions($permissions);
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return response()->json(['message' => 'Role berhasil diperbarui.', 'data' => $this->serialize($role->fresh()->load('permissions'))]);
    }

    public function destroy(Request $request, Role $role)
    {
        $actor = $this->actor($request);
        $this->manageableRole($actor, $role);
        $count = DB::table('model_has_roles')->where('role_id', $role->id)->count();
        abort_if($count > 0, 422, 'Role masih digunakan oleh pengguna. Pindahkan pengguna ke role lain terlebih dahulu.');
        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return response()->json(['message' => 'Role berhasil dihapus.']);
    }

    private function serialize(Role $role): array
    {
        return ['id' => $role->id, 'name' => $role->name, 'level' => (int) $role->level, 'is_system' => (bool) $role->is_system, 'permissions' => $role->permissions->pluck('name')->values()];
    }
}
