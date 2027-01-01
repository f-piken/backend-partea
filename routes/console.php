<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Hapus FILE foto bukti yang berumur 30 hari. Baris database tetap disimpan.
Artisan::command('payment-proofs:purge', function () {
    $count = 0;
    \App\Models\PaymentProof::whereNull('file_deleted_at')
        ->where('created_at', '<=', now()->subDays(30))
        ->chunkById(200, function ($proofs) use (&$count) {
            $disk = \Illuminate\Support\Facades\Storage::disk('local');
            foreach ($proofs as $proof) {
                if ($disk->exists($proof->path) && ! $disk->delete($proof->path)) continue;
                $proof->update(['file_deleted_at' => now()]);
                $count++;
            }
        });
    $this->info("{$count} foto bukti dihapus.");
})->purpose('Hapus foto bukti pembayaran yang lebih dari 30 hari');

\Illuminate\Support\Facades\Schedule::command('payment-proofs:purge')->daily();

// Hapus permanen log aktivitas yang lebih dari 30 hari. Data lain tidak disentuh.
Artisan::command('activity-logs:purge', function () {
    $count = \App\Models\ActivityLog::where('created_at', '<=', now()->subDays(30))->delete();
    $this->info("{$count} log aktivitas dihapus.");
})->purpose('Hapus log aktivitas yang lebih dari 30 hari');

\Illuminate\Support\Facades\Schedule::command('activity-logs:purge')->daily();
