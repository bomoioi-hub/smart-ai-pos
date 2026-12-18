<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Holiday;
use App\Models\Location;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Membuat riwayat operasional DUMMY (penjualan, shift, pembelian, penerimaan,
 * batch, kartu stok) selama N hari ke belakang, untuk demo laporan & pelatihan AI.
 *
 * Pola permintaan disimulasikan: efek hari dalam minggu, gajian (akhir/awal bulan),
 * menjelang hari libur, tren per produk, musiman tahunan ringan, promosi historis,
 * kenaikan harga, serta stok habis (permintaan tersensor) bila pasokan terlambat.
 *
 * Seluruh angka stok konsisten: stok produk = stok awal + penerimaan − penjualan,
 * dan setiap perubahan tercatat di stock_movements dengan stok sebelum/sesudah.
 */
class GenerateDemoHistory extends Command
{
    protected $signature = 'demo:history {--days=365 : Jumlah hari riwayat} {--seed=2026 : Seed acak (reproducible)} {--force : Tetap jalan walau sudah ada transaksi}';

    protected $description = 'Membuat riwayat transaksi dummy untuk demonstrasi dan pelatihan AI';

    protected array $rows = [];
    protected array $ids = [];

    protected array $batchIds = [];

    public function handle(): int
    {
        if (DB::table('sales')->exists() && ! $this->option('force')) {
            $this->error('Sudah ada transaksi. Gunakan --force bila tetap ingin menambah riwayat dummy.');

            return self::FAILURE;
        }
        mt_srand((int) $this->option('seed'));
        $days = max(30, (int) $this->option('days'));
        $start = now()->startOfDay()->subDays($days);
        $end = now()->startOfDay()->subDay();

        $location = Location::where('is_sales_location', true)->firstOrFail();
        $cashiers = User::whereHas('role', fn ($q) => $q->where('slug', 'cashier'))->orderBy('id')->get();
        $buyer = User::whereHas('role', fn ($q) => $q->where('slug', 'purchasing'))->first() ?? User::first();
        $approver = User::whereHas('role', fn ($q) => $q->where('slug', 'manager'))->first() ?? User::first();
        $receiver = User::whereHas('role', fn ($q) => $q->where('slug', 'warehouse'))->first() ?? User::first();
        $products = Product::with('unit', 'category')->where('is_active', true)->get();
        $suppliers = Supplier::all()->keyBy('id');
        $customers = Customer::all()->keyBy('id');
        $memberIds = $customers->where('is_member', true)->keys()->all();
        $customerIds = $customers->keys()->all();
        $holidays = Holiday::pluck('name', 'date')->mapWithKeys(fn ($n, $d) => [Carbon::parse($d)->toDateString() => $n])->all();
        $taxRate = (float) setting('tax_rate', 11);
        $pointsPer = (float) setting('points_per_amount', 10000);

        foreach (['sales', 'sale_items', 'sale_payments', 'stock_movements', 'stock_batches', 'cash_shifts', 'purchase_orders',
            'purchase_order_items', 'goods_receipts', 'goods_receipt_items', 'purchase_invoices', 'supplier_payments', 'point_transactions'] as $t) {
            $this->ids[$t] = (int) DB::table($t)->max('id');
        }

        // Promosi historis per kategori (tercatat sebagai promosi yang sudah berakhir).
        $catIds = Category::whereNull('parent_id')->pluck('id')->all();
        $histPromos = [];
        for ($k = 0, $d = $start->copy()->addDays(20); $d->lt($end->copy()->subDays(10)); $k++, $d->addDays(mt_rand(35, 55))) {
            $catId = $catIds[$k % count($catIds)];
            $p = Promotion::updateOrCreate(['code' => 'HST-'.$d->format('ymd')], [
                'name' => 'Promo '.Category::find($catId)->name.' '.$d->translatedFormat('M Y'), 'type' => 'percent', 'scope' => 'category',
                'value' => 10, 'starts_at' => $d->copy(), 'ends_at' => $d->copy()->addDays(9)->endOfDay(), 'is_active' => false,
                'description' => 'Promosi historis (data demo)',
            ]);
            $p->items()->delete();
            $p->items()->create(['category_id' => $catId]);
            $histPromos[] = ['id' => $p->id, 'cat' => $catId, 'from' => $d->toDateString(), 'to' => $d->copy()->addDays(9)->toDateString()];
        }

        // Parameter tiap produk.
        $state = [];
        foreach ($products as $p) {
            $catalog = collect(\Database\Seeders\DemoDataSeeder::CATALOG)->firstWhere(0, $p->name);
            $base = (float) ($catalog[8] ?? 3);
            $shelf = match ($p->category->code) { 'MNM' => 240, 'MKN' => 180, 'SMB' => 120, 'BYI' => 365, default => 365 };
            if (str_contains($p->name, 'Telur')) {
                $shelf = 21;
            }
            if (str_contains($p->name, 'Roti')) {
                $shelf = 6;
            }
            $state[$p->id] = [
                'p' => $p, 'base' => $base, 'trend' => mt_rand(-25, 45) / 100, 'season_phase' => mt_rand(0, 365),
                'stock' => 0.0, 'batches' => [], 'pending' => null, 'shelf' => $shelf,
                'decimal' => (bool) $p->unit->allow_decimal, 'price_up' => $p->category->code === 'SMB' && mt_rand(0, 1),
            ];
        }

        $this->info("Mensimulasikan {$days} hari ({$start->toDateString()} s.d. {$end->toDateString()}) untuk {$products->count()} produk...");
        $bar = $this->output->createProgressBar($days);

        // Stok awal (hari pertama).
        foreach ($state as $pid => &$s) {
            $qty = max((float) $s['p']->max_stock, ceil($s['base'] * 14));
            $this->addBatch($s, $location->id, $qty, (float) $s['p']->purchase_price, $start->copy()->setTime(7, 0), 'opening', null, 'STOK-AWAL');
        }
        unset($s);

        $members = [];
        $memberPts = $customers->map(fn () => 0)->all();
        $memberSpent = $customers->map(fn () => 0.0)->all();
        $invoiceCounter = [];
        $totalDays = $start->diffInDays($end) + 1;

        for ($day = $start->copy(), $di = 0; $day->lte($end); $day->addDay(), $di++) {
            $date = $day->toDateString();
            $ymd = $day->format('Ymd');

            // 1) Barang pesanan yang tiba hari ini → penerimaan (GRN) per supplier.
            $arrivals = [];
            foreach ($state as $pid => $s) {
                if ($s['pending'] && $s['pending']['arrive'] === $date) {
                    $arrivals[$s['p']->supplier_id][] = $pid;
                }
            }
            foreach ($arrivals as $supId => $pids) {
                $this->receivePurchase($supId, $pids, $state, $suppliers, $location->id, $day, $buyer, $approver, $receiver, $invoiceCounter);
            }

            // 2) Permintaan harian per produk.
            $dow = (int) $day->dayOfWeekIso; // 1=Senin
            $dowF = [1 => 0.88, 2 => 0.9, 3 => 0.93, 4 => 0.97, 5 => 1.08, 6 => 1.3, 7 => 1.22][$dow];
            $dom = (int) $day->day;
            $payF = ($dom >= 25 || $dom <= 3) ? 1.18 : (($dom >= 12 && $dom <= 18) ? 0.92 : 1.0);
            $tomorrow = $day->copy()->addDay()->toDateString();
            $holF = isset($holidays[$date]) ? 0.75 : (isset($holidays[$tomorrow]) ? 1.45 : 1.0);
            $chunks = [];
            foreach ($state as $pid => &$s) {
                $p = $s['p'];
                $t = $di / max(1, $totalDays);
                $trendF = 1 + $s['trend'] * $t;
                $seasonF = 1 + 0.08 * sin(2 * M_PI * ($di + $s['season_phase']) / 365);
                $promo = null;
                foreach ($histPromos as $hp) {
                    if ($date >= $hp['from'] && $date <= $hp['to'] && $hp['cat'] === $p->category_id) {
                        $promo = $hp;
                    }
                }
                $promoF = $promo ? 1.4 : 1.0;
                $price = (float) $p->selling_price;
                if ($s['price_up'] && $t < 0.55) {
                    $price = round($price * 0.95 / 100) * 100;
                }
                $priceF = $s['price_up'] && $t >= 0.55 ? 0.96 : 1.0;
                $lambda = $s['base'] * $dowF * $payF * $holF * $trendF * $seasonF * $promoF * $priceF;
                $demand = $s['decimal'] ? round(max(0, $lambda * (0.75 + mt_rand(0, 50) / 100)), 1) : $this->poisson($lambda);
                $sell = min($demand, $s['stock']); // stok habis → penjualan tersensor
                $s['day_price'] = $price;
                $s['day_promo'] = $promo;
                if ($sell <= 0) {
                    continue;
                }
                // pecah menjadi baris-baris transaksi
                $left = $sell;
                while ($left > 0.0001) {
                    $q = $s['decimal'] ? min($left, round(mt_rand(5, 30) / 10, 1)) : min($left, mt_rand(1, 100) <= 70 ? 1 : mt_rand(2, 4));
                    $chunks[] = [$pid, $q];
                    $left = round($left - $q, 3);
                }
            }
            unset($s);
            shuffle($chunks);

            // 3) Shift kasir (pagi & sore).
            $shiftIds = [];
            foreach ([[8, 15], [15, 22]] as $k => [$h1, $h2]) {
                $cashier = $cashiers[$k % max(1, $cashiers->count())] ?? User::first();
                $shiftIds[$k] = ['id' => ++$this->ids['cash_shifts'], 'user' => $cashier->id, 'cash' => 0.0, 'payments' => [], 'count' => 0, 'total' => 0.0,
                    'open' => $day->copy()->setTime($h1, 0), 'close' => $day->copy()->setTime($h2, 0)];
            }

            // 4) Susun transaksi.
            $saleSeq = 0;
            $ci = 0;
            $nChunks = count($chunks);
            while ($ci < $nChunks) {
                $take = min($nChunks - $ci, mt_rand(1, 100) <= 30 ? 1 : mt_rand(2, 7));
                $lines = [];
                for ($j = 0; $j < $take; $j++, $ci++) {
                    [$pid, $q] = $chunks[$ci];
                    $lines[$pid] = ($lines[$pid] ?? 0) + $q;
                }
                $hour = $this->randomHour();
                $time = $day->copy()->setTime($hour, mt_rand(0, 59), mt_rand(0, 59));
                $shiftKey = $hour < 15 ? 0 : 1;
                $shift = &$shiftIds[$shiftKey];
                $saleId = ++$this->ids['sales'];
                $invoiceNo = sprintf('INV-%s-%04d', $ymd, ++$saleSeq);
                $customerId = mt_rand(1, 100) <= 35 ? $customerIds[array_rand($customerIds)] : null;
                $isMember = $customerId && $customers[$customerId]->is_member;

                $subtotal = $promoDisc = $cost = 0.0;
                ksort($lines);
                foreach ($lines as $pid => $q) {
                    $s = &$state[$pid];
                    $price = $s['day_price'];
                    $priceType = 'retail';
                    if ($s['p']->wholesale_price && $s['p']->wholesale_min_qty && $q >= (float) $s['p']->wholesale_min_qty) {
                        $price = (float) $s['p']->wholesale_price;
                        $priceType = 'wholesale';
                    }
                    $gross = round($q * $price);
                    $pd = $s['day_promo'] ? round($gross * 0.10) : 0;
                    $unitCost = (float) $s['p']->average_cost;
                    $this->consume($s, $location->id, $q, $time, $saleId, $invoiceNo, $shift['user']);
                    $this->rows['sale_items'][] = [
                        'id' => ++$this->ids['sale_items'], 'sale_id' => $saleId, 'product_id' => $pid, 'promotion_id' => $s['day_promo']['id'] ?? null,
                        'product_name' => $s['p']->name, 'barcode' => $s['p']->barcode, 'qty' => $q, 'unit_price' => $price, 'price_type' => $priceType,
                        'discount_amount' => 0, 'promo_discount' => $pd, 'line_total' => $gross - $pd, 'unit_cost' => $unitCost, 'returned_qty' => 0,
                        'created_at' => $time, 'updated_at' => $time,
                    ];
                    $subtotal += $gross;
                    $promoDisc += $pd;
                    $cost += $unitCost * $q;
                    unset($s);
                }
                $total = $subtotal - $promoDisc;
                $tax = round($total * $taxRate / (100 + $taxRate));
                $earned = $isMember ? (int) floor($total / $pointsPer) : 0;

                // Pembayaran
                $r = mt_rand(1, 100);
                $method = $r <= 55 ? 'cash' : ($r <= 75 ? 'qris' : ($r <= 90 ? 'debit' : ($r <= 95 ? 'ewallet' : 'transfer')));
                $paid = $total;
                $change = 0;
                if ($method === 'cash') {
                    $step = $total > 100000 ? 50000 : ($total > 20000 ? 10000 : 5000);
                    $paid = mt_rand(1, 100) <= 25 ? $total : ceil($total / $step) * $step;
                    $change = $paid - $total;
                    $shift['cash'] += $total;
                }
                $this->rows['sale_payments'][] = ['id' => ++$this->ids['sale_payments'], 'sale_id' => $saleId, 'method' => $method, 'amount' => $paid,
                    'reference' => $method === 'cash' ? null : strtoupper(substr(md5($invoiceNo), 0, 10)), 'created_at' => $time, 'updated_at' => $time];
                $shift['payments'][$method] = ($shift['payments'][$method] ?? 0) + $paid;
                $shift['count']++;
                $shift['total'] += $total;
                $shift['change'] = ($shift['change'] ?? 0) + $change;

                $this->rows['sales'][] = [
                    'id' => $saleId, 'invoice_no' => $invoiceNo, 'client_uuid' => (string) \Illuminate\Support\Str::uuid(), 'cash_shift_id' => $shift['id'],
                    'user_id' => $shift['user'], 'customer_id' => $customerId, 'location_id' => $location->id, 'voucher_id' => null,
                    'subtotal' => $subtotal, 'item_discount' => 0, 'promo_discount' => $promoDisc, 'transaction_discount' => 0, 'voucher_discount' => 0,
                    'points_discount' => 0, 'tax_amount' => $tax, 'total' => $total, 'paid_amount' => $paid, 'change_amount' => $change,
                    'cost_total' => round($cost, 4), 'points_earned' => $earned, 'points_redeemed' => 0, 'status' => 'completed',
                    'print_count' => 1, 'created_at' => $time, 'updated_at' => $time,
                ];
                if ($customerId) {
                    $memberSpent[$customerId] += $total;
                    if ($earned > 0) {
                        $memberPts[$customerId] += $earned;
                        $this->rows['point_transactions'][] = ['id' => ++$this->ids['point_transactions'], 'customer_id' => $customerId, 'sale_id' => $saleId,
                            'type' => 'earn', 'points' => $earned, 'balance_after' => $memberPts[$customerId], 'description' => "Poin belanja {$invoiceNo}",
                            'created_at' => $time, 'updated_at' => $time];
                    }
                }
                unset($shift);
            }

            foreach ($shiftIds as $k => $sh) {
                $expected = 500000 + $sh['cash'];
                $diff = mt_rand(1, 100) <= 85 ? 0 : (mt_rand(0, 1) ? -1 : 1) * mt_rand(1, 10) * 500;
                $summary = ['opening_balance' => 500000, 'sales_total' => $sh['total'], 'transactions' => $sh['count'], 'voided' => 0,
                    'payments' => $sh['payments'], 'cash_sales' => $sh['cash'], 'cash_in' => 0, 'cash_out' => 0, 'cash_refund' => 0, 'expected_cash' => $expected];
                $this->rows['cash_shifts'][] = [
                    'id' => $sh['id'], 'code' => sprintf('SHF-%s-%04d', $ymd, $k + 1), 'user_id' => $sh['user'], 'register_name' => 'Kasir '.($k + 1),
                    'opened_at' => $sh['open'], 'opening_balance' => 500000, 'closed_at' => $sh['close'], 'expected_cash' => $expected,
                    'actual_cash' => $expected + $diff, 'difference' => $diff, 'closing_summary' => json_encode($summary), 'status' => 'closed',
                    'closed_by' => $sh['user'], 'created_at' => $sh['open'], 'updated_at' => $sh['close'],
                ];
            }

            // 5) Kebijakan pemesanan ulang sederhana: stok ≤ min → pesan sampai stok maks.
            foreach ($state as $pid => &$s) {
                if (! $s['pending'] && $s['stock'] <= (float) $s['p']->min_stock) {
                    $sup = $suppliers[$s['p']->supplier_id];
                    $delay = $sup->lead_time_days + (mt_rand(1, 100) <= 15 ? mt_rand(1, 4) : 0); // kadang terlambat
                    $qty = max((float) $s['p']->min_order_qty, (float) $s['p']->max_stock - $s['stock']);
                    if (! $s['decimal']) {
                        $qty = ceil($qty);
                    }
                    $s['pending'] = ['qty' => $qty, 'ordered' => $date, 'arrive' => $day->copy()->addDays($delay)->toDateString()];
                }
            }
            unset($s);

            if ($di % 15 === 0) {
                $this->flush();
            }
            $bar->advance();
        }
        $this->flush();
        $bar->finish();
        $this->newLine();

        // Sinkronisasi saldo akhir.
        DB::transaction(function () use ($state, $location, $memberPts, $memberSpent) {
            foreach ($state as $pid => $s) {
                DB::table('products')->where('id', $pid)->update(['stock' => round($s['stock'], 3)]);
                DB::table('product_stocks')->updateOrInsert(['product_id' => $pid, 'location_id' => $location->id],
                    ['qty' => round($s['stock'], 3), 'created_at' => now(), 'updated_at' => now()]);
                foreach ($s['batches'] as $b) {
                    DB::table('stock_batches')->where('id', $b['id'])->update(['qty_remaining' => round($b['qty'], 3)]);
                }
            }
            foreach ($memberPts as $cid => $pts) {
                DB::table('customers')->where('id', $cid)->update(['points' => $pts, 'total_spent' => round($memberSpent[$cid], 2)]);
            }
            // Batch yang sudah habis terjual
            $alive = collect($state)->flatMap(fn ($s) => array_column($s['batches'], 'id'))->all();
            foreach (array_chunk(array_diff($this->batchIds, $alive), 1000) as $chunk) {
                DB::table('stock_batches')->whereIn('id', $chunk)->update(['qty_remaining' => 0]);
            }
        });

        $this->info('Selesai: '.number_format(DB::table('sales')->count()).' transaksi, '.number_format(DB::table('sale_items')->count()).' baris item, '
            .number_format(DB::table('stock_movements')->count()).' pergerakan stok, '.DB::table('goods_receipts')->count().' penerimaan barang.');

        return self::SUCCESS;
    }

