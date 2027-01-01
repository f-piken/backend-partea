<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->validate([
            'q' => 'nullable|string|max:100',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'page' => 'nullable|integer|min:1',
        ]);
        $zone = config('app.timezone');
        if (! $request->user()->can('logs.filter.date')) {
            $today = now($zone)->toDateString();
            $filter['from'] = $today . ' 00:00:00';
            $filter['to'] = $today . ' 23:59:59';
        }

        $logs = ActivityLog::query()
            ->when($filter['q'] ?? null, fn ($query, $q) => $query->where(fn ($w) => $w
                ->where('user_name', 'like', "%{$q}%")->orWhere('action', 'like', "%{$q}%")->orWhere('outlet', 'like', "%{$q}%")))
            ->when($filter['from'] ?? null, fn ($query, $v) => $query->where('created_at', '>=', Carbon::parse($v)->setTimezone($zone)))
            ->when($filter['to'] ?? null, fn ($query, $v) => $query->where('created_at', '<=', Carbon::parse($v)->setTimezone($zone)))
            ->latest('id')
            ->paginate(50);

        return response()->json($logs);
    }

    // Dipanggil saat pengguna membuka halaman; pencatatannya dilakukan middleware.
    public function visit(Request $request)
    {
        $request->validate(['page' => 'required|string|max:100']);

        return response()->json(['success' => true]);
    }
}
