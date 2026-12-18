<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Services\ExcelExporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    public function index(Request $request)
    {
        $locations = Location::where('is_active', true)->orderBy('id')->get();
        $products = Product::with(['unit', 'category', 'stocks'])->active()->search($request->q)
            ->when($request->category, fn ($q, $c) => $q->where(fn ($w) => $w->where('category_id', $c)->orWhere('subcategory_id', $c)))
            ->when($request->status === 'low', fn ($q) => $q->lowStock())
            ->when($request->status === 'out', fn ($q) => $q->where('stock', '<=', 0))
            ->when($request->status === 'over', fn ($q) => $q->where('max_stock', '>', 0)->whereColumn('stock', '>', 'max_stock'))
            ->orderBy('name')->paginate(30)->withQueryString();
        $value = (float) Product::active()->where('stock', '>', 0)->selectRaw('SUM(stock * average_cost) v')->value('v');

        return view('inventory.stock', ['products' => $products, 'locations' => $locations, 'value' => $value,
            'categories' => Category::whereNull('parent_id')->orderBy('name')->get()]);
    }

    /** Kartu stok: seluruh mutasi satu produk dengan saldo berjalan. */
    public function card(Request $request, Product $product, ExcelExporter $excel)
    {
        $from = $request->from ?: now()->subDays(30)->toDateString();
        $to = $request->to ?: now()->toDateString();
        $loc = $request->location;
        $q = StockMovement::with(['user', 'location', 'batch'])->where('product_id', $product->id)
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->when($loc, fn ($w) => $w->where('location_id', $loc));
        $opening = (float) StockMovement::where('product_id', $product->id)->where('created_at', '<', $from.' 00:00:00')
            ->when($loc, fn ($w) => $w->where('location_id', $loc))->sum('qty');

        if ($request->export === 'xlsx') {
            $run = $opening;
            $rows = $q->orderBy('created_at')->orderBy('id')->get()->map(function ($m) use (&$run) {
                $run += (float) $m->qty;

                return ['time' => $m->created_at->format('d/m/Y H:i'), 'type' => movement_type_label($m->type), 'ref' => $m->reference_no, 'loc' => $m->location->name,
                    'batch' => $m->batch?->batch_no, 'in' => $m->qty > 0 ? $m->qty : null, 'out' => $m->qty < 0 ? -$m->qty : null, 'balance' => $run, 'user' => $m->user->name ?? 'sistem', 'notes' => $m->notes];
            });

            return $excel->download("kartu-stok-{$product->code}.xlsx", "Kartu Stok {$product->name}", [
                ['label' => 'Waktu', 'key' => 'time'], ['label' => 'Jenis', 'key' => 'type'], ['label' => 'Referensi', 'key' => 'ref'], ['label' => 'Lokasi', 'key' => 'loc'],
                ['label' => 'Batch', 'key' => 'batch'], ['label' => 'Masuk', 'key' => 'in', 'type' => 'qty'], ['label' => 'Keluar', 'key' => 'out', 'type' => 'qty'],
                ['label' => 'Saldo', 'key' => 'balance', 'type' => 'qty'], ['label' => 'Pengguna', 'key' => 'user'], ['label' => 'Catatan', 'key' => 'notes'],
            ], $rows, ['Periode' => tgl($from).' s.d. '.tgl($to), 'Saldo awal' => qty($opening)]);
        }

        $movements = $q->orderBy('created_at')->orderBy('id')->paginate(100)->withQueryString();
        $priorOnPage = $movements->currentPage() > 1
            ? (float) (clone $q)->orderBy('created_at')->orderBy('id')->limit(($movements->currentPage() - 1) * 100)->get(['qty'])->sum('qty') : 0;
        $summary = (clone $q)->reorder()->selectRaw('type, SUM(qty) total')->groupBy('type')->pluck('total', 'type');

        return view('inventory.card', ['product' => $product->load('unit'), 'movements' => $movements, 'opening' => $opening, 'runStart' => $opening + $priorOnPage,
            'from' => $from, 'to' => $to, 'summary' => $summary, 'locations' => Location::all()]);
    }

    public function movements(Request $request)
    {
        $movements = StockMovement::with(['product.unit', 'user', 'location'])
            ->when($request->type, fn ($q, $v) => $q->where('type', $v))
            ->when($request->location, fn ($q, $v) => $q->where('location_id', $v))
            ->when($request->q, fn ($q, $v) => $q->where(fn ($w) => $w->where('reference_no', 'like', "%$v%")->orWhereHas('product', fn ($p) => $p->search($v))))
            ->where('created_at', '>=', ($request->from ?: now()->subDays(7)->toDateString()).' 00:00:00')
            ->where('created_at', '<=', ($request->to ?: now()->toDateString()).' 23:59:59')
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return view('inventory.movements', ['movements' => $movements, 'locations' => Location::all()]);
    }

    public function batches(Request $request)
    {
        $days = $request->filled('expiry') ? (int) $request->expiry : null;
        $batches = StockBatch::with(['product.unit', 'location'])->where('qty_remaining', '>', 0)
            ->when($request->q, fn ($q, $v) => $q->where(fn ($w) => $w->whereHas('product', fn ($p) => $p->search($v))->orWhere('batch_no', 'like', "%$v%")))
            ->when($request->location, fn ($q, $v) => $q->where('location_id', $v))
            ->when($days !== null, fn ($q) => $q->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', now()->addDays($days)))
            ->when($request->expired, fn ($q) => $q->whereDate('expiry_date', '<', now()))
            ->orderByRaw('expiry_date IS NULL, expiry_date')->paginate(50)->withQueryString();
        $stats = [
            'expired' => StockBatch::where('qty_remaining', '>', 0)->whereDate('expiry_date', '<', now())->count(),
            'expired_value' => (float) StockBatch::where('qty_remaining', '>', 0)->whereDate('expiry_date', '<', now())->sum(DB::raw('qty_remaining * unit_cost')),
            'd30' => StockBatch::where('qty_remaining', '>', 0)->whereDate('expiry_date', '>=', now())->whereDate('expiry_date', '<=', now()->addDays(30))->count(),
        ];

        return view('inventory.batches', ['batches' => $batches, 'locations' => Location::all(), 'stats' => $stats]);
    }

    /** Cari produk + stok per lokasi (untuk form penyesuaian/opname/transfer/retur). */
    public function lookup(Request $request)
    {
        abort_unless($request->user()->hasPermission('inventory.view', 'inventory.adjust', 'purchase.order', 'purchase.return', 'purchase.request'), 403);
        $loc = (int) $request->location;

        return Product::active()->search($request->q)->with('unit')->orderBy('name')->limit(15)->get()->map(fn ($p) => [
            'id' => $p->id, 'name' => $p->name, 'code' => $p->code, 'barcode' => $p->barcode, 'unit' => $p->unit->symbol, 'decimal' => $p->unit->allow_decimal,
            'stock' => (float) $p->stock, 'stock_at' => $loc ? (float) DB::table('product_stocks')->where('product_id', $p->id)->where('location_id', $loc)->value('qty') : null,
            'cost' => (float) $p->average_cost, 'purchase_price' => (float) $p->purchase_price, 'track_expiry' => $p->track_expiry, 'supplier_id' => $p->supplier_id,
            'batches' => $loc ? StockBatch::where('product_id', $p->id)->where('location_id', $loc)->where('qty_remaining', '>', 0)->orderByRaw('expiry_date IS NULL, expiry_date')
                ->get(['id', 'batch_no', 'expiry_date', 'qty_remaining'])->map(fn ($b) => ['id' => $b->id, 'label' => $b->batch_no.($b->expiry_date ? ' · exp '.$b->expiry_date->format('d/m/Y') : '').' · sisa '.qty($b->qty_remaining)]) : [],
        ]);
    }
}
