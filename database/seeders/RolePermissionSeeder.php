<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Daftar permission & peran bawaan. Super Admin dapat mengubah pemetaan ini
 * dari menu Hak Akses; seeder ini hanya nilai awal.
 */
class RolePermissionSeeder extends Seeder
{
    public const PERMISSIONS = [
        'Dashboard' => ['dashboard.view' => 'Melihat dashboard', 'dashboard.finance' => 'Melihat angka keuangan di dashboard'],
        'Kasir (POS)' => [
            'pos.access' => 'Melakukan transaksi penjualan', 'pos.discount' => 'Memberi diskon manual tanpa batas',
            'pos.void' => 'Mengajukan void transaksi', 'pos.refund' => 'Memproses retur & refund',
            'pos.authorize' => 'Memberi otorisasi (PIN supervisor)', 'pos.reprint' => 'Cetak ulang struk',
            'pos.history.all' => 'Melihat semua riwayat transaksi', 'shift.manage' => 'Buka/tutup kas & kas masuk/keluar',
            'shift.view_all' => 'Melihat semua shift kasir',
        ],
        'Master Data' => [
            'products.view' => 'Melihat produk', 'products.manage' => 'Mengelola produk & harga',
            'products.import' => 'Import/export produk Excel', 'products.barcode' => 'Generate & cetak barcode',
            'categories.manage' => 'Mengelola kategori, merek, satuan', 'suppliers.view' => 'Melihat supplier',
            'suppliers.manage' => 'Mengelola supplier', 'customers.view' => 'Melihat pelanggan',
            'customers.manage' => 'Mengelola pelanggan & member', 'promotions.manage' => 'Mengelola promosi & voucher',
            'locations.manage' => 'Mengelola lokasi/gudang',
        ],
        'Persediaan' => [
            'inventory.view' => 'Melihat stok, kartu stok, batch', 'inventory.adjust' => 'Stok masuk/keluar, penyesuaian, rusak, kedaluwarsa',
            'inventory.opname' => 'Stock opname', 'inventory.transfer' => 'Transfer stok antar lokasi',
        ],
        'Pembelian' => [
            'purchase.request' => 'Membuat purchase request', 'purchase.order' => 'Membuat purchase order',
            'purchase.approve' => 'Menyetujui PR & PO', 'purchase.receive' => 'Menerima barang',
            'purchase.invoice' => 'Invoice & pembayaran supplier', 'purchase.return' => 'Retur ke supplier',
        ],
        'AI Prediksi' => [
            'ai.view' => 'Melihat dashboard & prediksi AI', 'ai.manage' => 'Train/retrain/generate prediksi',
            'ai.config' => 'Mengatur parameter AI',
        ],
        'Laporan' => [
            'reports.sales' => 'Laporan penjualan', 'reports.finance' => 'Laporan keuangan',
            'reports.inventory' => 'Laporan persediaan', 'reports.ai' => 'Laporan AI', 'reports.promotions' => 'Laporan efektivitas promosi',
            'expenses.manage' => 'Mencatat pengeluaran operasional',
        ],
        'Sistem' => [
            'users.manage' => 'Mengelola akun pengguna', 'roles.manage' => 'Mengatur hak akses',
            'settings.manage' => 'Pengaturan identitas & aplikasi', 'audit.view' => 'Melihat audit log',
            'backup.manage' => 'Backup & restore database',
        ],
    ];

    public const ROLES = [
        'super-admin' => ['Super Admin', 'Akses penuh seluruh sistem', ['*']],
        'admin' => ['Admin Swalayan', 'Mengelola produk, stok, supplier, pembelian, pegawai operasional', [
            'dashboard.view', 'dashboard.finance', 'pos.history.all', 'pos.reprint', 'pos.authorize', 'shift.view_all',
            'products.view', 'products.manage', 'products.import', 'products.barcode', 'categories.manage',
            'suppliers.view', 'suppliers.manage', 'customers.view', 'customers.manage', 'promotions.manage', 'locations.manage',
            'inventory.view', 'inventory.adjust', 'inventory.opname', 'inventory.transfer',
            'purchase.request', 'purchase.order', 'purchase.receive', 'purchase.invoice', 'purchase.return',
            'ai.view', 'reports.sales', 'reports.finance', 'reports.inventory', 'reports.ai', 'reports.promotions',
            'expenses.manage', 'users.manage',
        ]],
        'manager' => ['Manajer', 'Memantau penjualan & stok, menyetujui pembelian, memantau AI', [
            'dashboard.view', 'dashboard.finance', 'pos.history.all', 'pos.authorize', 'pos.reprint', 'shift.view_all',
            'products.view', 'suppliers.view', 'customers.view', 'inventory.view', 'purchase.approve',
            'ai.view', 'ai.manage', 'reports.sales', 'reports.finance', 'reports.inventory', 'reports.ai', 'reports.promotions',
        ]],
        'cashier' => ['Kasir', 'Transaksi penjualan, cetak struk, riwayat milik sendiri', [
            'dashboard.view', 'pos.access', 'pos.void', 'pos.refund', 'pos.reprint', 'shift.manage', 'products.view', 'customers.view',
        ]],
        'warehouse' => ['Petugas Gudang', 'Penerimaan barang, stok, opname, barang rusak & kedaluwarsa', [
            'dashboard.view', 'products.view', 'inventory.view', 'inventory.adjust', 'inventory.opname', 'inventory.transfer',
            'purchase.receive', 'purchase.return', 'products.barcode',
        ]],
        'purchasing' => ['Petugas Pembelian', 'Supplier, purchase order, kebutuhan barang, rekomendasi AI', [
            'dashboard.view', 'products.view', 'suppliers.view', 'suppliers.manage', 'inventory.view',
            'purchase.request', 'purchase.order', 'purchase.invoice', 'ai.view', 'reports.inventory', 'reports.ai',
        ]],
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $group => $items) {
            foreach ($items as $key => $name) {
                Permission::updateOrCreate(['key' => $key], ['name' => $name, 'group' => $group]);
            }
        }
        $all = Permission::pluck('id', 'key');
        foreach (self::ROLES as $slug => [$name, $desc, $perms]) {
            $role = Role::updateOrCreate(['slug' => $slug], ['name' => $name, 'description' => $desc, 'is_system' => true]);
            if ($perms !== ['*'] && $role->wasRecentlyCreated) {
                $role->permissions()->sync($all->only($perms)->values());
            } elseif ($perms !== ['*'] && $role->permissions()->count() === 0) {
                $role->permissions()->sync($all->only($perms)->values());
            }
        }
    }
}
