<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\ExcelExporter;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * Semua laporan mendukung filter tanggal, kategori, produk, serta
 * ekspor PDF (?export=pdf), Excel (?export=xlsx), dan cetak (?export=print).
 */
class ReportController extends Controller
{
    public const TYPES = [
        'sales' => ['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan', 'yearly' => 'Tahunan', 'product' => 'Per produk', 'category' => 'Per kategori', 'cashier' => 'Per kasir', 'payment' => 'Per metode bayar'],
        'finance' => ['profit' => 'Laba rugi (pendapatan, HPP, laba kotor, diskon, pajak)', 'cashflow' => 'Ringkasan arus kas', 'expenses' => 'Pengeluaran'],
        'inventory' => ['stock' => 'Stok saat ini', 'value' => 'Nilai persediaan', 'minimum' => 'Di bawah stok minimum', 'empty' => 'Stok kosong', 'over' => 'Stok berlebih',
            'expired' => 'Kedaluwarsa', 'damaged' => 'Barang rusak', 'fast' => 'Fast moving', 'slow' => 'Slow moving'],
        'ai' => ['forecast' => 'Prediksi permintaan', 'needs' => 'Prediksi kebutuhan stok', 'accuracy' => 'Akurasi prediksi', 'models' => 'Perbandingan model', 'recommendation' => 'Rekomendasi pembelian'],
    ];

    public function __construct(protected ReportService $reports)
    {
    }

    public function sales(Request $r, ExcelExporter $x) { return $this->render($r, $x, 'sales', $r->get('type', 'daily')); }
    public function finance(Request $r, ExcelExporter $x) { return $this->render($r, $x, 'finance', $r->get('type', 'profit')); }
    public function inventory(Request $r, ExcelExporter $x) { return $this->render($r, $x, 'inventory', $r->get('type', 'stock')); }
    public function ai(Request $r, ExcelExporter $x) { return $this->render($r, $x, 'ai', $r->get('type', 'forecast')); }
    public function promotions(Request $r, ExcelExporter $x) { return $this->render($r, $x, 'promotions', 'effectiveness'); }

    protected function render(Request $request, ExcelExporter $excel, string $group, string $type)
    {
        $filters = $request->validate([
            'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'category' => 'nullable|integer', 'product' => 'nullable|integer',
            'days' => 'nullable|integer|min:1|max:365', 'limit' => 'nullable|integer|min:5|max:500', 'export' => 'nullable|in:pdf,xlsx,print',
        ]);
        abort_unless($group === 'promotions' || isset(self::TYPES[$group][$type]), 404);
        $report = $group === 'promotions' ? $this->reports->promotions($filters) : $this->reports->{$group}($type, $filters);
        $meta = array_filter([
            'Periode' => ! empty($report['period']) ? tgl($report['period'][0]).' s.d. '.tgl($report['period'][1]) : 'Posisi per '.tgl(now(), true),
            'Kategori' => ! empty($filters['category']) ? Category::find($filters['category'])?->name : null,
            'Produk' => ! empty($filters['product']) ? Product::find($filters['product'])?->name : null,
        ]);
        $export = $filters['export'] ?? null;
        if ($export) {
            AuditLogger::log('export', 'report', "Ekspor {$report['title']} ({$export})");
        }
        $slug = \Illuminate\Support\Str::slug($report['title']).'-'.now()->format('Ymd-His');
        if ($export === 'xlsx') {
            return $excel->download($slug.'.xlsx', $report['title'], $report['columns'], $report['rows'], $meta, $this->totalsRow($report));
        }
        if ($export === 'pdf') {
            $wide = count($report['columns']) > 7;

            return Pdf::loadView('reports.pdf', compact('report', 'meta'))->setPaper('a4', $wide ? 'landscape' : 'portrait')->download($slug.'.pdf');
        }
        if ($export === 'print') {
            return view('reports.print', compact('report', 'meta'));
        }

        return view('reports.show', [
            'report' => $report, 'meta' => $meta, 'group' => $group, 'type' => $type, 'types' => self::TYPES[$group] ?? [],
            'filters' => $filters + ['from' => $report['period'][0] ?? null, 'to' => $report['period'][1] ?? null],
            'categories' => Category::orderBy('name')->get(), 'products' => ! empty($filters['product']) ? Product::whereKey($filters['product'])->get() : collect(),
            'route' => 'reports.'.$group,
        ]);
    }

    protected function totalsRow(array $report): array
    {
        return $report['totals'] ?? [];
    }
}
