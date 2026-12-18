<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Voucher;
use Illuminate\Database\Seeder;

/**
 * Data master DUMMY untuk demonstrasi (bukan data riil).
 * Riwayat transaksi dibuat terpisah oleh DemoHistorySeeder.
 */
class DemoDataSeeder extends Seeder
{
    /** [nama, kode kategori induk, indeks subkategori, merek, satuan, harga beli, harga jual, track_expiry, rata-rata terjual/hari, supplier] */
    public const CATALOG = [
        ['Indomie Goreng 85g', 'MKN', 1, 'Indofood', 'Bungkus', 2650, 3500, true, 38, 'SUP001'],
        ['Indomie Soto Mie 70g', 'MKN', 1, 'Indofood', 'Bungkus', 2550, 3300, true, 22, 'SUP001'],
        ['Mie Sedaap Goreng 90g', 'MKN', 1, 'Wings', 'Bungkus', 2600, 3400, true, 25, 'SUP002'],
        ['Mie Sedaap Kari Ayam 72g', 'MKN', 1, 'Wings', 'Bungkus', 2500, 3300, true, 14, 'SUP002'],
        ['Chitato Sapi Panggang 68g', 'MKN', 0, 'Indofood', 'Bungkus', 9200, 11500, true, 9, 'SUP001'],
        ['Qtela Singkong Balado 60g', 'MKN', 0, 'Indofood', 'Bungkus', 6800, 8500, true, 6, 'SUP001'],
        ['Roma Kelapa 300g', 'MKN', 2, 'Mayora', 'Bungkus', 8900, 11000, true, 8, 'SUP003'],
        ['Oreo Vanilla 133g', 'MKN', 2, 'Mayora', 'Bungkus', 8200, 10200, true, 7, 'SUP003'],
        ['Roti Tawar Kupas 370g', 'MKN', 2, 'Generik', 'Bungkus', 14000, 17500, true, 10, 'SUP006'],
        ['Sarden ABC Tomat 155g', 'MKN', 3, 'Generik', 'Kaleng', 8700, 10900, true, 5, 'SUP004'],
        ['Kornet Pronas 198g', 'MKN', 3, 'Generik', 'Kaleng', 19500, 24000, true, 3, 'SUP004'],
        ['Tango Wafer Coklat 130g', 'MKN', 2, 'Orang Tua', 'Bungkus', 7600, 9500, true, 6, 'SUP005'],
        ['Kacang Garuda Kulit 250g', 'MKN', 0, 'Garudafood', 'Bungkus', 12500, 15500, true, 4, 'SUP005'],
        ['Aqua Botol 600ml', 'MNM', 0, 'Danone', 'Botol', 2900, 4000, true, 45, 'SUP006'],
        ['Aqua Galon Isi Ulang 19L', 'MNM', 0, 'Danone', 'Pcs', 17000, 21000, false, 9, 'SUP006'],
        ['Le Minerale 600ml', 'MNM', 0, 'Generik', 'Botol', 2700, 3700, true, 30, 'SUP006'],
        ['Teh Pucuk Harum 350ml', 'MNM', 1, 'Mayora', 'Botol', 2900, 4000, true, 28, 'SUP003'],
        ['Coca-Cola 390ml', 'MNM', 1, 'Generik', 'Botol', 5100, 6500, true, 12, 'SUP006'],
        ['Pocari Sweat 500ml', 'MNM', 1, 'Generik', 'Botol', 6300, 7800, true, 10, 'SUP006'],
        ['Kopi Kapal Api Special Mix 10x25g', 'MNM', 2, 'Generik', 'Pack', 11800, 14500, true, 9, 'SUP004'],
        ['Good Day Cappuccino 10x25g', 'MNM', 2, 'Generik', 'Pack', 13400, 16500, true, 6, 'SUP004'],
        ['Teh Celup Sariwangi 25s', 'MNM', 2, 'Unilever', 'Dus', 5800, 7300, true, 7, 'SUP002'],
        ['Susu Ultra Milk Coklat 250ml', 'MNM', 3, 'Generik', 'Pcs', 5300, 6600, true, 18, 'SUP006'],
        ['Susu Kental Manis Frisian Flag 370g', 'MNM', 3, 'Generik', 'Kaleng', 11200, 13900, true, 7, 'SUP006'],
        ['Bear Brand 189ml', 'MNM', 3, 'Nestle', 'Kaleng', 9100, 11200, true, 11, 'SUP006'],
        ['Beras Premium Rojolele 5kg', 'SMB', 0, 'Generik', 'Karung', 68000, 78500, false, 11, 'SUP007'],
        ['Beras Medium 10kg', 'SMB', 0, 'Generik', 'Karung', 118000, 134000, false, 6, 'SUP007'],
        ['Minyak Goreng Bimoli 2L', 'SMB', 1, 'Sinar Mas', 'Pcs', 33500, 38900, true, 12, 'SUP007'],
        ['Minyak Goreng Sania 1L', 'SMB', 1, 'Wings', 'Pcs', 17200, 20500, true, 14, 'SUP007'],
        ['Gula Pasir Gulaku 1kg', 'SMB', 2, 'Generik', 'Bungkus', 15800, 18200, false, 16, 'SUP007'],
        ['Garam Dapur Refina 500g', 'SMB', 2, 'Generik', 'Bungkus', 3200, 4500, false, 6, 'SUP007'],
        ['Telur Ayam Negeri (curah)', 'SMB', 3, 'Generik', 'Kg', 26500, 30500, true, 13, 'SUP008'],
        ['Tepung Terigu Segitiga Biru 1kg', 'SMB', 4, 'Indofood', 'Bungkus', 11300, 13500, true, 8, 'SUP001'],
        ['Kecap Manis Bango 520ml', 'SMB', 2, 'Unilever', 'Botol', 19800, 23900, true, 6, 'SUP002'],
        ['Saus Sambal ABC 335ml', 'SMB', 2, 'Generik', 'Botol', 9800, 12500, true, 5, 'SUP004'],
        ['Rinso Anti Noda 770g', 'RMT', 0, 'Unilever', 'Bungkus', 19800, 24500, false, 8, 'SUP002'],
        ['So Klin Pewangi 900ml', 'RMT', 0, 'Wings', 'Bungkus', 11500, 14500, false, 7, 'SUP002'],
        ['Daia Deterjen 850g', 'RMT', 0, 'Wings', 'Bungkus', 15000, 18500, false, 6, 'SUP002'],
        ['Super Pell Lemon 770ml', 'RMT', 1, 'Wings', 'Bungkus', 10400, 13000, false, 5, 'SUP002'],
        ['Sunlight Jeruk Nipis 755ml', 'RMT', 2, 'Unilever', 'Bungkus', 15200, 18900, false, 9, 'SUP002'],
        ['Mama Lemon 780ml', 'RMT', 2, 'Wings', 'Bungkus', 12800, 15900, false, 5, 'SUP002'],
        ['Tisu Paseo 250 sheet', 'RMT', 3, 'Sinar Mas', 'Pack', 15900, 19500, false, 6, 'SUP007'],
        ['Tisu Nice 180 sheet', 'RMT', 3, 'Generik', 'Pack', 9600, 12000, false, 5, 'SUP007'],
        ['Lifebuoy Sabun Batang 110g', 'PRW', 0, 'Unilever', 'Pcs', 3900, 5000, false, 12, 'SUP002'],
        ['Lux Body Wash 450ml', 'PRW', 0, 'Unilever', 'Botol', 24500, 29900, false, 4, 'SUP002'],
        ['Sampo Pantene 170ml', 'PRW', 1, 'Generik', 'Botol', 23000, 28500, false, 4, 'SUP002'],
        ['Sampo Sunsilk Sachet 10ml', 'PRW', 1, 'Unilever', 'Sachet', 750, 1000, false, 20, 'SUP002'],
        ['Pepsodent 190g', 'PRW', 2, 'Unilever', 'Pcs', 11800, 14500, false, 8, 'SUP002'],
        ['Sikat Gigi Formula', 'PRW', 2, 'Generik', 'Pcs', 6200, 8500, false, 4, 'SUP002'],
        ['Biore Body Foam 450ml', 'PRW', 0, 'Kao', 'Botol', 27500, 33500, false, 2, 'SUP002'],
        ['Vaseline Lotion 200ml', 'PRW', 3, 'Unilever', 'Botol', 26800, 32900, false, 2, 'SUP002'],
        ['Wajan Teflon 24cm', 'DPR', 0, 'Generik', 'Pcs', 72000, 95000, false, 0.4, 'SUP009'],
        ['Panci Stainless 20cm', 'DPR', 0, 'Generik', 'Pcs', 58000, 79000, false, 0.3, 'SUP009'],
        ['Kantong Plastik Klip Medium', 'DPR', 1, 'Generik', 'Pack', 6500, 9000, false, 3, 'SUP009'],
        ['Kotak Makan Lock 1L', 'DPR', 1, 'Generik', 'Pcs', 24000, 32500, false, 0.8, 'SUP009'],
        ['Pampers Baby Dry M 34', 'BYI', 0, 'Generik', 'Pack', 79000, 92500, false, 2, 'SUP010'],
        ['MamyPoko Pants L 28', 'BYI', 0, 'Generik', 'Pack', 74500, 87900, false, 2.5, 'SUP010'],
        ['SGM Eksplor 1+ 400g', 'BYI', 1, 'Danone', 'Dus', 44800, 52900, true, 2, 'SUP010'],
        ['Bebelac 3 Vanila 700g', 'BYI', 1, 'Nestle', 'Dus', 99000, 116500, true, 1, 'SUP010'],
        ['Minyak Telon Konicare 60ml', 'BYI', 2, 'Generik', 'Botol', 15200, 19000, false, 1.5, 'SUP010'],
        ['Baterai ABC AA (2 pcs)', 'ELK', 0, 'Panasonic', 'Pack', 7200, 9500, false, 2, 'SUP009'],
        ['Baterai Alkaline AAA (2 pcs)', 'ELK', 0, 'Panasonic', 'Pack', 13800, 17500, false, 1, 'SUP009'],
        ['Lampu LED Philips 10W', 'ELK', 1, 'Philips', 'Pcs', 28500, 36500, false, 1.2, 'SUP009'],
        ['Kabel Roll 3 Lubang 5m', 'ELK', 2, 'Generik', 'Pcs', 42000, 56000, false, 0.25, 'SUP009'],
        ['Buku Tulis Sidu 38 Lembar', 'LNN', 0, 'Generik', 'Pcs', 3100, 4200, false, 5, 'SUP009'],
        ['Pulpen Standard AE7 Hitam', 'LNN', 0, 'Generik', 'Pcs', 1700, 2500, false, 4, 'SUP009'],
        ['Korek Api Gas', 'LNN', 1, 'Generik', 'Pcs', 1800, 3000, false, 3, 'SUP009'],
        ['Obat Nyamuk Bakar Baygon', 'LNN', 1, 'Generik', 'Dus', 6100, 8000, false, 2, 'SUP002'],
        ['Payung Lipat', 'LNN', 1, 'Generik', 'Pcs', 31000, 45000, false, 0.15, 'SUP009'],
        ['Senter LED Mini', 'ELK', 2, 'Generik', 'Pcs', 18500, 27500, false, 0.1, 'SUP009'],
    ];

