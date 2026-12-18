<?php

namespace App\Services;

use App\Models\AiModelRun;
use App\Models\AiRecommendation;
use App\Models\Category;
use App\Models\Product;
use App\Models\Promotion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu sumber data untuk semua laporan. Setiap metode mengembalikan:
 *  ['title', 'columns' => [[label,key,type]], 'rows' => Collection, 'totals' => [], 'chart' => ?, 'summary' => [], 'note' => ?]
 * sehingga tampilan layar, PDF, Excel, dan cetak selalu identik.
 */
class ReportService
{
    public function __construct(protected FinanceCalculator $finance)
    {
    }

    protected function range(array $f): array
    {
        $from = $f['from'] ?? now()->startOfMonth()->toDateString();
        $to = $f['to'] ?? now()->toDateString();

        return [$from, $to, $from.' 00:00:00', $to.' 23:59:59'];
    }

    protected function itemScope($q, array $f)
    {
        if (! empty($f['category'])) {
            $q->where(fn ($w) => $w->where('p.category_id', $f['category'])->orWhere('p.subcategory_id', $f['category']));
        }
        if (! empty($f['product'])) {
            $q->where('si.product_id', $f['product']);
        }

        return $q;
    }

    // ================================================================ PENJUALAN
    public function sales(string $type, array $f): array
    {
        [$from, $to, $a, $b] = $this->range($f);
        $itemLevel = ! empty($f['category']) || ! empty($f['product']);
        $base = DB::table('sale_items as si')->join('sales as s', 's.id', '=', 'si.sale_id')->join('products as p', 'p.id', '=', 'si.product_id')
            ->where('s.status', '!=', 'voided')->whereBetween('s.created_at', [$a, $b]);
        $this->itemScope($base, $f);

        $period = fn (string $expr, string $label) => $this->salesByPeriod($expr, $label, $itemLevel, $base, $a, $b);

        $res = match ($type) {
            'daily' => $period('DATE(s.created_at)', 'Tanggal'),
            'weekly' => $period("CONCAT(YEAR(s.created_at), '-M', LPAD(WEEK(s.created_at, 3), 2, '0'))", 'Minggu'),
            'monthly' => $period("DATE_FORMAT(s.created_at, '%Y-%m')", 'Bulan'),
            'yearly' => $period('YEAR(s.created_at)', 'Tahun'),
            'product' => $this->salesGrouped((clone $base), 'si.product_id', 'p.name', 'Produk', ['p.code as code']),
            'category' => $this->salesGrouped((clone $base)->join('categories as c', 'c.id', '=', 'p.category_id'), 'c.id', 'c.name', 'Kategori'),
            'cashier' => $this->salesByCashier($a, $b, $f),
            'payment' => $this->salesByPayment($a, $b, $f),
            default => abort(404),
        };
        $titles = ['daily' => 'Penjualan Harian', 'weekly' => 'Penjualan Mingguan', 'monthly' => 'Penjualan Bulanan', 'yearly' => 'Penjualan Tahunan',
            'product' => 'Penjualan per Produk', 'category' => 'Penjualan per Kategori', 'cashier' => 'Penjualan per Kasir', 'payment' => 'Penjualan per Metode Pembayaran'];

        return $res + ['title' => 'Laporan '.$titles[$type], 'period' => [$from, $to],
            'note' => $itemLevel && in_array($type, ['daily', 'weekly', 'monthly', 'yearly'], true) ? 'Filter produk/kategori aktif: nilai dihitung dari baris item (sebelum diskon transaksi, voucher, dan poin).' : ($res['note'] ?? null)];
    }

    protected function salesByPeriod(string $expr, string $label, bool $itemLevel, $base, string $a, string $b): array
    {
        if ($itemLevel) {
            $rows = (clone $base)->selectRaw("{$expr} as k, COUNT(DISTINCT s.id) trx, SUM(si.qty - si.returned_qty) qty, SUM(si.qty * si.unit_price) gross,
                SUM(si.discount_amount + si.promo_discount) discount, SUM(si.line_total) net, SUM(si.qty * si.unit_cost) cost")->groupBy('k')->orderBy('k')->get();
        } else {
            $rows = DB::table('sales as s')->where('s.status', '!=', 'voided')->whereBetween('s.created_at', [$a, $b])
                ->selectRaw("{$expr} as k, COUNT(*) trx, SUM(s.subtotal) gross, SUM(s.item_discount + s.promo_discount + s.transaction_discount + s.voucher_discount + s.points_discount) discount,
                    SUM(s.total) net, SUM(s.tax_amount) tax, SUM(s.cost_total) cost")->groupBy('k')->orderBy('k')->get();
        }
        $rows = $rows->map(function ($r) use ($itemLevel) {
            $r = (array) $r;
            $r['tax'] = $r['tax'] ?? 0;
            $r['profit'] = (float) $r['net'] - (float) $r['tax'] - (float) $r['cost'];
            $r['avg'] = $r['trx'] ? (float) $r['net'] / $r['trx'] : 0;
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r['k'])) {
                $r['label'] = Carbon::parse($r['k'])->translatedFormat('D, d M Y');
            } elseif (preg_match('/^\d{4}-\d{2}$/', (string) $r['k'])) {
                $r['label'] = Carbon::parse($r['k'].'-01')->translatedFormat('F Y');
            } else {
                $r['label'] = (string) $r['k'];
            }

            return $r;
        });
        $columns = [['label' => $label, 'key' => 'label'], ['label' => 'Transaksi', 'key' => 'trx', 'type' => 'number'],
            ['label' => 'Penjualan Kotor', 'key' => 'gross', 'type' => 'money'], ['label' => 'Diskon', 'key' => 'discount', 'type' => 'money'],
            ['label' => 'Penjualan Bersih', 'key' => 'net', 'type' => 'money'], ['label' => 'Pajak', 'key' => 'tax', 'type' => 'money'],
            ['label' => 'HPP', 'key' => 'cost', 'type' => 'money'], ['label' => 'Laba Kotor', 'key' => 'profit', 'type' => 'money'], ['label' => 'Rata-rata/Trx', 'key' => 'avg', 'type' => 'money']];

        return ['columns' => $columns, 'rows' => $rows, 'totals' => $this->sum($rows, ['trx', 'gross', 'discount', 'net', 'tax', 'cost', 'profit']),
            'chart' => ['type' => 'bar', 'labels' => $rows->pluck('label'), 'datasets' => [['label' => 'Penjualan bersih', 'data' => $rows->pluck('net')], ['label' => 'Laba kotor', 'data' => $rows->pluck('profit')]]]];
    }

