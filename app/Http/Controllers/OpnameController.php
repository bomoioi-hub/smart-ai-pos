<?php

namespace App\Http\Controllers;

use App\Exceptions\BusinessException;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockOpname;
use App\Services\AuditLogger;
use App\Services\DocumentNumber;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Stock opname: buat lembar hitung (snapshot stok sistem), isi stok fisik,
 * lalu selesaikan → selisih dibukukan sebagai pergerakan "opname".
 * Stok sistem dibaca ulang saat penyelesaian agar penjualan selama proses hitung tidak mengacaukan selisih.
 */
class OpnameController extends Controller
{
    public function index()
    {
        return view('inventory.opnames.index', [
            'opnames' => StockOpname::with('location', 'user')->withCount('items')->orderByDesc('id')->paginate(20),
            'locations' => Location::where('is_active', true)->get(), 'categories' => Category::whereNull('parent_id')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['location_id' => 'required|exists:locations,id', 'category_id' => 'nullable|exists:categories,id', 'notes' => 'nullable|string|max:500']);
        if (StockOpname::where('location_id', $data['location_id'])->where('status', 'draft')->exists()) {
            throw new BusinessException('Masih ada opname draft di lokasi ini. Selesaikan atau batalkan terlebih dahulu.');
        }
        $opname = DB::transaction(function () use ($data, $request) {
            $op = StockOpname::create(['opname_no' => DocumentNumber::next('OPN'), 'location_id' => $data['location_id'], 'status' => 'draft',
                'notes' => $data['notes'] ?? null, 'user_id' => $request->user()->id,
                'snapshot_movement_id' => (int) DB::table('stock_movements')->max('id')]);
            $products = Product::active()->when($data['category_id'] ?? null, fn ($q, $c) => $q->where(fn ($w) => $w->where('category_id', $c)->orWhere('subcategory_id', $c)))->orderBy('name')->get();
            $stocks = ProductStock::where('location_id', $data['location_id'])->pluck('qty', 'product_id');
            foreach ($products as $p) {
                $op->items()->create(['product_id' => $p->id, 'system_qty' => (float) ($stocks[$p->id] ?? 0)]);
            }

            return $op;
        });
        AuditLogger::log('create', 'stock', "Membuat lembar stock opname {$opname->opname_no}", $opname);

        return redirect()->route('inventory.opnames.show', $opname)->with('success', 'Lembar opname dibuat. Isi jumlah fisik per produk.');
    }

    public function show(Request $request, StockOpname $opname)
    {
        $items = $opname->items()->with('product.unit', 'product.category')->join('products', 'products.id', '=', 'stock_opname_items.product_id')
            ->when($request->q, fn ($q, $v) => $q->where(fn ($w) => $w->where('products.name', 'like', "%$v%")->orWhere('products.barcode', $v)->orWhere('products.code', $v)))
            ->when($request->filter === 'diff', fn ($q) => $q->whereNotNull('physical_qty')->whereColumn('physical_qty', '!=', 'system_qty'))
            ->when($request->filter === 'empty', fn ($q) => $q->whereNull('physical_qty'))
            ->orderBy('products.storage_location')->orderBy('products.name')->select('stock_opname_items.*')->paginate(50)->withQueryString();
        $progress = ['total' => $opname->items()->count(), 'filled' => $opname->items()->whereNotNull('physical_qty')->count(),
            'diff' => $opname->items()->whereNotNull('physical_qty')->whereColumn('physical_qty', '!=', 'system_qty')->count()];

        return view('inventory.opnames.show', compact('opname', 'items', 'progress'));
    }

    /** Simpan hasil hitung (bisa bertahap, dari beberapa petugas). */
    public function update(Request $request, StockOpname $opname)
    {
        abort_unless($opname->status === 'draft', 422, 'Opname sudah selesai/dibatalkan.');
        $data = $request->validate(['counts' => 'required|array', 'counts.*.physical_qty' => 'nullable|numeric|min:0', 'counts.*.notes' => 'nullable|string|max:255']);
        foreach ($data['counts'] as $itemId => $row) {
            $item = $opname->items()->whereKey($itemId)->first();
            if (! $item) {
                continue;
            }
            $phys = $row['physical_qty'] === null || $row['physical_qty'] === '' ? null : (float) $row['physical_qty'];
            $item->update(['physical_qty' => $phys, 'difference' => $phys === null ? null : $phys - (float) $item->system_qty, 'notes' => $row['notes'] ?? $item->notes]);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Tersimpan']);
        }

        return back()->with('success', 'Hasil hitung disimpan.');
    }

    public function complete(Request $request, StockOpname $opname, InventoryService $inventory)
    {
        abort_unless($opname->status === 'draft', 422);
        $count = 0;
        DB::transaction(function () use ($opname, $inventory, $request, &$count) {
            $opname = StockOpname::whereKey($opname->id)->lockForUpdate()->first();
            foreach ($opname->items()->whereNotNull('physical_qty')->orderBy('product_id')->get() as $item) {
                // Selisih dihitung terhadap stok sistem SAAT INI (bukan snapshot), dikoreksi oleh penjualan selama hitung.
                $movedSince = (float) DB::table('stock_movements')->where('product_id', $item->product_id)->where('location_id', $opname->location_id)
                    ->where('id', '>', $opname->snapshot_movement_id)->where('type', '!=', 'opname')->sum('qty');
                $target = (float) $item->physical_qty + $movedSince;
                $diff = $inventory->setPhysical($item->product_id, $opname->location_id, $target, [
                    'reference_type' => 'stock_opname', 'reference_id' => $opname->id, 'reference_no' => $opname->opname_no,
                    'notes' => 'Stock opname'.($item->notes ? ': '.$item->notes : ''), 'user_id' => $request->user()->id,
                ]);
                $item->update(['difference' => (float) $item->physical_qty - (float) $item->system_qty]);
                if (abs((float) $diff) > 0.0005) {
                    $count++;
                }
            }
            $opname->update(['status' => 'completed', 'completed_by' => $request->user()->id, 'completed_at' => now()]);
        });
        AuditLogger::log('complete', 'stock', "Menyelesaikan stock opname {$opname->opname_no}: {$count} produk disesuaikan", $opname);

        return redirect()->route('inventory.opnames.show', $opname)->with('success', "Opname selesai. {$count} produk disesuaikan stoknya.");
    }

    public function cancel(StockOpname $opname)
    {
        abort_unless($opname->status === 'draft', 422);
        $opname->update(['status' => 'cancelled']);

        return redirect()->route('inventory.opnames.index')->with('success', 'Opname dibatalkan.');
    }

    public function print(StockOpname $opname)
    {
        $items = $opname->items()->with('product.unit')->join('products', 'products.id', '=', 'stock_opname_items.product_id')
            ->orderBy('products.storage_location')->orderBy('products.name')->select('stock_opname_items.*')->get();

        return view('inventory.opnames.print', compact('opname', 'items'));
    }
}
