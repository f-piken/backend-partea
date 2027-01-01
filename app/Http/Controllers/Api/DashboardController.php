<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ActiveOutlet;
use App\Models\{Expense, Inventory, Product, Transaction};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    // Modal barang terjual, berdasarkan HPP menu (tarik tunai tidak dihitung)
    public static function costOf(array $items): float
    {
        $goods = collect($items)->reject(fn ($i) => $i['isWithdrawal'] ?? false);
        $costs = Product::withTrashed()->whereIn('name', $goods->pluck('name'))
            ->get(['name', 'cost_price', 'fix_cost'])
            ->mapWithKeys(fn ($product) => [
                $product->name => (float) $product->cost_price + (float) ($product->fix_cost ?? 0),
            ]);

        return $goods->sum(fn ($i) => $i['qty'] * (float) ($costs[$i['name']] ?? 0));
    }

    public function index(Request $request)
    {
        $range = $request->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        $user = $request->user();
        if (! $user->can('dashboard.filter.date')) {
            $range = ['from' => now('Asia/Jakarta')->toDateString(), 'to' => now('Asia/Jakarta')->toDateString()];
        }
        $outlet = $user->can('outlets.all')
            ? ($user->can('dashboard.filter.outlet') ? ActiveOutlet::resolve($request) : null)
            : $user->outlet;

        $rows = Transaction::whereBetween('data->date', [$range['from'], $range['to']])
            ->where('data->status', 'Selesai')
            ->when($outlet, fn ($q) => $q->where('data->outlet', $outlet))
            ->latest()->get();

        // Uang tarik tunai bukan omzet
        $sum = fn ($items, bool $withdrawal) => collect($items)
            ->filter(fn ($i) => (bool) ($i['isWithdrawal'] ?? false) === $withdrawal)
            ->sum(fn ($i) => $i['qty'] * $i['price']);
        $sales = fn (Transaction $t) => $t->data['total'] - $sum($t->data['items'], true);

        $revenue = $rows->sum($sales);
        $expenses = (float) Expense::whereBetween('date', [$range['from'], $range['to']])
            ->when($outlet, fn ($q) => $q->where('outlet', $outlet))
            ->where('status', '!=', 'Dibatalkan')
            ->sum('amount');

        // Jumlah cup konsumsi karyawan (transaksi berbayar "Karyawan", Rp0). Tarik tunai tidak dihitung.
        $employeeCups = (int) $rows
            ->filter(fn (Transaction $t) => ($t->data['pay'] ?? null) === 'Karyawan')
            ->sum(fn (Transaction $t) => collect($t->data['items'] ?? [])
                ->reject(fn ($i) => ($i['isWithdrawal'] ?? false) || strtolower((string) ($i['name'] ?? '')) === 'tarik tunai')
                ->sum(fn ($i) => max(0, (int) ($i['qty'] ?? 0))));

        $metrics = [
            'revenue' => $revenue,
            'orders' => $rows->count(),
            'expenses' => $expenses,
            'net' => $revenue - $expenses,
            'employee_consumption' => $employeeCups,
        ];
        if ($user->can('margin.view')) {
            $metrics['margin'] = $rows->sum(fn ($t) => $sum($t->data['items'], false) - ($t->cost ?? self::costOf($t->data['items'])));
        }

        $time = fn (Transaction $t) => Carbon::parse($t->data['createdAt'])->timezone('Asia/Jakarta');
        $oneDay = $range['from'] === $range['to'];

        return response()->json([
            'metrics' => $metrics,
            'bars' => $rows->reverse()
                ->groupBy(fn ($t) => $oneDay ? $time($t)->format('H:00') : $t->data['date'])
                ->sortKeys()
                ->map(fn ($group, $label) => ['label' => $oneDay ? $label : Carbon::parse($label)->format('d/m'), 'total' => $group->sum($sales)])
                ->values()->take(-14)->values(),
            'payments' => $rows->flatMap(function ($t) use ($sales, $sum) {
                $breakdown = $t->data['paymentBreakdown'] ?? null;
                if (is_array($breakdown)) {
                    return collect($breakdown)->map(function ($amount, $name) use ($t) {
                        $withdrawal = (float) ($t->data['cashWithdrawal'] ?? 0);
                        $adjusted = $name === 'QRIS' ? (float) $amount - $withdrawal : ($name === 'Tunai' ? (float) $amount + $withdrawal : (float) $amount);
                        return ['name' => $name, 'total' => max(0, $adjusted)];
                    });
                }
                $withdrawal = (float) ($t->data['cashWithdrawal'] ?? $sum($t->data['items'] ?? [], true));
                $method = $t->data['pay'] ?? 'Lainnya';
                if ($method === 'QRIS' && $withdrawal > 0) {
                    return [
                        ['name' => 'QRIS', 'total' => max(0, (float) $t->data['total'] - $withdrawal)],
                        ['name' => 'Tunai', 'total' => $withdrawal],
                    ];
                }
                return [['name' => $method, 'total' => $sales($t)]];
            })->groupBy('name')->map(fn ($group, $name) => ['name' => $name, 'total' => $group->sum('total')])->values(),
            'recent' => $rows->take(5)->map(fn ($t) => [
                'id' => ltrim($t->data['id'], '#'),
                'type' => $t->data['type'] ?? '-',
                'time' => $time($t)->format('H:i'),
                'items' => collect($t->data['items'])->sum('qty'),
                'payment' => $t->data['pay'],
                'total' => $t->data['total'],
            ])->values(),
            'lowStock' => Inventory::with('details.outlet')->get()->map(function ($i) use ($outlet) {
                $qty = $outlet === null ? (float) $i->details->sum('stok') : (float) ($i->details->firstWhere('outlet.name', $outlet)?->stok ?? 0);
                return ['name' => $i->name, 'quantity' => number_format($qty, 2, ',', '.') . ' ' . $i->unit, '_qty' => $qty, '_min' => (float) $i->min];
            })->filter(fn ($i) => $i['_qty'] <= $i['_min'])->map(fn ($i) => ['name' => $i['name'], 'quantity' => $i['quantity']])->values(),
        ]);
    }
}
