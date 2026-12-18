<?php

namespace App\Console\Commands;

use App\Models\CashShift;
use App\Models\Product;
use App\Models\User;
use App\Services\FinanceCalculator;
use App\Services\ReportService;
use App\Services\SaleService;
use App\Services\ShiftService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Uji kinerja: latensi checkout kasir & waktu pembuatan laporan pada data yang ada.
 * Semua transaksi uji dibatalkan (rollback) sehingga data tidak berubah.
 */
class Benchmark extends Command
{
    protected $signature = 'smartmart:benchmark {--checkouts=200}';

    protected $description = 'Mengukur kinerja checkout dan laporan (tanpa mengubah data)';

    public function handle(SaleService $sales, ReportService $reports, FinanceCalculator $finance): int
    {
        $n = (int) $this->option('checkouts');
        $cashier = User::whereHas('role', fn ($q) => $q->where('slug', 'cashier'))->first();
        $products = Product::active()->where('stock', '>', 50)->inRandomOrder()->limit(30)->get();
        $rows = [];

        DB::beginTransaction();
        try {
            CashShift::where('user_id', $cashier->id)->where('status', 'open')->exists() || app(ShiftService::class)->open($cashier, 100000, 'Benchmark');
            $times = [];
            for ($i = 0; $i < $n; $i++) {
                $items = $products->random(min(5, $products->count()))->map(fn ($p) => ['product_id' => $p->id, 'qty' => 1])->values()->all();
                $t = microtime(true);
                $sales->checkout(['client_uuid' => (string) Str::uuid(), 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 10000000]]], $cashier);
                $times[] = (microtime(true) - $t) * 1000;
            }
            sort($times);
            $rows[] = ["Checkout kasir (5 item) ×{$n}", sprintf('rata² %.1f ms · median %.1f ms · p95 %.1f ms · maks %.1f ms', array_sum($times) / $n, $times[intdiv($n, 2)], $times[(int) floor($n * 0.95)], end($times))];
        } finally {
            DB::rollBack();
        }

        $from = now()->subYear()->toDateString();
        $to = now()->toDateString();
        $f = ['from' => $from, 'to' => $to];
        $measure = function (string $label, callable $fn) use (&$rows) {
            $t = microtime(true);
            $r = $fn();
            $rows[] = [$label, sprintf('%.0f ms%s', (microtime(true) - $t) * 1000, is_array($r) && isset($r['rows']) ? ' ('.count($r['rows']).' baris)' : '')];
        };
        $measure('Ringkasan keuangan 1 tahun', fn () => $finance->summary($from, $to));
        $measure('Laporan penjualan harian 1 tahun', fn () => $reports->sales('daily', $f));
        $measure('Laporan penjualan per produk 1 tahun', fn () => $reports->sales('product', $f));
        $measure('Laporan laba rugi bulanan 1 tahun', fn () => $reports->finance('profit', $f));
        $measure('Laporan slow moving 1 tahun', fn () => $reports->inventory('slow', $f));
        $measure('Efektivitas promosi 1 tahun', fn () => $reports->promotions($f));

        $this->table(['Skenario', 'Hasil'], $rows);
        $this->line('Data: '.number_format(DB::table('sales')->count()).' transaksi, '.number_format(DB::table('sale_items')->count()).' item, '.number_format(DB::table('stock_movements')->count()).' pergerakan stok.');

        return self::SUCCESS;
    }
}
