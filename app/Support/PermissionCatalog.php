<?php

namespace App\Support;

/** Satu sumber definisi permission untuk seeder dan UI pengelolaan role. */
class PermissionCatalog
{
    public static function groups(): array
    {
        return [
            'Dashboard' => [
                'dashboard.view' => 'Lihat dashboard',
                'dashboard.filter.date' => 'Gunakan filter tanggal dashboard',
                'dashboard.filter.outlet' => 'Ganti filter outlet dashboard',
            ],
            'Kasir' => [
                'kasir.view' => 'Buka halaman kasir', 'kasir.create' => 'Buat pesanan/transaksi kasir',
                'kasir.cash_withdrawal' => 'Catat tarik tunai', 'kasir.split_payment' => 'Gunakan pembayaran gabungan',
                'kasir.staff_consumption' => 'Proses konsumsi karyawan', 'kasir.select_outlet' => 'Pilih outlet transaksi',
            ],
            'Transaksi' => [
                'transactions.view' => 'Lihat daftar transaksi', 'transactions.filter.date' => 'Gunakan filter tanggal transaksi',
                'transactions.filter.outlet' => 'Gunakan filter outlet transaksi', 'transactions.create' => 'Buat transaksi',
                'transactions.edit' => 'Edit transaksi tersimpan', 'transactions.cancel' => 'Batalkan transaksi',
                'transactions.delete' => 'Hapus transaksi', 'transactions.print' => 'Cetak struk',
'transactions.manage' => 'Akses penuh pengelolaan transaksi',
            ],
            'Pesanan Online' => [
                'orders.view' => 'Lihat pesanan customer', 'orders.manage' => 'Proses/batalkan pesanan customer',
                'orders.cancel_processed' => 'Batalkan pesanan yang sudah diproses',
                'orders.refund' => 'Tandai dana sudah dikembalikan', 'orders.delete' => 'Hapus pesanan customer',
            ],
            'Pengeluaran' => [
                'expenses.view' => 'Lihat pengeluaran', 'expenses.filter.date' => 'Gunakan filter tanggal pengeluaran',
                'expenses.filter.outlet' => 'Gunakan filter outlet pengeluaran', 'expenses.create' => 'Tambah pengeluaran',
                'expenses.edit' => 'Edit pengeluaran', 'expenses.cancel' => 'Batalkan pengeluaran',
                'expenses.delete' => 'Hapus pengeluaran', 'expenses.manage' => 'Akses penuh pengelolaan pengeluaran',
            ],
            'Produk & Menu' => [
                'menus.view' => 'Lihat produk & menu', 'menus.create' => 'Tambah produk & menu',
                'menus.edit' => 'Edit produk & menu', 'menus.delete' => 'Hapus produk & menu',
                'menus.status' => 'Ubah status aktif/nonaktif menu', 'menus.price' => 'Ubah harga jual',
                'menus.recipe' => 'Ubah resep/BOM', 'menus.image' => 'Unggah/ganti gambar menu',
                'menus.outlets' => 'Atur ketersediaan menu per outlet', 'menus.reorder' => 'Atur urutan menu',
                'menus.manage' => 'Akses penuh pengelolaan produk & menu',
            ],
            'Kategori' => [
                'categories.view' => 'Lihat kategori', 'categories.create' => 'Tambah kategori',
                'categories.edit' => 'Edit kategori', 'categories.delete' => 'Hapus kategori', 'categories.manage' => 'Akses penuh kategori',
            ],
            'Satuan' => [
                'units.view' => 'Lihat satuan', 'units.create' => 'Tambah satuan', 'units.edit' => 'Edit satuan',
                'units.delete' => 'Hapus satuan', 'units.manage' => 'Akses penuh satuan',
            ],
            'Inventaris & Stok' => [
                'inventory.view' => 'Lihat inventaris & stok', 'inventory.create' => 'Tambah bahan inventaris',
                'inventory.edit' => 'Edit data bahan inventaris', 'inventory.delete' => 'Hapus bahan inventaris',
                'inventory.adjust' => 'Kurangi/tambah stok manual',
                'inventory.filter.outlet' => 'Pilih/filter outlet stok', 'inventory.view.details' => 'Lihat rincian stok per outlet',
                'inventory.manage' => 'Akses penuh pengelolaan inventaris',
            ],
            'Outlet' => [
                'outlets.view' => 'Lihat outlet', 'outlets.create' => 'Tambah outlet', 'outlets.edit' => 'Edit outlet',
                'outlets.delete' => 'Hapus outlet',
                'outlets.all' => 'Akses semua outlet', 'outlets.manage' => 'Akses penuh pengelolaan outlet',
            ],
            'Laporan' => [
                'reports.view' => 'Lihat laporan', 'reports.filter.date' => 'Gunakan filter tanggal laporan',
                'reports.filter.outlet' => 'Gunakan filter outlet laporan',
                'margin.view' => 'Lihat margin',
            ],
            'Pengguna & Role' => [
                'users.view' => 'Lihat daftar pengguna', 'users.create' => 'Tambah pengguna', 'users.edit' => 'Edit pengguna',
                'users.delete' => 'Hapus pengguna', 'users.status' => 'Ubah status aktif/nonaktif pengguna',
                'users.assign_role' => 'Pasangkan role ke pengguna', 'users.manage' => 'Akses penuh pengguna & role',
                'roles.view' => 'Lihat daftar role', 'roles.create' => 'Buat role', 'roles.edit' => 'Edit role/permission',
                'roles.delete' => 'Hapus role',
            ],
            'Log Aktivitas' => ['logs.view' => 'Lihat log aktivitas', 'logs.filter.date' => 'Filter tanggal log'],
            'Pengaturan & Sistem' => [
                'settings.view' => 'Lihat pengaturan', 'settings.manage' => 'Ubah pengaturan',
                'qris.view' => 'Lihat pengaturan QRIS', 'qris.manage' => 'Kelola QRIS outlet',
            ],
        ];
    }

    public static function names(): array
    {
        return array_values(array_unique([...array_keys(collect(self::groups())->flatMap(fn ($items) => $items)->all()), 'products.view', 'products.create', 'products.edit', 'products.delete']));
    }
}