    protected function addBatch(array &$s, int $locId, float $qty, float $cost, Carbon $time, string $type, ?int $refId, string $refNo, string $refType = 'demo_opening'): int
    {
        $p = $s['p'];
        $expiry = $p->track_expiry ? $time->copy()->addDays($s['shelf'])->toDateString() : null;
        $batchId = DB::table('stock_batches')->insertGetId([
            'product_id' => $p->id, 'location_id' => $locId, 'batch_no' => $refNo.'-'.$p->id, 'expiry_date' => $expiry,
            'qty_initial' => $qty, 'qty_remaining' => $qty, 'unit_cost' => $cost, 'source_type' => $type === 'opening' ? 'demo_opening' : 'goods_receipt',
            'source_id' => $refId, 'received_at' => $time, 'created_at' => $time, 'updated_at' => $time,
        ]);
        $this->batchIds[] = $batchId;
        $before = $s['stock'];
        // HPP rata-rata tertimbang
        $p->average_cost = $before + $qty > 0 ? round((($before * (float) $p->average_cost) + $qty * $cost) / ($before + $qty), 4) : $cost;
        $s['stock'] = round($before + $qty, 3);
        $s['batches'][] = ['id' => $batchId, 'qty' => $qty, 'expiry' => $expiry, 'time' => $time->timestamp];
        usort($s['batches'], fn ($a, $b) => [$a['expiry'] === null, $a['expiry'], $a['time']] <=> [$b['expiry'] === null, $b['expiry'], $b['time']]);
        $this->rows['stock_movements'][] = [
            'id' => ++$this->ids['stock_movements'], 'product_id' => $p->id, 'location_id' => $locId, 'stock_batch_id' => $batchId,
            'type' => $type, 'qty' => $qty, 'stock_before' => $before, 'stock_after' => $s['stock'], 'unit_cost' => $cost,
            'reference_type' => $type === 'opening' ? null : 'goods_receipt', 'reference_id' => $refId, 'reference_no' => $refNo,
            'notes' => $type === 'opening' ? 'Stok awal data demo' : null, 'user_id' => null, 'created_at' => $time,
        ];
        DB::table('products')->where('id', $p->id)->update(['average_cost' => $p->average_cost, 'purchase_price' => $cost]);

        return $batchId;
    }

