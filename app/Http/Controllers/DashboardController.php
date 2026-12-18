<?php

namespace App\Http\Controllers;

use App\Models\AiRecommendation;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\StockBatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $today = now()->toDateString();
        $ownOnly = ! $user->hasPermission('dashboard.finance') && ! $user->hasPermission('pos.history.all');
        $fin = app(\App\Services\FinanceCalculator::class)->summary($today, $today, $ownOnly ? $user->id : null);
        $yesterday = now()->subDay()->toDateString();
        $finY = app(\App\Services\FinanceCalculator::class)->summary($yesterday, $yesterday, $ownOnly ? $user->id : null);

        $stats = [
            'sales_today' => $fin['total_collected'],
            'sales_yesterday' => $finY['total_collected'],
            'transactions' => $fin['transactions'],
            'avg_ticket' => $fin['avg_ticket'],
            'gross_profit' => $fin['gross_profit'],
            'own_only' => $ownOnly,
            'active_products' => Product::active()->count(),
            'low_stock' => Product::active()->lowStock()->count(),
            'out_of_stock' => Product::active()->where('stock', '<=', 0)->count(),
            'inventory_value' => (float) Product::active()->where('stock', '>', 0)->selectRaw('SUM(stock * average_cost) v')->value('v'),
            'purchases_today' => (float) GoodsReceipt::whereDate('received_date', $today)->sum('total'),
            'near_expiry' => StockBatch::where('qty_remaining', '>', 0)->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', now()->addDays(30))->count(),
            'pending_po' => PurchaseOrder::where('status', 'pending_approval')->count(),
            'pending_pr' => PurchaseRequest::where('status', 'submitted')->count(),
        ];

        $from = now()->subDays(29)->startOfDay();
        $top = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', '!=', 'voided')->where('sales.created_at', '>=', $from)
            ->selectRaw('sale_items.product_id, sale_items.product_name, SUM(sale_items.qty - sale_items.returned_qty) qty, SUM(sale_items.line_total) revenue')
            ->groupBy('sale_items.product_id', 'sale_items.product_name')->orderByDesc('qty')->limit(8)->get();
        $soldIds = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', '!=', 'voided')->where('sales.created_at', '>=', $from)
            ->selectRaw('product_id, SUM(qty) q')->groupBy('product_id')->pluck('q', 'product_id');
        $slow = Product::active()->where('stock', '>', 0)->get(['id', 'name', 'stock', 'unit_id'])
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'stock' => (float) $p->stock, 'sold' => (float) ($soldIds[$p->id] ?? 0)])
            ->sortBy('sold')->take(8)->values();

        $aiLatest = AiRecommendation::max('generated_at');
        $aiSummary = $aiLatest ? [
            'generated_at' => $aiLatest,
            'stockout' => AiRecommendation::where('generated_at', $aiLatest)->where('stockout_risk', true)->count(),
            'overstock' => AiRecommendation::where('generated_at', $aiLatest)->where('overstock', true)->count(),
            'to_order' => AiRecommendation::where('generated_at', $aiLatest)->where('recommended_qty', '>', 0)->count(),
            'order_value' => (float) AiRecommendation::where('ai_recommendations.generated_at', $aiLatest)->join('products', 'products.id', '=', 'ai_recommendations.product_id')
                ->selectRaw('SUM(ai_recommendations.recommended_qty * products.purchase_price) v')->value('v'),
        ] : null;
        $recommendations = $aiLatest ? AiRecommendation::with('product.unit')->where('generated_at', $aiLatest)
            ->where('recommended_qty', '>', 0)->orderByDesc('stockout_risk')->orderBy('days_of_cover')->limit(8)->get() : collect();

        return view('dashboard.index', compact('stats', 'top', 'slow', 'aiSummary', 'recommendations'));
    }

    /** Data grafik dashboard (JSON). */
    public function charts()
    {
        $daily = DB::table('sales')->where('status', '!=', 'voided')->where('created_at', '>=', now()->subDays(29)->startOfDay())
            ->selectRaw('DATE(created_at) d, SUM(total) total, COUNT(*) trx')->groupBy('d')->orderBy('d')->get()->keyBy('d');
        $days = collect(range(29, 0))->map(fn ($i) => now()->subDays($i)->toDateString());

        $monthly = DB::table('sales')->where('status', '!=', 'voided')->where('created_at', '>=', now()->subMonths(11)->startOfMonth())
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') m, SUM(total) total, SUM(cost_total) cost")->groupBy('m')->orderBy('m')->get()->keyBy('m');
        $months = collect(range(11, 0))->map(fn ($i) => now()->subMonths($i)->format('Y-m'));

        $moves = DB::table('stock_movements')->where('created_at', '>=', now()->subDays(13)->startOfDay())
            ->selectRaw('DATE(created_at) d, SUM(CASE WHEN qty > 0 THEN qty ELSE 0 END) qin, SUM(CASE WHEN qty < 0 THEN -qty ELSE 0 END) qout')
            ->groupBy('d')->get()->keyBy('d');
        $mdays = collect(range(13, 0))->map(fn ($i) => now()->subDays($i)->toDateString());

        return response()->json([
            'daily' => ['labels' => $days->map(fn ($d) => \Carbon\Carbon::parse($d)->format('d/m')), 'total' => $days->map(fn ($d) => (float) ($daily[$d]->total ?? 0)), 'trx' => $days->map(fn ($d) => (int) ($daily[$d]->trx ?? 0))],
            'monthly' => ['labels' => $months->map(fn ($m) => \Carbon\Carbon::parse($m.'-01')->translatedFormat('M y')), 'total' => $months->map(fn ($m) => (float) ($monthly[$m]->total ?? 0)), 'cost' => $months->map(fn ($m) => (float) ($monthly[$m]->cost ?? 0))],
            'movement' => ['labels' => $mdays->map(fn ($d) => \Carbon\Carbon::parse($d)->format('d/m')), 'in' => $mdays->map(fn ($d) => (float) ($moves[$d]->qin ?? 0)), 'out' => $mdays->map(fn ($d) => (float) ($moves[$d]->qout ?? 0))],
        ]);
    }

    /** Notifikasi: stok kritis, kedaluwarsa, persetujuan tertunda. */
    public function notifications(Request $request)
    {
        $u = $request->user();
        $items = [];
        if ($u->hasPermission('inventory.view', 'products.view', 'purchase.order')) {
            $out = Product::active()->where('stock', '<=', 0)->count();
            $low = Product::active()->lowStock()->count();
            if ($out) {
                $items[] = ['icon' => 'x-octagon', 'color' => 'danger', 'text' => "{$out} produk stok habis", 'url' => route('inventory.stock', ['status' => 'out'])];
            }
            if ($low) {
                $items[] = ['icon' => 'exclamation-triangle', 'color' => 'warning', 'text' => "{$low} produk stok hampir habis (≤ stok minimum)", 'url' => route('inventory.stock', ['status' => 'low'])];
            }
            $exp = StockBatch::where('qty_remaining', '>', 0)->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', now()->addDays(30))->count();
            if ($exp) {
                $items[] = ['icon' => 'calendar-x', 'color' => 'danger', 'text' => "{$exp} batch kedaluwarsa / akan kedaluwarsa ≤ 30 hari", 'url' => route('inventory.batches', ['expiry' => 30])];
            }
        }
        if ($u->hasPermission('purchase.approve')) {
            $po = PurchaseOrder::where('status', 'pending_approval')->count();
            $pr = PurchaseRequest::where('status', 'submitted')->count();
            if ($po) {
                $items[] = ['icon' => 'file-earmark-check', 'color' => 'primary', 'text' => "{$po} PO menunggu persetujuan Anda", 'url' => route('purchasing.orders.index', ['status' => 'pending_approval'])];
            }
            if ($pr) {
                $items[] = ['icon' => 'clipboard-check', 'color' => 'primary', 'text' => "{$pr} purchase request menunggu persetujuan", 'url' => route('purchasing.requests.index', ['status' => 'submitted'])];
            }
        }
        if ($u->hasPermission('purchase.receive')) {
            $incoming = PurchaseOrder::whereIn('status', ['approved', 'partially_received'])->count();
            if ($incoming) {
                $items[] = ['icon' => 'truck', 'color' => 'info', 'text' => "{$incoming} PO siap/sedang diterima", 'url' => route('purchasing.orders.index', ['status' => 'approved'])];
            }
        }

        return response()->json(['count' => count($items), 'items' => $items]);
    }
}