    protected function salesGrouped($q, string $key, string $name, string $label, array $extra = []): array
    {
        $rows = $q->selectRaw("{$key} as id, {$name} as name, COUNT(DISTINCT s.id) trx, SUM(si.qty - si.returned_qty) qty, SUM(si.line_total) revenue,
            SUM(si.discount_amount + si.promo_discount) discount, SUM(si.qty * si.unit_cost) cost")
            ->when($extra, fn ($w) => $w->addSelect('p.code as code')->groupBy('p.code'))
            ->groupBy('id', 'name')->orderByDesc('revenue')->get();
        $total = (float) $rows->sum('revenue');
        $rows = $rows->map(fn ($r) => (array) $r + ['profit' => (float) $r->revenue - (float) $r->cost, 'margin' => $r->revenue > 0 ? ((float) $r->revenue - (float) $r->cost) / (float) $r->revenue * 100 : 0,
            'share' => $total > 0 ? (float) $r->revenue / $total * 100 : 0]);
        $columns = array_merge($extra ? [['label' => 'Kode', 'key' => 'code']] : [], [['label' => $label, 'key' => 'name'], ['label' => 'Transaksi', 'key' => 'trx', 'type' => 'number'],
            ['label' => 'Qty', 'key' => 'qty', 'type' => 'qty'], ['label' => 'Diskon/Promo', 'key' => 'discount', 'type' => 'money'], ['label' => 'Omzet', 'key' => 'revenue', 'type' => 'money'],
            ['label' => 'HPP', 'key' => 'cost', 'type' => 'money'], ['label' => 'Laba Kotor', 'key' => 'profit', 'type' => 'money'], ['label' => 'Margin %', 'key' => 'margin', 'type' => 'number'],
            ['label' => 'Kontribusi %', 'key' => 'share', 'type' => 'number']]);
        $top = $rows->take(12);

        return ['columns' => $columns, 'rows' => $rows, 'totals' => $this->sum($rows, ['trx', 'qty', 'discount', 'revenue', 'cost', 'profit']),
            'chart' => ['type' => 'bar', 'horizontal' => true, 'labels' => $top->pluck('name'), 'datasets' => [['label' => 'Omzet', 'data' => $top->pluck('revenue')]]],
            'note' => 'Omzet per baris item (sebelum diskon tingkat transaksi, voucher, dan poin).'];
    }

    protected function salesByCashier(string $a, string $b, array $f): array
    {
        $rows = DB::table('sales as s')->join('users as u', 'u.id', '=', 's.user_id')->whereBetween('s.created_at', [$a, $b])
            ->selectRaw("u.name, SUM(s.status <> 'voided') trx, SUM(CASE WHEN s.status <> 'voided' THEN s.total ELSE 0 END) total,
                SUM(s.status = 'voided') voids, SUM(CASE WHEN s.status <> 'voided' THEN s.item_discount + s.transaction_discount ELSE 0 END) manual_disc")
            ->groupBy('u.id', 'u.name')->orderByDesc('total')->get()
            ->map(fn ($r) => (array) $r + ['avg' => $r->trx ? (float) $r->total / $r->trx : 0]);
        $refunds = DB::table('sale_returns as r')->join('users as u', 'u.id', '=', 'r.user_id')->whereBetween('r.created_at', [$a, $b])->groupBy('u.name')->selectRaw('u.name, SUM(r.refund_amount) v')->pluck('v', 'name');
        $diff = DB::table('cash_shifts as c')->join('users as u', 'u.id', '=', 'c.user_id')->whereBetween('c.opened_at', [$a, $b])->groupBy('u.name')->selectRaw('u.name, SUM(c.difference) v')->pluck('v', 'name');
        $rows = $rows->map(fn ($r) => $r + ['refund' => (float) ($refunds[$r['name']] ?? 0), 'cash_diff' => (float) ($diff[$r['name']] ?? 0)]);

        return ['columns' => [['label' => 'Kasir', 'key' => 'name'], ['label' => 'Transaksi', 'key' => 'trx', 'type' => 'number'], ['label' => 'Total Penjualan', 'key' => 'total', 'type' => 'money'],
            ['label' => 'Rata-rata/Trx', 'key' => 'avg', 'type' => 'money'], ['label' => 'Diskon Manual', 'key' => 'manual_disc', 'type' => 'money'], ['label' => 'Void', 'key' => 'voids', 'type' => 'number'],
            ['label' => 'Refund', 'key' => 'refund', 'type' => 'money'], ['label' => 'Selisih Kas', 'key' => 'cash_diff', 'type' => 'money']],
            'rows' => $rows, 'totals' => $this->sum($rows, ['trx', 'total', 'manual_disc', 'voids', 'refund', 'cash_diff']),
            'chart' => ['type' => 'bar', 'labels' => $rows->pluck('name'), 'datasets' => [['label' => 'Total penjualan', 'data' => $rows->pluck('total')]]]];
    }

    protected function salesByPayment(string $a, string $b, array $f): array
    {
        $rows = DB::table('sale_payments as p')->join('sales as s', 's.id', '=', 'p.sale_id')->where('s.status', '!=', 'voided')->whereBetween('s.created_at', [$a, $b])
            ->selectRaw('p.method, COUNT(DISTINCT s.id) trx, SUM(p.amount) amount')->groupBy('p.method')->orderByDesc('amount')->get();
        $change = (float) DB::table('sales')->where('status', '!=', 'voided')->whereBetween('created_at', [$a, $b])->sum('change_amount');
        $rows = $rows->map(fn ($r) => ['method' => payment_method_label($r->method), 'trx' => $r->trx,
            'amount' => (float) $r->amount - ($r->method === 'cash' ? $change : 0)]);
        $total = $rows->sum('amount');
        $rows = $rows->map(fn ($r) => $r + ['share' => $total > 0 ? $r['amount'] / $total * 100 : 0]);

        return ['columns' => [['label' => 'Metode', 'key' => 'method'], ['label' => 'Transaksi', 'key' => 'trx', 'type' => 'number'], ['label' => 'Nominal (bersih kembalian)', 'key' => 'amount', 'type' => 'money'], ['label' => 'Porsi %', 'key' => 'share', 'type' => 'number']],
            'rows' => $rows, 'totals' => $this->sum($rows, ['trx', 'amount']),
            'chart' => ['type' => 'doughnut', 'labels' => $rows->pluck('method'), 'datasets' => [['label' => 'Nominal', 'data' => $rows->pluck('amount')]]],
            'note' => 'QRIS, debit, kredit, transfer, dan e-wallet dicatat sebagai metode pembayaran (tanpa integrasi gateway).'];
    }

    // ================================================================ KEUANGAN
    public function finance(string $type, array $f): array
    {
        [$from, $to, $a, $b] = $this->range($f);
        $sum = $this->finance->summary($from, $to);
        if ($type === 'cashflow') {
            $in = DB::table('sale_payments as p')->join('sales as s', 's.id', '=', 'p.sale_id')->where('s.status', '!=', 'voided')->whereBetween('s.created_at', [$a, $b])
                ->selectRaw('p.method, SUM(p.amount) v')->groupBy('p.method')->pluck('v', 'method');
            $change = (float) DB::table('sales')->where('status', '!=', 'voided')->whereBetween('created_at', [$a, $b])->sum('change_amount');
            $refund = DB::table('sale_returns')->whereBetween('created_at', [$a, $b])->selectRaw('refund_method, SUM(refund_amount) v')->groupBy('refund_method')->pluck('v', 'refund_method');
            $supplier = (float) DB::table('supplier_payments')->whereBetween('payment_date', [$from, $to])->sum('amount');
            $expenses = (float) DB::table('expenses')->whereBetween('date', [$from, $to])->sum('amount');
            $cashIn = (float) DB::table('cash_movements')->where('type', 'in')->whereBetween('created_at', [$a, $b])->sum('amount');
            $rows = collect();
            foreach ($in as $m => $v) {
                $rows->push(['item' => 'Penerimaan penjualan — '.payment_method_label($m), 'in' => (float) $v - ($m === 'cash' ? $change : 0), 'out' => 0]);
            }
            $rows->push(['item' => 'Kas masuk lain (laci kasir)', 'in' => $cashIn, 'out' => 0]);
            foreach ($refund as $m => $v) {
                $rows->push(['item' => 'Refund pelanggan — '.payment_method_label($m), 'in' => 0, 'out' => (float) $v]);
            }
            $rows->push(['item' => 'Pembayaran ke supplier', 'in' => 0, 'out' => $supplier]);
            $rows->push(['item' => 'Pengeluaran operasional', 'in' => 0, 'out' => $expenses]);
            $rows = $rows->map(fn ($r) => $r + ['net' => $r['in'] - $r['out']]);

            return ['title' => 'Ringkasan Arus Kas', 'period' => [$from, $to], 'summary' => $sum,
                'columns' => [['label' => 'Pos', 'key' => 'item'], ['label' => 'Masuk', 'key' => 'in', 'type' => 'money'], ['label' => 'Keluar', 'key' => 'out', 'type' => 'money'], ['label' => 'Bersih', 'key' => 'net', 'type' => 'money']],
                'rows' => $rows, 'totals' => $this->sum($rows, ['in', 'out', 'net']),
                'note' => 'Arus kas dari aktivitas toko (penjualan, refund, pembayaran supplier, biaya). Setoran modal/penarikan pemilik tidak termasuk.'];
        }
        if ($type === 'expenses') {
            $rows = DB::table('expenses as e')->join('users as u', 'u.id', '=', 'e.user_id')->whereBetween('e.date', [$from, $to])->orderBy('e.date')
                ->get(['e.expense_no', 'e.date', 'e.category', 'e.description', 'e.amount', 'u.name as user'])->map(fn ($r) => (array) $r + ['date_label' => tgl($r->date)]);

            return ['title' => 'Laporan Pengeluaran', 'period' => [$from, $to], 'summary' => $sum,
                'columns' => [['label' => 'No.', 'key' => 'expense_no'], ['label' => 'Tanggal', 'key' => 'date_label'], ['label' => 'Kategori', 'key' => 'category'], ['label' => 'Keterangan', 'key' => 'description'], ['label' => 'Oleh', 'key' => 'user'], ['label' => 'Nominal', 'key' => 'amount', 'type' => 'money']],
                'rows' => $rows, 'totals' => $this->sum($rows, ['amount']),
                'chart' => ['type' => 'doughnut', 'labels' => $rows->groupBy('category')->keys(), 'datasets' => [['label' => 'Pengeluaran', 'data' => $rows->groupBy('category')->map->sum('amount')->values()]]]];
        }
        // Laba rugi per periode
        $days = Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        $monthly = $days > 62;
        $cursor = Carbon::parse($from);
        $rows = collect();
        while ($cursor->lte(Carbon::parse($to))) {
            $pStart = $cursor->toDateString();
            $pEnd = $monthly ? min($cursor->copy()->endOfMonth(), Carbon::parse($to))->toDateString() : $pStart;
            $s = $this->finance->summary($pStart, $pEnd);
            $rows->push(['label' => $monthly ? $cursor->translatedFormat('F Y') : $cursor->translatedFormat('D, d M'), 'gross_sales' => $s['gross_sales'], 'discounts' => $s['discounts'],
                'tax' => $s['tax'], 'returns' => $s['returns'], 'revenue' => $s['revenue'], 'cogs' => $s['cogs'], 'gross_profit' => $s['gross_profit'], 'expenses' => $s['expenses'],
                'operating_profit' => $s['operating_profit'], 'margin' => $s['gross_margin']]);
            $monthly ? $cursor->addMonth()->startOfMonth() : $cursor->addDay();
        }

        return ['title' => 'Laporan Laba Rugi Sederhana', 'period' => [$from, $to], 'summary' => $sum,
            'columns' => [['label' => $monthly ? 'Bulan' : 'Tanggal', 'key' => 'label'], ['label' => 'Penjualan Kotor', 'key' => 'gross_sales', 'type' => 'money'], ['label' => 'Diskon', 'key' => 'discounts', 'type' => 'money'],
                ['label' => 'Pajak', 'key' => 'tax', 'type' => 'money'], ['label' => 'Retur', 'key' => 'returns', 'type' => 'money'], ['label' => 'Pendapatan', 'key' => 'revenue', 'type' => 'money'],
                ['label' => 'HPP', 'key' => 'cogs', 'type' => 'money'], ['label' => 'Laba Kotor', 'key' => 'gross_profit', 'type' => 'money'], ['label' => 'Pengeluaran', 'key' => 'expenses', 'type' => 'money'],
                ['label' => 'Laba Operasional', 'key' => 'operating_profit', 'type' => 'money'], ['label' => 'Margin Kotor %', 'key' => 'margin', 'type' => 'number']],
            'rows' => $rows, 'totals' => $this->sum($rows, ['gross_sales', 'discounts', 'tax', 'returns', 'revenue', 'cogs', 'gross_profit', 'expenses', 'operating_profit']),
            'chart' => ['type' => 'bar', 'labels' => $rows->pluck('label'), 'datasets' => [['label' => 'Pendapatan', 'data' => $rows->pluck('revenue')], ['label' => 'HPP', 'data' => $rows->pluck('cogs')], ['label' => 'Laba kotor', 'data' => $rows->pluck('gross_profit')]]],
            'note' => 'Pendapatan = penjualan bersih setelah diskon, tidak termasuk pajak, dikurangi retur. HPP memakai metode rata-rata tertimbang bergerak.'];
    }

    // ================================================================ PERSEDIAAN
    public function inventory(string $type, array $f): array
    {
        [$from, $to, $a, $b] = $this->range($f);
        $products = Product::with(['unit', 'category', 'supplier'])->active()
            ->when($f['category'] ?? null, fn ($q, $c) => $q->where(fn ($w) => $w->where('category_id', $c)->orWhere('subcategory_id', $c)))
            ->when($f['product'] ?? null, fn ($q, $p) => $q->where('id', $p));
        $stockCols = [['label' => 'Kode', 'key' => 'code'], ['label' => 'Produk', 'key' => 'name'], ['label' => 'Kategori', 'key' => 'category'], ['label' => 'Satuan', 'key' => 'unit'],
            ['label' => 'Stok', 'key' => 'stock', 'type' => 'qty'], ['label' => 'Min', 'key' => 'min', 'type' => 'qty'], ['label' => 'Maks', 'key' => 'max', 'type' => 'qty'],
            ['label' => 'HPP Rata-rata', 'key' => 'cost', 'type' => 'money'], ['label' => 'Nilai Persediaan', 'key' => 'value', 'type' => 'money']];
        $map = fn ($p) => ['code' => $p->code, 'name' => $p->name, 'category' => $p->category?->name, 'unit' => $p->unit->symbol, 'stock' => (float) $p->stock, 'min' => (float) $p->min_stock,
            'max' => (float) $p->max_stock, 'cost' => (float) $p->average_cost, 'value' => max(0, (float) $p->stock) * (float) $p->average_cost, 'supplier' => $p->supplier?->name];

        switch ($type) {
            case 'stock':
            case 'value':
                $rows = $products->orderBy('name')->get()->map($map);
                if ($type === 'value') {
                    $grouped = $rows->groupBy('category')->map(fn ($g, $c) => ['category' => $c, 'sku' => $g->count(), 'stock' => $g->sum('stock'), 'value' => $g->sum('value')])->sortByDesc('value')->values();
                    $total = $grouped->sum('value');
                    $grouped = $grouped->map(fn ($r) => $r + ['share' => $total > 0 ? $r['value'] / $total * 100 : 0]);

                    return ['title' => 'Laporan Nilai Persediaan', 'period' => null, 'columns' => [['label' => 'Kategori', 'key' => 'category'], ['label' => 'Jumlah SKU', 'key' => 'sku', 'type' => 'number'],
                        ['label' => 'Total Unit', 'key' => 'stock', 'type' => 'qty'], ['label' => 'Nilai (HPP)', 'key' => 'value', 'type' => 'money'], ['label' => 'Porsi %', 'key' => 'share', 'type' => 'number']],
                        'rows' => $grouped, 'totals' => $this->sum($grouped, ['sku', 'stock', 'value']),
                        'chart' => ['type' => 'doughnut', 'labels' => $grouped->pluck('category'), 'datasets' => [['label' => 'Nilai', 'data' => $grouped->pluck('value')]]], 'note' => 'Dinilai dengan HPP rata-rata tertimbang bergerak.'];
                }

                return ['title' => 'Laporan Stok Saat Ini', 'period' => null, 'columns' => $stockCols, 'rows' => $rows, 'totals' => $this->sum($rows, ['value'])];
            case 'minimum':
                $rows = $products->whereColumn('stock', '<=', 'min_stock')->where('stock', '>', 0)->orderBy('name')->get()->map($map);

                return ['title' => 'Laporan Stok di Bawah Minimum', 'period' => null, 'columns' => array_merge($stockCols, [['label' => 'Supplier', 'key' => 'supplier']]), 'rows' => $rows, 'totals' => $this->sum($rows, ['value'])];
            case 'empty':
                $rows = $products->where('stock', '<=', 0)->orderBy('name')->get()->map($map);

                return ['title' => 'Laporan Stok Kosong', 'period' => null, 'columns' => array_merge($stockCols, [['label' => 'Supplier', 'key' => 'supplier']]), 'rows' => $rows, 'totals' => []];
            case 'over':
                $rows = $products->where('max_stock', '>', 0)->whereColumn('stock', '>', 'max_stock')->orderBy('name')->get()->map($map)
                    ->map(fn ($r) => $r + ['excess' => $r['stock'] - $r['max'], 'excess_value' => ($r['stock'] - $r['max']) * $r['cost']]);

                return ['title' => 'Laporan Stok Berlebih', 'period' => null, 'columns' => array_merge($stockCols, [['label' => 'Kelebihan', 'key' => 'excess', 'type' => 'qty'], ['label' => 'Nilai Kelebihan', 'key' => 'excess_value', 'type' => 'money']]),
                    'rows' => $rows, 'totals' => $this->sum($rows, ['value', 'excess_value'])];
            case 'expired':
                $rows = DB::table('stock_batches as b')->join('products as p', 'p.id', '=', 'b.product_id')->join('locations as l', 'l.id', '=', 'b.location_id')
                    ->where('b.qty_remaining', '>', 0)->whereNotNull('b.expiry_date')->whereDate('b.expiry_date', '<=', now()->addDays((int) ($f['days'] ?? 30)))
                    ->when($f['category'] ?? null, fn ($q, $c) => $q->where(fn ($w) => $w->where('p.category_id', $c)->orWhere('p.subcategory_id', $c)))
                    ->orderBy('b.expiry_date')->get(['p.code', 'p.name', 'b.batch_no', 'l.name as location', 'b.expiry_date', 'b.qty_remaining', 'b.unit_cost'])
                    ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'batch' => $r->batch_no, 'location' => $r->location, 'expiry' => tgl($r->expiry_date),
                        'days' => now()->startOfDay()->diffInDays(Carbon::parse($r->expiry_date), false), 'qty' => (float) $r->qty_remaining, 'value' => (float) $r->qty_remaining * (float) $r->unit_cost]);
                $written = DB::table('stock_movements')->where('type', 'expired')->whereBetween('created_at', [$a, $b])->selectRaw('SUM(-qty * unit_cost) v')->value('v');

                return ['title' => 'Laporan Barang Kedaluwarsa & Mendekati Kedaluwarsa', 'period' => [$from, $to], 'columns' => [['label' => 'Kode', 'key' => 'code'], ['label' => 'Produk', 'key' => 'name'], ['label' => 'Batch', 'key' => 'batch'],
                    ['label' => 'Lokasi', 'key' => 'location'], ['label' => 'Kedaluwarsa', 'key' => 'expiry'], ['label' => 'Sisa Hari', 'key' => 'days', 'type' => 'number'], ['label' => 'Qty', 'key' => 'qty', 'type' => 'qty'], ['label' => 'Nilai', 'key' => 'value', 'type' => 'money']],
                    'rows' => $rows, 'totals' => $this->sum($rows, ['qty', 'value']), 'note' => 'Batch berstok yang kedaluwarsa ≤ '.($f['days'] ?? 30).' hari (nilai negatif = sudah lewat). Nilai barang kedaluwarsa yang dikeluarkan dalam periode: '.rupiah($written).'.'];
            case 'damaged':
                $rows = DB::table('stock_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')->leftJoin('users as u', 'u.id', '=', 'm.user_id')
                    ->whereIn('m.type', ['damaged', 'expired'])->whereBetween('m.created_at', [$a, $b])
                    ->when($f['category'] ?? null, fn ($q, $c) => $q->where(fn ($w) => $w->where('p.category_id', $c)->orWhere('p.subcategory_id', $c)))
                    ->orderBy('m.created_at')->get(['m.created_at', 'p.name', 'm.type', 'm.reference_no', 'm.qty', 'm.unit_cost', 'm.notes', 'u.name as user'])
                    ->map(fn ($r) => ['time' => tgl($r->created_at, true), 'name' => $r->name, 'type' => movement_type_label($r->type), 'ref' => $r->reference_no, 'qty' => -(float) $r->qty,
                        'value' => -(float) $r->qty * (float) $r->unit_cost, 'notes' => $r->notes, 'user' => $r->user]);

                return ['title' => 'Laporan Barang Rusak & Kedaluwarsa (Dikeluarkan)', 'period' => [$from, $to], 'columns' => [['label' => 'Waktu', 'key' => 'time'], ['label' => 'Produk', 'key' => 'name'], ['label' => 'Jenis', 'key' => 'type'],
                    ['label' => 'Referensi', 'key' => 'ref'], ['label' => 'Qty', 'key' => 'qty', 'type' => 'qty'], ['label' => 'Nilai Kerugian', 'key' => 'value', 'type' => 'money'], ['label' => 'Keterangan', 'key' => 'notes'], ['label' => 'Oleh', 'key' => 'user']],
                    'rows' => $rows, 'totals' => $this->sum($rows, ['qty', 'value'])];
            case 'fast':
            case 'slow':
                $days = max(1, Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1);
                $sold = DB::table('sale_items as si')->join('sales as s', 's.id', '=', 'si.sale_id')->where('s.status', '!=', 'voided')->whereBetween('s.created_at', [$a, $b])
                    ->groupBy('si.product_id')->selectRaw('si.product_id, SUM(si.qty - si.returned_qty) q, SUM(si.line_total) r')->get()->keyBy('product_id');
                $rows = $products->get()->map(fn ($p) => $map($p) + ['sold' => (float) ($sold[$p->id]->q ?? 0), 'revenue' => (float) ($sold[$p->id]->r ?? 0)])
                    ->map(fn ($r) => $r + ['per_day' => $r['sold'] / $days, 'cover' => $r['sold'] > 0 ? $r['stock'] / ($r['sold'] / $days) : null]);
                $rows = ($type === 'fast' ? $rows->sortByDesc('sold') : $rows->sortBy('sold'))->values()->take((int) ($f['limit'] ?? 30));

                return ['title' => $type === 'fast' ? 'Laporan Produk Fast Moving' : 'Laporan Produk Slow Moving', 'period' => [$from, $to],
                    'columns' => [['label' => 'Kode', 'key' => 'code'], ['label' => 'Produk', 'key' => 'name'], ['label' => 'Kategori', 'key' => 'category'], ['label' => 'Terjual', 'key' => 'sold', 'type' => 'qty'],
                        ['label' => 'Rata-rata/Hari', 'key' => 'per_day', 'type' => 'number'], ['label' => 'Omzet', 'key' => 'revenue', 'type' => 'money'], ['label' => 'Stok', 'key' => 'stock', 'type' => 'qty'],
                        ['label' => 'Hari Tercukupi', 'key' => 'cover', 'type' => 'number'], ['label' => 'Nilai Stok', 'key' => 'value', 'type' => 'money']],
                    'rows' => $rows, 'totals' => $this->sum($rows, ['sold', 'revenue', 'value']),
                    'chart' => ['type' => 'bar', 'horizontal' => true, 'labels' => $rows->take(15)->pluck('name'), 'datasets' => [['label' => 'Terjual', 'data' => $rows->take(15)->pluck('sold')]]]];
            default:
                abort(404);
        }
    }