    /** Potong stok dengan FEFO pada state memori dan catat movement per batch. */
    protected function consume(array &$s, int $locId, float $qty, Carbon $time, int $saleId, string $invoiceNo, int $userId): void
    {
        $left = $qty;
        foreach ($s['batches'] as $i => &$b) {
            if ($left <= 0.0001) {
                break;
            }
            if ($b['qty'] <= 0.0001) {
                continue;
            }
            $take = min($left, $b['qty']);
            $b['qty'] = round($b['qty'] - $take, 3);
            $before = $s['stock'];
            $s['stock'] = round($before - $take, 3);
            $this->rows['stock_movements'][] = [
                'id' => ++$this->ids['stock_movements'], 'product_id' => $s['p']->id, 'location_id' => $locId, 'stock_batch_id' => $b['id'],
                'type' => 'sale', 'qty' => -$take, 'stock_before' => $before, 'stock_after' => $s['stock'], 'unit_cost' => (float) $s['p']->average_cost,
                'reference_type' => 'sale', 'reference_id' => $saleId, 'reference_no' => $invoiceNo, 'notes' => null, 'user_id' => $userId, 'created_at' => $time,
            ];
            $left = round($left - $take, 3);
        }
        unset($b);
        $s['batches'] = array_values(array_filter($s['batches'], fn ($b) => $b['qty'] > 0.0001));
    }

