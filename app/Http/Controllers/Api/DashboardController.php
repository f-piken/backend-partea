<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Expense, Inventory, Product, Transaction};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    // Modal barang terjual, berdasarkan HPP menu (tarik tunai tidak dihitung)
    public static function costOf(array $items): float
    {
        $goods = collect($items)->reject(fn ($i) => $i['isWithdrawal'] ?? false);
        $costs = Product::withTrashed()->whereIn('name', $goods->pluck('name'))->pluck('cost_price', 'name');

        return $goods->sum(fn ($i) => $i['qty'] * (float) ($costs[$i['name']] ?? 0));
    }

    public function index(Request $request)
    {
        $range = $request->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        $user = $request->user();
        $outlet = $user->can('outlets.all') ? null : $user->outlet;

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
            ->sum('amount');

        $metrics = ['revenue' => $revenue, 'orders' => $rows->count(), 'expenses' => $expenses, 'net' => $revenue - $expenses];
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
            'payments' => $rows->groupBy(fn ($t) => $t->data['pay'])
                ->map(fn ($group, $name) => ['name' => $name, 'total' => $group->sum($sales)])
                ->values(),
            'recent' => $rows->take(5)->map(fn ($t) => [
                'id' => ltrim($t->data['id'], '#'),
                'type' => $t->data['type'] ?? '-',
                'time' => $time($t)->format('H:i'),
                'items' => collect($t->data['items'])->sum('qty'),
                'payment' => $t->data['pay'],
                'total' => $t->data['total'],
            ])->values(),
            'lowStock' => Inventory::whereColumn('stock', '<', 'min')
                ->when($outlet, fn ($q) => $q->where('outlet', $outlet))
                ->get()->map(fn ($i) => ['name' => $i->name, 'quantity' => "{$i->stock} {$i->unit}"]),
        ]);
    }
}
