<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  // Kolom sudah dibuat oleh 2026_12_14_000005; lewati agar migrasi tidak gagal
  if (! Schema::hasColumn('users', 'is_active')) {
   Schema::table('users', function (Blueprint $table) { $table->boolean('is_active')->default(true)->after('outlet'); });
  }
 }
 public function down(): void {}
};