    protected function receivePurchase(int $supId, array $pids, array &$state, $suppliers, int $locId, Carbon $day, $buyer, $approver, $receiver, array &$counter): void
    {
        $sup = $suppliers[$supId];
        $first = $state[$pids[0]]['pending'];
        $orderDate = Carbon::parse($first['ordered']);
        $poId = ++$this->ids['purchase_orders'];
        $grnId = ++$this->ids['goods_receipts'];
        $poNo = sprintf('PO-%s-%04d', $orderDate->format('Ymd'), $counter['PO'.$orderDate->format('Ymd')] = ($counter['PO'.$orderDate->format('Ymd')] ?? 0) + 1);
        $grnNo = sprintf('GRN-%s-%04d', $day->format('Ymd'), $counter['GRN'.$day->format('Ymd')] = ($counter['GRN'.$day->format('Ymd')] ?? 0) + 1);
        $recvTime = $day->copy()->setTime(7, 30);
        $total = 0.0;
        foreach ($pids as $pid) {
            $s = &$state[$pid];
            $qty = $s['pending']['qty'];
            $cost = round((float) $s['p']->purchase_price * (mt_rand(98, 103) / 100));
            $poItemId = ++$this->ids['purchase_order_items'];
            $this->rows['purchase_order_items'][] = ['id' => $poItemId, 'purchase_order_id' => $poId, 'product_id' => $pid, 'qty_ordered' => $qty,
                'qty_received' => $qty, 'unit_cost' => $cost, 'subtotal' => round($qty * $cost, 2)];
            $batchId = $this->addBatch($s, $locId, $qty, $cost, $recvTime, 'purchase_receipt', $grnId, $grnNo);
            $this->rows['goods_receipt_items'][] = ['id' => ++$this->ids['goods_receipt_items'], 'goods_receipt_id' => $grnId, 'purchase_order_item_id' => $poItemId,
                'product_id' => $pid, 'stock_batch_id' => $batchId, 'qty_received' => $qty, 'qty_rejected' => 0, 'unit_cost' => $cost,
                'batch_no' => $grnNo.'-'.$pid, 'expiry_date' => collect($s['batches'])->firstWhere('id', $batchId)['expiry'] ?? null, 'notes' => null];
            $total += $qty * $cost;
            $s['pending'] = null;
            unset($s);
        }
        $total = round($total, 2);
        $this->rows['purchase_orders'][] = ['id' => $poId, 'po_no' => $poNo, 'supplier_id' => $supId, 'purchase_request_id' => null, 'location_id' => $locId,
            'order_date' => $orderDate->toDateString(), 'expected_date' => $orderDate->copy()->addDays($sup->lead_time_days)->toDateString(), 'status' => 'received',
            'subtotal' => $total, 'discount' => 0, 'tax' => 0, 'total' => $total, 'notes' => 'Data demo', 'created_by' => $buyer->id, 'approved_by' => $approver->id,
            'approved_at' => $orderDate->copy()->setTime(10, 0), 'rejection_reason' => null, 'created_at' => $orderDate->copy()->setTime(9, 0), 'updated_at' => $recvTime];
        $this->rows['goods_receipts'][] = ['id' => $grnId, 'receipt_no' => $grnNo, 'purchase_order_id' => $poId, 'supplier_id' => $supId, 'location_id' => $locId,
            'supplier_delivery_no' => 'SJ-'.mt_rand(10000, 99999), 'received_date' => $day->toDateString(), 'total' => $total, 'notes' => null,
            'received_by' => $receiver->id, 'created_at' => $recvTime, 'updated_at' => $recvTime];
        $invId = ++$this->ids['purchase_invoices'];
        $due = $day->copy()->addDays($sup->payment_term_days);
        $paid = $due->lt(now()->subDays(2));
        $this->rows['purchase_invoices'][] = ['id' => $invId, 'invoice_no' => sprintf('PINV-%s-%04d', $day->format('Ymd'), $counter['PINV'.$day->format('Ymd')] = ($counter['PINV'.$day->format('Ymd')] ?? 0) + 1),
            'supplier_invoice_no' => 'INV/'.$sup->code.'/'.mt_rand(1000, 9999), 'supplier_id' => $supId, 'purchase_order_id' => $poId, 'goods_receipt_id' => $grnId,
            'invoice_date' => $day->toDateString(), 'due_date' => $due->toDateString(), 'total' => $total, 'paid_amount' => $paid ? $total : 0, 'return_credit' => 0,
            'status' => $paid ? 'paid' : 'unpaid', 'user_id' => $buyer->id, 'created_at' => $recvTime, 'updated_at' => $recvTime];
        if ($paid) {
            $this->rows['supplier_payments'][] = ['id' => ++$this->ids['supplier_payments'], 'payment_no' => sprintf('PAY-%s-%04d', $due->format('Ymd'), $counter['PAY'.$due->format('Ymd')] = ($counter['PAY'.$due->format('Ymd')] ?? 0) + 1),
                'supplier_id' => $supId, 'purchase_invoice_id' => $invId, 'payment_date' => $due->toDateString(), 'amount' => $total, 'method' => 'transfer',
                'reference' => 'TRF'.mt_rand(100000, 999999), 'user_id' => $buyer->id, 'created_at' => $due->copy()->setTime(11, 0), 'updated_at' => $due->copy()->setTime(11, 0)];
        } else {
            DB::table('suppliers')->where('id', $supId)->increment('balance', $total);
        }
    }

