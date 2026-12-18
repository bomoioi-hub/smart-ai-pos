<?php

namespace App\Http\Controllers;

use App\Exceptions\BusinessException;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Services\AuditLogger;
use App\Services\DocumentNumber;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Stok masuk / keluar di luar pembelian & penjualan:
 *  stock_in  : barang masuk lain-lain (hadiah supplier, konsinyasi, koreksi)
 *  stock_out : pemakaian internal, sampel
 *  adjustment: koreksi +/- dengan alasan
 *  damaged   : barang rusak (keluar)
 *  expired   : barang kedaluwarsa (keluar, bisa pilih batch)
 */
class AdjustmentController extends Controller
{
    public const TYPES = ['stock_in' => 'Stok Masuk', 'stock_out' => 'Stok Keluar', 'adjustment' => 'Penyesuaian (+/−)', 'damaged' => 'Barang Rusak', 'expired' => 'Barang Kedaluwarsa'];

    public function index(Request $request)
    {
        $adjustments = StockAdjustment::with(['location', 'user'])->withCount('items')
            ->when($request->type, fn ($q, $v) => $q->where('type', $v))->orderByDesc('id')->paginate(25)->withQueryString();

        return view('inventory.adjustments.index', ['adjustments' => $adjustments, 'types' => self::TYPES]);
    }

    public function create(Request $request)
    {
        return view('inventory.adjustments.create', ['types' => self::TYPES, 'type' => $request->get('type', 'stock_in'),
            'locations' => Location::where('is_active', true)->get(), 'batchId' => $request->batch]);
    }

    public function store(Request $request, InventoryService $inventory)
    {
        $data = $request->validate([
            'type' => 'required|in:'.implode(',', array_keys(self::TYPES)), 'location_id' => 'required|exists:locations,id', 'reason' => 'required|string|max:255',
            'items' => 'required|array|min:1', 'items.*.product_id' => 'required|exists:products,id', 'items.*.qty' => 'required|numeric|not_in:0',
            'items.*.batch_id' => 'nullable|exists:stock_batches,id', 'items.*.batch_no' => 'nullable|string|max:60', 'items.*.expiry_date' => 'nullable|date',
            'items.*.unit_cost' => 'nullable|numeric|min:0', 'items.*.notes' => 'nullable|string|max:255',
        ], [], ['items' => 'daftar barang']);

        $adj = DB::transaction(function () use ($data, $request, $inventory) {
            $adj = StockAdjustment::create(['adjustment_no' => DocumentNumber::next('ADJ'), 'location_id' => $data['location_id'], 'type' => $data['type'],
                'reason' => $data['reason'], 'user_id' => $request->user()->id]);
            foreach (collect($data['items'])->sortBy('product_id') as $row) {
                $qty = (float) $row['qty'];
                $direction = match ($data['type']) { 'stock_in' => 1, 'stock_out', 'damaged', 'expired' => -1, default => $qty > 0 ? 1 : -1 };
                $qty = abs($qty);
                $product = Product::findOrFail($row['product_id']);
                $opt = ['reference_type' => 'stock_adjustment', 'reference_id' => $adj->id, 'reference_no' => $adj->adjustment_no,
                    'notes' => trim($data['reason'].' '.($row['notes'] ?? '')), 'user_id' => $request->user()->id];
                $mvType = match ($data['type']) { 'damaged' => 'damaged', 'expired' => 'expired', default => $direction > 0 ? 'adjustment_in' : 'adjustment_out' };
                $batchId = null;
                $cost = (float) ($row['unit_cost'] ?? $product->average_cost);
                if ($direction > 0) {
                    if ($product->track_expiry && empty($row['expiry_date'])) {
                        throw new BusinessException("Tanggal kedaluwarsa wajib untuk {$product->name}.");
                    }
                    $m = $inventory->receive($product->id, (int) $data['location_id'], $qty, $mvType, $opt + ['unit_cost' => $cost, 'batch_no' => $row['batch_no'] ?? null, 'expiry_date' => $row['expiry_date'] ?? null]);
                    $batchId = $m->stock_batch_id;
                } else {
                    $res = $inventory->issue($product->id, (int) $data['location_id'], $qty, $mvType, $opt + ['batch_id' => $row['batch_id'] ?? null]);
                    $batchId = $row['batch_id'] ?? ($res['movements'][0]->stock_batch_id ?? null);
                    $cost = $res['unit_cost'];
                }
                $adj->items()->create(['product_id' => $product->id, 'stock_batch_id' => $batchId, 'qty' => $direction * $qty, 'unit_cost' => $cost,
                    'batch_no' => $row['batch_no'] ?? null, 'expiry_date' => $row['expiry_date'] ?? null, 'notes' => $row['notes'] ?? null]);
            }
            AuditLogger::log('stock_'.$data['type'], 'stock', self::TYPES[$data['type']]." {$adj->adjustment_no}: ".count($data['items'])." barang — {$data['reason']}", $adj);

            return $adj;
        });

        return redirect()->route('inventory.adjustments.show', $adj)->with('success', 'Perubahan stok tersimpan.');
    }

    public function show(StockAdjustment $adjustment)
    {
        return view('inventory.adjustments.show', ['adj' => $adjustment->load('items.product.unit', 'location', 'user'), 'types' => self::TYPES]);
    }
}
