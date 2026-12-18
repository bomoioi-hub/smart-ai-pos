<?php

namespace App\Http\Controllers;

use App\Models\AiForecast;
use App\Models\AiJob;
use App\Models\AiModelRun;
use App\Models\AiRecommendation;
use App\Models\Category;
use App\Models\Product;
use App\Services\AiClient;
use App\Services\AuditLogger;
use App\Services\ExcelExporter;
use App\Services\PurchaseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AiController extends Controller
{
    public const LABELS = ['moving_average' => 'Moving Average', 'exp_smoothing' => 'Exponential Smoothing', 'random_forest' => 'Random Forest',
        'xgboost' => 'XGBoost', 'lstm' => 'LSTM', 'none' => 'Tanpa model (data kosong)'];

    public function index(AiClient $ai)
    {
        $latest = AiRecommendation::max('generated_at');
        $recs = $latest ? AiRecommendation::with('product.unit')->where('generated_at', $latest)->get() : collect();
        $selected = AiModelRun::where('is_selected', true)->get();
        $byModel = AiModelRun::where('status', 'ok')->whereNotNull('mae')
            ->whereIn('id', AiModelRun::selectRaw('MAX(id)')->groupBy('product_id', 'model_type'))
            ->selectRaw('model_type, COUNT(*) n, AVG(mae) mae, AVG(rmse) rmse, AVG(mape) mape, AVG(smape) smape')->groupBy('model_type')->get()->keyBy('model_type');
        $wins = $selected->groupBy('model_type')->map->count();

        // Nilai prediksi penjualan 30 hari (Rp) dari model vs 30 hari terakhir aktual
        $forecastRevenue = $latest ? (float) DB::table('ai_forecasts')->join('products', 'products.id', '=', 'ai_forecasts.product_id')
            ->where('generated_at', $latest)->selectRaw('SUM(predicted_qty * products.selling_price) v')->value('v') : 0;
        $actualRevenue = (float) DB::table('sales')->where('status', '!=', 'voided')->where('created_at', '>=', now()->subDays(30)->startOfDay())
            ->where('created_at', '<', now()->startOfDay())->sum('total');

        return view('ai.index', [
            'health' => $ai->health(),
            'latest' => $latest,
            'recs' => $recs,
            'stats' => [
                'products' => $recs->count(),
                'stockout' => $recs->where('stockout_risk', true)->count(),
                'overstock' => $recs->where('overstock', true)->count(),
                'fast' => $recs->where('movement_class', 'fast')->count(),
                'slow' => $recs->whereIn('movement_class', ['slow', 'dead'])->count(),
                'up' => $recs->where('trend', 'up')->count(),
                'to_order' => $recs->where('recommended_qty', '>', 0)->count(),
                'insufficient' => $recs->where('data_quality', '!=', 'ok')->count(),
                'order_value' => $recs->sum(fn ($r) => (float) $r->recommended_qty * (float) $r->product->purchase_price),
                'forecast_revenue' => $forecastRevenue, 'actual_revenue' => $actualRevenue,
            ],
            'byModel' => $byModel, 'wins' => $wins,
            'avgSelected' => ['mae' => $selected->avg('mae'), 'mape' => $selected->whereNotNull('mape')->avg('mape'), 'smape' => $selected->whereNotNull('smape')->avg('smape')],
            'jobs' => AiJob::with('user')->orderByDesc('id')->limit(8)->get(),
            'running' => AiJob::whereIn('status', ['queued', 'running'])->where('created_at', '>=', now()->subHours(3))->latest('id')->first(),
            'labels' => self::LABELS,
            'chart' => $this->aggregateChart($latest),
        ]);
    }

    /** Agregat semua produk: aktual 60 hari + prediksi 30 hari (unit). */
    protected function aggregateChart(?string $latest): array
    {
        $actual = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sales.status', '!=', 'voided')
            ->where('sales.created_at', '>=', now()->subDays(60)->startOfDay())->where('sales.created_at', '<', now()->startOfDay())
            ->selectRaw('DATE(sales.created_at) d, SUM(sale_items.qty - sale_items.returned_qty) q')->groupBy('d')->pluck('q', 'd');
        $fc = $latest ? AiForecast::where('generated_at', $latest)->selectRaw('forecast_date d, SUM(predicted_qty) q, SUM(lower_qty) lo, SUM(upper_qty) hi')
            ->groupBy('forecast_date')->orderBy('forecast_date')->get()->keyBy(fn ($r) => \Carbon\Carbon::parse($r->d)->toDateString()) : collect();
        $days = collect(range(60, 1))->map(fn ($i) => now()->subDays($i)->toDateString())->merge($fc->keys())->unique()->values();

        return [
            'labels' => $days->map(fn ($d) => \Carbon\Carbon::parse($d)->format('d/m')),
            'actual' => $days->map(fn ($d) => isset($actual[$d]) ? round((float) $actual[$d], 2) : null),
            'forecast' => $days->map(fn ($d) => isset($fc[$d]) ? round((float) $fc[$d]->q, 2) : null),
            'lower' => $days->map(fn ($d) => isset($fc[$d]) ? round((float) $fc[$d]->lo, 2) : null),
            'upper' => $days->map(fn ($d) => isset($fc[$d]) ? round((float) $fc[$d]->hi, 2) : null),
        ];
    }

    public function recommendations(Request $request)
    {
        $latest = AiRecommendation::max('generated_at');
        $recs = $latest ? AiRecommendation::with(['product.unit', 'product.supplier', 'product.category'])->where('generated_at', $latest)
            ->when($request->filter === 'order', fn ($q) => $q->where('recommended_qty', '>', 0))
            ->when($request->filter === 'risk', fn ($q) => $q->where('stockout_risk', true))
            ->when($request->filter === 'overstock', fn ($q) => $q->where('overstock', true))
            ->when(in_array($request->filter, ['fast', 'slow', 'dead', 'medium'], true), fn ($q) => $q->where('movement_class', $request->filter))
            ->when($request->filter === 'up', fn ($q) => $q->where('trend', 'up'))
            ->when($request->supplier, fn ($q, $s) => $q->whereHas('product', fn ($p) => $p->where('supplier_id', $s)))
            ->when($request->category, fn ($q, $c) => $q->whereHas('product', fn ($p) => $p->where('category_id', $c)))
            ->orderByDesc('stockout_risk')->orderByDesc('recommended_qty')->get() : collect();

        return view('ai.recommendations', ['recs' => $recs, 'latest' => $latest, 'labels' => self::LABELS,
            'suppliers' => \App\Models\Supplier::orderBy('name')->get(['id', 'name']), 'categories' => Category::whereNull('parent_id')->orderBy('name')->get()]);
    }

    public function models(Request $request)
    {
        $runs = AiModelRun::with('product:id,name')->whereIn('id', AiModelRun::selectRaw('MAX(id)')->groupBy('product_id', 'model_type'))
            ->get()->groupBy('product_id');
        $summary = $runs->flatten()->where('status', 'ok')->whereNotNull('mae')->groupBy('model_type')->map(fn ($g) => [
            'n' => $g->count(), 'mae' => $g->avg('mae'), 'rmse' => $g->avg('rmse'), 'mape' => $g->whereNotNull('mape')->avg('mape'), 'smape' => $g->whereNotNull('smape')->avg('smape'),
            'wins' => $runs->filter(fn ($pr) => optional($pr->where('status', 'ok')->whereNotNull('mae')->sortBy('mae')->first())->model_type === $g->first()->model_type)->count(),
        ]);

        return view('ai.models', ['runs' => $runs, 'summary' => $summary, 'labels' => self::LABELS, 'order' => array_keys(array_diff_key(self::LABELS, ['none' => 1]))]);
    }

    public function product(Product $product)
    {
        $runs = AiModelRun::where('product_id', $product->id)->orderByDesc('id')->limit(30)->get();
        $selected = $runs->firstWhere('is_selected', true);
        $rec = AiRecommendation::where('product_id', $product->id)->orderByDesc('generated_at')->first();
        $latestGen = AiForecast::where('product_id', $product->id)->max('generated_at');
        $forecast = $latestGen ? AiForecast::where('product_id', $product->id)->where('generated_at', $latestGen)->orderBy('forecast_date')->get() : collect();
        $actual = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sales.status', '!=', 'voided')->where('sale_items.product_id', $product->id)
            ->where('sales.created_at', '>=', now()->subDays(90)->startOfDay())->where('sales.created_at', '<', now()->startOfDay())
            ->selectRaw('DATE(sales.created_at) d, SUM(sale_items.qty - sale_items.returned_qty) q')->groupBy('d')->pluck('q', 'd');

        // Prediksi lama yang tanggalnya sudah lewat → dibandingkan dengan penjualan aktual (akurasi nyata di lapangan)
        $past = AiForecast::where('product_id', $product->id)->where('forecast_date', '<', now()->toDateString())->where('forecast_date', '>=', now()->subDays(60)->toDateString())
            ->orderBy('generated_at')->get()->keyBy(fn ($f) => $f->forecast_date->toDateString()); // pakai prediksi terbaru per tanggal
        $realized = $past->map(fn ($f, $d) => ['date' => $d, 'pred' => (float) $f->predicted_qty, 'actual' => (float) ($actual[$d] ?? 0)])->values();
        $realMae = $realized->count() ? $realized->avg(fn ($r) => abs($r['pred'] - $r['actual'])) : null;

        $days = collect(range(90, 1))->map(fn ($i) => now()->subDays($i)->toDateString());
        $testPred = $selected?->test_predicted ? collect($selected->test_predicted['dates'])->combine($selected->test_predicted['values']) : collect();
        $fcMap = $forecast->keyBy(fn ($f) => $f->forecast_date->toDateString());
        $all = $days->merge($fcMap->keys())->values();
        $chart = [
            'labels' => $all->map(fn ($d) => \Carbon\Carbon::parse($d)->format('d/m')),
            'actual' => $all->map(fn ($d) => $d < now()->toDateString() ? (float) ($actual[$d] ?? 0) : null),
            'test' => $all->map(fn ($d) => isset($testPred[$d]) ? (float) $testPred[$d] : null),
            'forecast' => $all->map(fn ($d) => isset($fcMap[$d]) ? (float) $fcMap[$d]->predicted_qty : null),
            'lower' => $all->map(fn ($d) => isset($fcMap[$d]) ? (float) $fcMap[$d]->lower_qty : null),
            'upper' => $all->map(fn ($d) => isset($fcMap[$d]) ? (float) $fcMap[$d]->upper_qty : null),
        ];

        return view('ai.product', compact('product', 'runs', 'selected', 'rec', 'forecast', 'chart', 'realized', 'realMae') + ['labels' => self::LABELS]);
    }

    public function plot(Product $product, AiClient $ai)
    {
        $png = $ai->plot($product->id, (int) request('days', 90));
        abort_unless($png, 503, 'Grafik tidak tersedia (layanan AI tidak aktif).');

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store']);
    }

    public function run(Request $request, string $type, AiClient $ai)
    {
        $ids = null;
        if ($type === 'train') {
            // Train: hanya produk yang belum punya model terlatih; bila semua sudah, latih semua.
            $trained = AiModelRun::where('is_selected', true)->pluck('product_id')->unique();
            $untrained = Product::active()->whereNotIn('id', $trained)->pluck('id');
            $ids = $trained->isNotEmpty() && $untrained->isNotEmpty() ? $untrained->all() : null;
        }
        if ($request->filled('product_id')) {
            $ids = [(int) $request->product_id];
        }
        $job = $ai->start($type, $request->user()->id, $ids);
        AuditLogger::log('ai_'.$type, 'ai', 'Menjalankan AI: '.['train' => 'Train Model', 'retrain' => 'Retrain Model', 'predict' => 'Generate Prediction', 'compare' => 'Compare Models'][$type]
            .($ids ? ' ('.count($ids).' produk)' : ' (semua produk)'), $job);

        return $request->expectsJson() ? response()->json(['job' => $job]) : back()->with('success', 'Proses AI dimulai di latar belakang. Status diperbarui otomatis.');
    }

    public function jobStatus()
    {
        $job = AiJob::latest('id')->first();

        return response()->json($job ? $job->only(['id', 'type', 'status', 'total_products', 'processed_products', 'message', 'started_at', 'finished_at']) : null);
    }

    public function job(AiJob $job)
    {
        return response()->json($job);
    }

    public function health(AiClient $ai)
    {
        return response()->json($ai->health());
    }

    public function export(ExcelExporter $excel)
    {
        $latest = AiRecommendation::max('generated_at');
        abort_unless($latest, 404, 'Belum ada prediksi.');
        $rows = AiRecommendation::with('product.unit', 'product.supplier')->where('generated_at', $latest)->get()->sortBy('product.name')->map(fn ($r) => [
            'code' => $r->product->code, 'name' => $r->product->name, 'supplier' => $r->product->supplier?->name, 'model' => self::LABELS[$r->model_type] ?? $r->model_type,
            'quality' => $r->data_quality, 'f7' => $r->forecast_7d, 'f14' => $r->forecast_14d, 'f30' => $r->forecast_30d, 'avg' => $r->avg_daily_demand,
            'lead' => $r->lead_time_days, 'ss' => $r->safety_stock, 'rop' => $r->reorder_point, 'stock' => $r->stock_on_hand, 'on_order' => $r->on_order_qty,
            'rec' => $r->recommended_qty, 'unit' => $r->product->unit->symbol, 'value' => (float) $r->recommended_qty * (float) $r->product->purchase_price,
            'cover' => $r->days_of_cover, 'class' => $r->movement_class, 'trend' => $r->trend, 'risk' => $r->stockout_risk ? 'Ya' : '', 'over' => $r->overstock ? 'Ya' : '',
        ])->values();

        return $excel->download('prediksi-ai-'.now()->format('Ymd-His').'.xlsx', 'Prediksi & Rekomendasi Pembelian AI', [
            ['label' => 'Kode', 'key' => 'code'], ['label' => 'Produk', 'key' => 'name'], ['label' => 'Supplier', 'key' => 'supplier'], ['label' => 'Model', 'key' => 'model'],
            ['label' => 'Kualitas Data', 'key' => 'quality'], ['label' => 'Prediksi 7 Hari', 'key' => 'f7', 'type' => 'number'], ['label' => 'Prediksi 14 Hari', 'key' => 'f14', 'type' => 'number'],
            ['label' => 'Prediksi 30 Hari', 'key' => 'f30', 'type' => 'number'], ['label' => 'Rata-rata/Hari', 'key' => 'avg', 'type' => 'number'], ['label' => 'Lead Time', 'key' => 'lead', 'type' => 'number'],
            ['label' => 'Safety Stock', 'key' => 'ss', 'type' => 'number'], ['label' => 'Reorder Point', 'key' => 'rop', 'type' => 'number'], ['label' => 'Stok', 'key' => 'stock', 'type' => 'qty'],
            ['label' => 'Dalam Perjalanan', 'key' => 'on_order', 'type' => 'qty'], ['label' => 'Rekomendasi Pesan', 'key' => 'rec', 'type' => 'qty'], ['label' => 'Satuan', 'key' => 'unit'],
            ['label' => 'Estimasi Nilai', 'key' => 'value', 'type' => 'money'], ['label' => 'Hari Tercukupi', 'key' => 'cover', 'type' => 'number'], ['label' => 'Kelas Pergerakan', 'key' => 'class'],
            ['label' => 'Tren', 'key' => 'trend'], ['label' => 'Risiko Habis', 'key' => 'risk'], ['label' => 'Overstock', 'key' => 'over'],
        ], $rows, ['Diperbarui' => tgl($latest, true), 'Periode prediksi' => '30 hari ke depan']);
    }

    /** Rekomendasi terpilih → Purchase Request (draft). Pembelian tetap melalui persetujuan. */
    public function toPurchaseRequest(Request $request, PurchaseService $purchase)
    {
        $data = $request->validate(['items' => 'required|array|min:1', 'items.*.product_id' => 'required|exists:products,id', 'items.*.qty' => 'required|numeric|min:0',
            'items.*.ai_qty' => 'nullable|numeric|min:0', 'items.*.selected' => 'nullable|boolean']);
        $items = collect($data['items'])->filter(fn ($i) => ! empty($i['selected']) && (float) $i['qty'] > 0)
            ->map(fn ($i) => ['product_id' => $i['product_id'], 'qty' => $i['qty'], 'ai_recommended_qty' => $i['ai_qty'] ?? null])->values()->all();
        if (! $items) {
            return back()->with('error', 'Pilih minimal satu produk dengan jumlah lebih dari nol.');
        }
        $pr = $purchase->createRequest($items, $request->user(), 'Dibuat dari rekomendasi AI '.tgl(AiRecommendation::max('generated_at'), true), 'ai');

        return redirect()->route('purchasing.requests.show', $pr)->with('success', 'Purchase request dibuat dari rekomendasi AI. Periksa lalu ajukan ke manajer untuk disetujui.');
    }
}
