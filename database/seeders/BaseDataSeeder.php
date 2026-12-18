<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Holiday;
use App\Models\Location;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data dasar yang dibutuhkan aplikasi agar bisa langsung dipakai:
 * lokasi, satuan, kategori standar swalayan, hari libur nasional, akun awal.
 * Akun demo memakai kata sandi sementara yang WAJIB diganti setelah login pertama.
 */
class BaseDataSeeder extends Seeder
{
    public function run(): void
    {
        Location::updateOrCreate(['code' => 'TOKO'], ['name' => 'Area Penjualan (Display)', 'type' => 'store', 'is_sales_location' => true]);
        Location::updateOrCreate(['code' => 'GDG'], ['name' => 'Gudang Utama', 'type' => 'warehouse', 'is_sales_location' => false]);

        foreach ([['Pcs', 'pcs', false], ['Bungkus', 'bks', false], ['Botol', 'btl', false], ['Kaleng', 'klg', false], ['Dus', 'dus', false],
            ['Kg', 'kg', true], ['Liter', 'L', true], ['Sachet', 'sct', false], ['Pack', 'pak', false], ['Karung', 'krg', false]] as [$n, $s, $d]) {
            Unit::updateOrCreate(['name' => $n], ['symbol' => $s, 'allow_decimal' => $d]);
        }

        $categories = [
            'MKN' => ['Makanan', ['Makanan Ringan', 'Mi Instan', 'Biskuit & Roti', 'Makanan Kaleng']],
            'MNM' => ['Minuman', ['Air Mineral', 'Minuman Ringan', 'Kopi & Teh', 'Susu']],
            'SMB' => ['Sembako', ['Beras', 'Minyak Goreng', 'Gula & Garam', 'Telur', 'Tepung']],
            'RMT' => ['Produk Rumah Tangga', ['Deterjen', 'Pembersih Lantai', 'Sabun Cuci Piring', 'Tisu']],
            'PRW' => ['Perawatan Tubuh', ['Sabun Mandi', 'Sampo', 'Pasta Gigi', 'Perawatan Kulit']],
            'DPR' => ['Peralatan Dapur', ['Alat Masak', 'Wadah & Plastik']],
            'BYI' => ['Produk Bayi', ['Popok', 'Susu Bayi', 'Perawatan Bayi']],
            'ELK' => ['Produk Elektronik', ['Baterai', 'Lampu', 'Aksesori']],
            'LNN' => ['Produk Lainnya', ['Alat Tulis', 'Lain-lain']],
        ];
        foreach ($categories as $code => [$name, $subs]) {
            $parent = Category::updateOrCreate(['code' => $code], ['name' => $name, 'parent_id' => null]);
            foreach ($subs as $i => $sub) {
                Category::updateOrCreate(['code' => $code.'-'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT)], ['name' => $sub, 'parent_id' => $parent->id]);
            }
        }

        foreach (['Indofood', 'Wings', 'Unilever', 'Mayora', 'Nestle', 'Orang Tua', 'Garudafood', 'Sinar Mas', 'Danone', 'Kao', 'Philips', 'Panasonic', 'Generik'] as $b) {
            Brand::firstOrCreate(['name' => $b]);
        }

        // Hari libur nasional (dipakai fitur AI). Admin dapat menambah melalui menu Hari Libur.
        $holidays = [
            '2025-01-01' => 'Tahun Baru Masehi', '2025-01-29' => 'Tahun Baru Imlek', '2025-03-29' => 'Hari Suci Nyepi',
            '2025-03-31' => 'Idul Fitri', '2025-04-01' => 'Idul Fitri', '2025-04-18' => 'Wafat Isa Almasih', '2025-05-01' => 'Hari Buruh',
            '2025-05-12' => 'Hari Raya Waisak', '2025-05-29' => 'Kenaikan Isa Almasih', '2025-06-01' => 'Hari Lahir Pancasila',
            '2025-06-06' => 'Idul Adha', '2025-06-27' => 'Tahun Baru Islam', '2025-08-17' => 'Hari Kemerdekaan RI',
            '2025-09-05' => 'Maulid Nabi', '2025-12-25' => 'Hari Raya Natal',
            '2026-01-01' => 'Tahun Baru Masehi', '2026-01-16' => 'Isra Mikraj', '2026-02-17' => 'Tahun Baru Imlek',
            '2026-03-19' => 'Hari Suci Nyepi', '2026-03-20' => 'Idul Fitri', '2026-03-21' => 'Idul Fitri', '2026-04-03' => 'Wafat Isa Almasih',
            '2026-05-01' => 'Hari Buruh', '2026-05-14' => 'Kenaikan Isa Almasih', '2026-05-27' => 'Idul Adha', '2026-05-31' => 'Hari Raya Waisak',
            '2026-06-01' => 'Hari Lahir Pancasila', '2026-06-16' => 'Tahun Baru Islam', '2026-08-17' => 'Hari Kemerdekaan RI',
            '2026-08-25' => 'Maulid Nabi', '2026-12-25' => 'Hari Raya Natal', '2027-01-01' => 'Tahun Baru Masehi',
        ];
        foreach ($holidays as $date => $name) {
            Holiday::updateOrCreate(['date' => $date], ['name' => $name]);
        }

        $users = [
            ['superadmin', 'Super Administrator', 'super-admin'],
            ['admin', 'Admin Swalayan', 'admin'],
            ['manajer', 'Manajer Toko', 'manager'],
            ['kasir1', 'Kasir Satu', 'cashier'],
            ['kasir2', 'Kasir Dua', 'cashier'],
            ['gudang', 'Petugas Gudang', 'warehouse'],
            ['pembelian', 'Petugas Pembelian', 'purchasing'],
        ];
        foreach ($users as [$username, $name, $role]) {
            User::updateOrCreate(['username' => $username], [
                'name' => $name,
                'email' => $username.'@smartmart.test',
                'role_id' => Role::where('slug', $role)->value('id'),
                'password' => 'password123',
                'pin' => in_array($role, ['manager', 'admin', 'super-admin'], true) ? bcrypt('123456') : null,
                'is_active' => true,
            ]);
        }
    }
}