    // ================================================================ AI
    public function ai(string $type, array $f): array
    {
        $latest = AiRecommendation::max('generated_at');
        $recs = $latest ? AiRecommendation::with('product.unit', 'product.category')->where('generated_at', $latest)
            ->when($f['category'] ?? null, fn ($q, $c) => $q->whereHas('product', fn ($p) => $p->where('category_id', $c)))
            ->when($f['product'] ?? null, fn ($q, $p) => $q->where('product_id', $p))->get()->sortBy('product.name')->values() : collect();
        $label = fn ($m) => \App\Http\Controllers\AiController::LABELS[$m] ?? $m;
        $meta = ['period' => null, 'note' => $latest ? 'Prediksi diperbarui '.tgl($latest, true).'. Periode prediksi 30 hari mulai hari ini.' : 'Belum ada prediksi AI.'];
        switch ($type) {
            case 'forecast':
                $rows = $recs->map(fn ($r) => ['name' => $r->product->name, 'model' => $label($r->model_type), 'quality' => $r->data_quality, 'f7' => (float) $r->forecast_7d, 'f14' => (float) $r->forecast_14d,
                    'f30' => (float) $r->forecast_30d, 'avg' => (float) $r->avg_daily_demand, 'value30' => (float) $r->forecast_30d * (float) $r->product->selling_price, 'trend' => $r->trend, 'trend_pct' => $r->trend_pct]);

                return $meta + ['title' => 'Laporan Prediksi Permintaan', 'columns' => [['label' => 'Produk', 'key' => 'name'], ['label' => 'Model', 'key' => 'model'], ['label' => 'Kualitas Data', 'key' => 'quality'],
                    ['label' => '7 Hari', 'key' => 'f7', 'type' => 'number'], ['label' => '14 Hari', 'key' => 'f14', 'type' => 'number'], ['label' => '30 Hari', 'key' => 'f30', 'type' => 'number'], ['label' => 'Rata-rata/Hari', 'key' => 'avg', 'type' => 'number'],
                    ['label' => 'Prediksi Penjualan 30 Hari (Rp)', 'key' => 'value30', 'type' => 'money'], ['label' => 'Tren', 'key' => 'trend'], ['label' => 'Tren %', 'key' => 'trend_pct', 'type' => 'number']],
                    'rows' => $rows, 'totals' => $this->sum($rows, ['f7', 'f14', 'f30', 'value30'])];
            case 'needs':
            case 'recommendation':
                $rows = $recs->when($type === 'recommendation', fn ($c) => $c->where('recommended_qty', '>', 0))->map(fn ($r) => ['name' => $r->product->name, 'unit' => $r->product->unit->symbol,
                    'stock' => (float) $r->stock_on_hand, 'on_order' => (float) $r->on_order_qty, 'lead' => $r->lead_time_days, 'ss' => (float) $r->safety_stock, 'rop' => (float) $r->reorder_point,
                    'rec' => (float) $r->recommended_qty, 'value' => (float) $r->recommended_qty * (float) $r->product->purchase_price, 'cover' => $r->days_of_cover, 'risk' => $r->stockout_risk ? 'Ya' : '-'])->values();

                return $meta + ['title' => $type === 'needs' ? 'Laporan Prediksi Kebutuhan Stok' : 'Laporan Rekomendasi Pembelian', 'columns' => [['label' => 'Produk', 'key' => 'name'], ['label' => 'Satuan', 'key' => 'unit'],
                    ['label' => 'Stok', 'key' => 'stock', 'type' => 'qty'], ['label' => 'Dalam Perjalanan', 'key' => 'on_order', 'type' => 'qty'], ['label' => 'Lead Time', 'key' => 'lead', 'type' => 'number'],
                    ['label' => 'Safety Stock', 'key' => 'ss', 'type' => 'number'], ['label' => 'Reorder Point', 'key' => 'rop', 'type' => 'number'], ['label' => 'Rekomendasi Pesan', 'key' => 'rec', 'type' => 'qty'],
                    ['label' => 'Estimasi Nilai', 'key' => 'value', 'type' => 'money'], ['label' => 'Hari Tercukupi', 'key' => 'cover', 'type' => 'number'], ['label' => 'Risiko Habis', 'key' => 'risk']],
                    'rows' => $rows, 'totals' => $this->sum($rows, ['rec', 'value'])];
            case 'accuracy':
                $runs = AiModelRun::with('product:id,name')->where('is_selected', true)->get()->sortBy('product.name')->values();
                $rows = $runs->map(fn ($r) => ['name' => $r->product->name, 'model' => $label($r->model_type), 'version' => $r->model_version, 'train' => tgl($r->train_start).' – '.tgl($r->train_end),
                    'n' => $r->n_observations, 'mae' => $r->mae, 'rmse' => $r->rmse, 'mape' => $r->mape, 'smape' => $r->smape]);

                return ['title' => 'Laporan Akurasi Prediksi (Model Terpilih)', 'period' => null, 'columns' => [['label' => 'Produk', 'key' => 'name'], ['label' => 'Model', 'key' => 'model'], ['label' => 'Versi', 'key' => 'version'],
                    ['label' => 'Data Latih', 'key' => 'train'], ['label' => 'Obs.', 'key' => 'n', 'type' => 'number'], ['label' => 'MAE', 'key' => 'mae', 'type' => 'number'], ['label' => 'RMSE', 'key' => 'rmse', 'type' => 'number'],
                    ['label' => 'MAPE %', 'key' => 'mape', 'type' => 'number'], ['label' => 'sMAPE %', 'key' => 'smape', 'type' => 'number']],
                    'rows' => $rows, 'totals' => [], 'note' => 'Evaluasi rolling-origin pada data uji yang tidak dipakai saat pelatihan. MAPE hanya pada hari dengan penjualan > 0.'];
            case 'models':
                $runs = AiModelRun::whereIn('id', AiModelRun::selectRaw('MAX(id)')->groupBy('product_id', 'model_type'))->where('status', 'ok')->whereNotNull('mae')->get();
                $winners = $runs->groupBy('product_id')->map(fn ($g) => $g->sortBy('mae')->first()->model_type)->countBy();
                $rows = $runs->groupBy('model_type')->map(fn ($g, $m) => ['model' => $label($m), 'n' => $g->count(), 'wins' => $winners[$m] ?? 0, 'mae' => $g->avg('mae'), 'rmse' => $g->avg('rmse'),
                    'mape' => $g->whereNotNull('mape')->avg('mape'), 'smape' => $g->whereNotNull('smape')->avg('smape')])->sortBy('mae')->values();

                return ['title' => 'Laporan Perbandingan Model', 'period' => null, 'columns' => [['label' => 'Model', 'key' => 'model'], ['label' => 'Produk Dievaluasi', 'key' => 'n', 'type' => 'number'],
                    ['label' => 'Menang', 'key' => 'wins', 'type' => 'number'], ['label' => 'MAE', 'key' => 'mae', 'type' => 'number'], ['label' => 'RMSE', 'key' => 'rmse', 'type' => 'number'], ['label' => 'MAPE %', 'key' => 'mape', 'type' => 'number'], ['label' => 'sMAPE %', 'key' => 'smape', 'type' => 'number']],
                    'rows' => $rows, 'totals' => [], 'chart' => ['type' => 'bar', 'labels' => $rows->pluck('model'), 'datasets' => [['label' => 'MAE rata-rata', 'data' => $rows->pluck('mae')]]]];
            default:
                abort(404);
        }
    }