    protected function flush(): void
    {
        $order = ['cash_shifts', 'purchase_orders', 'purchase_order_items', 'goods_receipts', 'goods_receipt_items', 'purchase_invoices', 'supplier_payments',
            'sales', 'sale_items', 'sale_payments', 'stock_movements', 'point_transactions'];
        foreach ($order as $table) {
            foreach (array_chunk($this->rows[$table] ?? [], 1000) as $chunk) {
                DB::table($table)->insert($chunk);
            }
            $this->rows[$table] = [];
        }
    }

    protected function poisson(float $lambda): int
    {
        if ($lambda <= 0) {
            return 0;
        }
        if ($lambda > 30) { // pendekatan normal untuk lambda besar
            return max(0, (int) round($lambda + sqrt($lambda) * $this->gauss()));
        }
        $l = exp(-$lambda);
        $k = 0;
        $p = 1.0;
        do {
            $k++;
            $p *= mt_rand() / mt_getrandmax();
        } while ($p > $l);

        return $k - 1;
    }

    protected function gauss(): float
    {
        $u = max(1e-9, mt_rand() / mt_getrandmax());
        $v = mt_rand() / mt_getrandmax();

        return sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
    }

    protected function randomHour(): int
    {
        $weights = [8 => 3, 9 => 5, 10 => 8, 11 => 9, 12 => 8, 13 => 6, 14 => 5, 15 => 5, 16 => 7, 17 => 9, 18 => 10, 19 => 10, 20 => 8, 21 => 4];
        $r = mt_rand(1, array_sum($weights));
        foreach ($weights as $h => $w) {
            if (($r -= $w) <= 0) {
                return $h;
            }
        }

        return 12;
    }
}
