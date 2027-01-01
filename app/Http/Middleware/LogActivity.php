<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;

class LogActivity
{
    // Hanya kolom ini yang dicatat, sehingga password dan token tidak pernah tersimpan.
    private const FIELDS = ['name', 'username', 'page', 'outlet', 'outlet_id', 'total', 'pay', 'status', 'type', 'price', 'stock', 'quantity', 'note', 'role', 'level', 'is_active'];

    private const RESOURCES = [
        'menus' => 'menu', 'menu-order' => 'urutan menu', 'menu-image' => 'gambar menu', 'categories' => 'kategori',
        'units' => 'satuan', 'outlets' => 'outlet', 'expenses' => 'pengeluaran', 'inventory' => 'inventaris', 'payment-proofs' => 'foto bukti pembayaran', 'inventory-order' => 'urutan inventaris',
        'stock-adjustments' => 'pengurangan stok', 'transactions' => 'transaksi', 'users' => 'pengguna',
        'roles' => 'role', 'qris' => 'QRIS', 'profile' => 'profil', 'customers' => 'customer', 'orders' => 'pesanan',
    ];

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (! $request->isMethod('GET')) {
            try {
                $this->record($request, $response);
            } catch (\Throwable $error) {
                report($error); // Kegagalan log tidak boleh menggagalkan transaksi.
            }
        }

        return $response;
    }

    private function record(Request $request, $response): void
    {
        $status = $response->getStatusCode();
        $login = $request->is('api/login', 'api/login/admin');
        // Log aktivitas hanya untuk staf, login customer tidak dicatat.
        if ($login && $status < 400 && ($response->getData(true)['type'] ?? '') === 'customer') return;
        $user = $request->user() ?? ($login ? User::where('username', (string) $request->input('username'))->first() : null);
        $details = array_filter($request->only(self::FIELDS), fn ($v) => is_scalar($v));

        ActivityLog::create([
            'user_id' => $user?->id,
            'user_name' => $user?->name ?? (string) str($request->input('username'))->limit(100),
            'role' => $user?->getRoleNames()->first(),
            'outlet' => (string) str($request->header('X-Active-Outlet') ?: $user?->outlet)->limit(140),
            'action' => $this->describe($request, $login) . ($status >= 400 ? ' (gagal)' : ''),
            'method' => $request->method(),
            'path' => (string) str($request->path())->limit(250),
            'status' => $status,
            'details' => $details ?: null,
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 250),
        ]);
    }

    private function describe(Request $request, bool $login): string
    {
        if ($login) return 'Login';
        if ($request->is('api/logout')) return 'Logout';
        if ($request->is('api/activity')) return 'Membuka halaman';
        if ($request->is('api/profile/password')) return 'Mengubah password';

        $parts = $request->segments();
        array_shift($parts); // api
        if (($parts[0] ?? '') === 'sync') array_shift($parts);
        $name = self::RESOURCES[$parts[0] ?? ''] ?? ($parts[0] ?? 'data');

        if ($request->isMethod('DELETE')) return "Menghapus {$name}";
        if (($parts[0] ?? '') === 'expenses' && ($parts[2] ?? '') === 'cancel') return "Membatalkan pengeluaran {$parts[1]}";
        if (($parts[0] ?? '') === 'transactions') {
            if (($parts[2] ?? '') === 'cancel') return "Membatalkan transaksi {$parts[1]}";
            if (($parts[2] ?? '') === 'edit') return "Mengedit transaksi {$parts[1]}";
            return $request->input('status') === 'Dibatalkan' ? 'Membatalkan transaksi' : 'Menyimpan transaksi ' . ($parts[1] ?? '');
        }

        return "Menyimpan {$name}";
    }
}
