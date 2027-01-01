<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{PaymentProof, Transaction};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PaymentProofController extends Controller
{
    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('kasir.create') || $user->can('transactions.create'), 403, 'Tidak memiliki izin mengunggah bukti pembayaran.');
        $request->validate(['photo' => 'required|image|mimes:jpg,jpeg,png|max:4096']);

        // Disk "local" tidak bisa diakses lewat URL publik.
        $path = $request->file('photo')->store('payment-proofs/' . now()->format('Y/m'), 'local');
        abort_unless($path, 500, 'Foto gagal disimpan.');

        $proof = PaymentProof::create(['user_id' => $user->id, 'path' => $path]);

        return response()->json(['id' => $proof->id]);
    }

    public function show(Request $request, string $transactionId)
    {
        $user = $request->user();
        abort_unless($user->can('transactions.view'), 403, 'Tidak memiliki izin melihat bukti pembayaran.');
        $data = Transaction::findOrFail($transactionId)->data;
        abort_unless(! empty($data['paymentProof']), 404, 'Transaksi ini tidak memiliki foto bukti.');
        abort_unless($user->can('outlets.all') || ($data['outlet'] ?? null) === $user->outlet, 403, 'Transaksi milik outlet lain.');

        $proof = PaymentProof::where('transaction_id', $transactionId)->latest()->firstOrFail();
        abort_if($proof->file_deleted_at || ! Storage::disk('local')->exists($proof->path), 410, 'Foto sudah dihapus (lebih dari 30 hari).');

        return Storage::disk('local')->response($proof->path, null, ['Cache-Control' => 'private, no-store']);
    }
}