    public function run(): void
    {
        $suppliers = [
            ['SUP001', 'PT Indofood Distribusi Medan', 'Budi Santoso', 3, 30],
            ['SUP002', 'PT Sumber Rejeki Distributor', 'Sari Lestari', 4, 30],
            ['SUP003', 'CV Mayora Mitra Niaga', 'Andi Pratama', 3, 21],
            ['SUP004', 'UD Kencana Pangan', 'Rudi Hartono', 2, 14],
            ['SUP005', 'PT Garuda Snack Nusantara', 'Dewi Kartika', 5, 30],
            ['SUP006', 'PT Tirta Segar Logistik', 'Hendra Wijaya', 2, 14],
            ['SUP007', 'PD Sembako Jaya Sentosa', 'Ahmad Fauzi', 2, 7],
            ['SUP008', 'Peternakan Unggas Deli', 'Siti Rahma', 1, 7],
            ['SUP009', 'CV Serba Ada Perkakas', 'Yohanes Sitorus', 7, 30],
            ['SUP010', 'PT Bunda Sehat Distribusi', 'Maria Simanjuntak', 5, 30],
        ];
        foreach ($suppliers as $i => [$code, $name, $cp, $lead, $term]) {
            Supplier::updateOrCreate(['code' => $code], [
                'name' => $name, 'contact_person' => $cp, 'phone' => '0812'.str_pad((string) (7000000 + $i * 1371), 8, '0', STR_PAD_LEFT),
                'email' => strtolower($code).'@supplier.test', 'address' => 'Kawasan Industri Medan Blok '.chr(65 + $i).' No. '.($i + 3),
                'lead_time_days' => $lead, 'payment_term_days' => $term,
            ]);
        }

        $units = Unit::pluck('id', 'name');
        $brands = Brand::pluck('id', 'name');
        $supplierIds = Supplier::pluck('id', 'code');
        foreach (self::CATALOG as $i => [$name, $cat, $subIdx, $brand, $unit, $buy, $sell, $expiry, $demand, $sup]) {
            $parent = Category::where('code', $cat)->first();
            $sub = Category::where('code', $cat.'-'.str_pad((string) ($subIdx + 1), 2, '0', STR_PAD_LEFT))->first();
            $minStock = max(2, (int) ceil($demand * 3));
            $product = Product::updateOrCreate(['code' => 'PRD'.str_pad((string) ($i + 1), 6, '0', STR_PAD_LEFT)], [
                'barcode' => ($b12 = '899'.str_pad((string) (100000000 + $i * 7919), 9, '0', STR_PAD_LEFT)).app(\App\Services\BarcodeService::class)->checkDigit($b12),
                'name' => $name, 'category_id' => $parent->id, 'subcategory_id' => $sub?->id,
                'brand_id' => $brands[$brand] ?? null, 'unit_id' => $units[$unit], 'supplier_id' => $supplierIds[$sup],
                'purchase_price' => $buy, 'average_cost' => $buy, 'selling_price' => $sell,
                'wholesale_price' => $demand >= 10 ? round($sell * 0.95 / 100) * 100 : null,
                'wholesale_min_qty' => $demand >= 10 ? 12 : null,
                'min_stock' => $minStock, 'max_stock' => max($minStock * 4, (int) ceil($demand * 21)),
                'min_order_qty' => $demand >= 10 ? 24 : 1,
                'storage_location' => 'Rak '.chr(65 + intdiv($i, 10)).'-'.(($i % 10) + 1),
                'track_expiry' => $expiry, 'is_active' => true,
            ]);
            $product->suppliers()->syncWithoutDetaching([$supplierIds[$sup] => ['last_price' => $buy]]);
        }

        $first = ['Andi', 'Budi', 'Citra', 'Dewi', 'Eka', 'Fajar', 'Gita', 'Hadi', 'Indah', 'Joko', 'Kiki', 'Lina', 'Maya', 'Nanda', 'Oki', 'Putri', 'Rizky', 'Sinta', 'Tono', 'Wulan'];
        $last = ['Siregar', 'Nasution', 'Lubis', 'Harahap', 'Ginting', 'Sembiring', 'Saragih', 'Tarigan', 'Pane', 'Hasibuan'];
        for ($i = 1; $i <= 120; $i++) {
            $member = $i <= 80;
            Customer::updateOrCreate(['code' => 'CST'.str_pad((string) $i, 5, '0', STR_PAD_LEFT)], [
                'name' => $first[$i % 20].' '.$last[$i % 10], 'phone' => '0813'.str_pad((string) (6100000 + $i * 37), 8, '0', STR_PAD_LEFT),
                'address' => 'Medan', 'is_member' => $member, 'member_no' => $member ? 'MBR'.str_pad((string) $i, 6, '0', STR_PAD_LEFT) : null,
                'member_level' => $member ? (['regular', 'silver', 'gold'][$i % 3]) : 'regular',
                'member_since' => $member ? now()->subDays(400 - $i)->toDateString() : null,
            ]);
        }

        $promo = Promotion::updateOrCreate(['code' => 'PRM-MIE'], [
            'name' => 'Promo Mi Instan Diskon 10%', 'type' => 'percent', 'scope' => 'category', 'value' => 10,
            'starts_at' => now()->startOfMonth(), 'ends_at' => now()->addMonths(2)->endOfMonth(), 'is_active' => true,
            'description' => 'Diskon 10% semua mi instan.',
        ]);
        $promo->items()->delete();
        $promo->items()->create(['category_id' => Category::where('name', 'Mi Instan')->value('id')]);

        $bogo = Promotion::updateOrCreate(['code' => 'PRM-B2G1'], [
            'name' => 'Beli 2 Gratis 1 Teh Pucuk', 'type' => 'bogo', 'scope' => 'product', 'value' => 0, 'buy_qty' => 2, 'get_qty' => 1,
            'starts_at' => now()->startOfMonth(), 'ends_at' => now()->addMonth()->endOfMonth(), 'is_active' => true,
        ]);
        $bogo->items()->delete();
        $bogo->items()->create(['product_id' => Product::where('name', 'like', 'Teh Pucuk%')->value('id')]);

        $member = Promotion::updateOrCreate(['code' => 'PRM-MBR'], [
            'name' => 'Harga Khusus Member Minyak Sania', 'type' => 'special_price', 'scope' => 'product', 'value' => 19500,
            'starts_at' => now()->startOfMonth(), 'ends_at' => now()->addMonths(3), 'member_only' => true, 'is_active' => true,
        ]);
        $member->items()->delete();
        $member->items()->create(['product_id' => Product::where('name', 'like', 'Minyak Goreng Sania%')->value('id')]);

        Voucher::updateOrCreate(['code' => 'HEMAT10K'], [
            'name' => 'Potongan Rp10.000 min. belanja Rp100.000', 'type' => 'fixed', 'value' => 10000, 'min_purchase' => 100000,
            'quota' => 500, 'starts_at' => now()->startOfMonth(), 'ends_at' => now()->addMonths(3), 'is_active' => true,
        ]);
        Voucher::updateOrCreate(['code' => 'MEMBER5'], [
            'name' => 'Diskon 5% maks. Rp25.000', 'type' => 'percent', 'value' => 5, 'min_purchase' => 50000, 'max_discount' => 25000,
            'quota' => null, 'starts_at' => now()->startOfMonth(), 'ends_at' => now()->addMonths(6), 'is_active' => true,
        ]);

        Location::where('is_sales_location', true)->exists() || Location::first()?->update(['is_sales_location' => true]);
    }
}
