<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Outlet, OutletQris};
use App\Support\ActiveOutlet;
use Illuminate\Http\Request;

class QrisController extends Controller
{
    // QRIS milik cabang yang sedang aktif (dipakai Kasir).
    public function show(Request $request)
    {
        abort_unless(collect(['qris.view','qris.manage','transactions.create','kasir.view'])->contains(fn ($p) => $request->user()?->can($p)), 403, 'Tidak memiliki izin melihat QRIS.');
        $name = ActiveOutlet::resolve($request);
        abort_if(blank($name), 422, 'Pilih satu outlet aktif terlebih dahulu.');
        $outlet = Outlet::where('name', $name)->first();

        return response()->json(['data' => $outlet ? OutletQris::where('outlet_id', $outlet->id)->first() : null]);
    }

    // Daftar semua cabang beserta QRIS-nya (halaman pengaturan).
    public function index(Request $request)
    {
        abort_unless($request->user()?->can('qris.view') || $request->user()?->can('qris.manage'), 403, 'Tidak memiliki izin melihat QRIS.');
        $qris = OutletQris::all()->keyBy('outlet_id');

        return response()->json(['data' => Outlet::where('is_active', true)->orderBy('name')->get()
            ->map(fn ($outlet) => ['id' => $outlet->id, 'name' => $outlet->name, 'qris' => $qris->get($outlet->id)])]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()?->can('qris.manage'), 403, 'Tidak memiliki izin mengubah QRIS.');
        $input = $request->validate([
            'outlet_id' => 'required|integer|exists:outlets,id',
            'payload' => 'required|string|max:1000',
        ]);
        $payload = $input['payload'];
        $tags = $this->parse($payload);
        abort_unless(
            str_starts_with($payload, '000201')
                && $this->crc(substr($payload, 0, -4)) === strtoupper(substr($payload, -4))
                && isset($tags['59'], $tags['60']),
            422,
            'QRIS tidak valid.'
        );

        $qris = OutletQris::updateOrCreate(['outlet_id' => $input['outlet_id']], [
            'payload' => $payload,
            'merchant' => $tags['59'],
            'city' => $tags['60'],
            'updated_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $qris]);
    }

    private function onlySuperAdmin(Request $request): void
    {
        abort_unless($request->user()->hasRole('Super Admin'), 403, 'Hanya Super Admin yang boleh mengatur QRIS.');
    }

    private function parse(string $payload): array
    {
        $tags = [];
        for ($i = 0; $i + 4 <= strlen($payload); $i += 4 + $length) {
            $length = (int) substr($payload, $i + 2, 2);
            $tags[substr($payload, $i, 2)] = substr($payload, $i + 4, $length);
        }

        return $tags;
    }

    private function crc(string $text): string
    {
        $crc = 0xFFFF;
        foreach (str_split($text) as $char) {
            $crc ^= ord($char) << 8;
            for ($i = 0; $i < 8; $i++) {
                $crc = (($crc & 0x8000) ? ($crc << 1) ^ 0x1021 : $crc << 1) & 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }
}