    // ================================================================ PROMOSI
    public function promotions(array $f): array
    {
        [$from, $to, $a, $b] = $this->range($f);
        $promos = Promotion::with('items')->where('starts_at', '<=', $b)->where('ends_at', '>=', $a)->orderBy('starts_at')->get();
        $rows = $promos->map(function (Promotion $p) use ($a, $b) {
            $start = max(Carbon::parse($a), $p->starts_at);
            $end = min(Carbon::parse($b), $p->ends_at);
            $agg = DB::table('sale_items as si')->join('sales as s', 's.id', '=', 'si.sale_id')->where('s.status', '!=', 'voided')->where('si.promotion_id', $p->id)
                ->whereBetween('s.created_at', [$start, $end])->selectRaw('COUNT(DISTINCT s.id) trx, SUM(si.qty) qty, SUM(si.promo_discount) disc, SUM(si.line_total) rev, SUM(si.qty * si.unit_cost) cost')->first();
            // Uplift: rata-rata qty harian produk sasaran selama promo vs 28 hari sebelum promo dimulai
            $productIds = $p->scope === 'product' ? $p->items->pluck('product_id')->filter()->all()
                : Product::whereIn('category_id', $p->items->pluck('category_id'))->orWhereIn('subcategory_id', $p->items->pluck('category_id'))->pluck('id')->all();
            $qtyIn = fn ($s, $e) => (float) DB::table('sale_items as si')->join('sales as s', 's.id', '=', 'si.sale_id')->where('s.status', '!=', 'voided')
                ->whereIn('si.product_id', $productIds ?: [0])->whereBetween('s.created_at', [$s, $e])->sum('si.qty');
            $days = max(1, $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
            $during = $qtyIn($start, $end) / $days;
            $before = $qtyIn($p->starts_at->copy()->subDays(28), $p->starts_at->copy()->subSecond()) / 28;

            return ['name' => $p->name, 'type' => ['percent' => 'Diskon %', 'fixed' => 'Potongan', 'special_price' => 'Harga khusus', 'bogo' => 'Beli X gratis Y'][$p->type],
                'period' => tgl($p->starts_at).' – '.tgl($p->ends_at), 'trx' => (int) $agg->trx, 'qty' => (float) $agg->qty, 'discount' => (float) $agg->disc,
                'revenue' => (float) $agg->rev, 'profit' => (float) $agg->rev - (float) $agg->cost, 'before' => $before, 'during' => $during,
                'uplift' => $before > 0 ? ($during - $before) / $before * 100 : null, 'roi' => $agg->disc > 0 ? ((float) $agg->rev - (float) $agg->cost) / (float) $agg->disc : null];
        });

        return ['title' => 'Laporan Efektivitas Promosi', 'period' => [$from, $to], 'columns' => [['label' => 'Promosi', 'key' => 'name'], ['label' => 'Jenis', 'key' => 'type'], ['label' => 'Periode', 'key' => 'period'],
            ['label' => 'Transaksi', 'key' => 'trx', 'type' => 'number'], ['label' => 'Qty', 'key' => 'qty', 'type' => 'qty'], ['label' => 'Total Potongan', 'key' => 'discount', 'type' => 'money'],
            ['label' => 'Omzet', 'key' => 'revenue', 'type' => 'money'], ['label' => 'Laba Kotor', 'key' => 'profit', 'type' => 'money'], ['label' => 'Qty/Hari Sebelum', 'key' => 'before', 'type' => 'number'],
            ['label' => 'Qty/Hari Selama', 'key' => 'during', 'type' => 'number'], ['label' => 'Uplift %', 'key' => 'uplift', 'type' => 'number'], ['label' => 'Laba per Rp Potongan', 'key' => 'roi', 'type' => 'number']],
            'rows' => $rows, 'totals' => $this->sum($rows, ['trx', 'qty', 'discount', 'revenue', 'profit']),
            'chart' => ['type' => 'bar', 'labels' => $rows->pluck('name'), 'datasets' => [['label' => 'Uplift %', 'data' => $rows->pluck('uplift')]]],
            'note' => 'Uplift membandingkan rata-rata penjualan harian produk sasaran selama promo terhadap 28 hari sebelum promo. "Laba per Rp potongan" = laba kotor ÷ total potongan.'];
    }

    protected function sum(Collection $rows, array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = $rows->sum(fn ($r) => (float) ($r[$k] ?? 0));
        }

        return $out;
    }
}
