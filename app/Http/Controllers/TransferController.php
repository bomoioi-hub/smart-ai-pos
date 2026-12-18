<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\StockTransfer;
use App\Services\AuditLogger;
use App\Services\DocumentNumber;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransferController extends Controller
{
    public function index()
    {
        return view('inventory.transfers.index', ['transfers' => StockTransfer::with('fromLocation', 'toLocation', 'user')->withCount('items')->orderByDesc('id')->paginate(25)]);
    }

    public function create()
    {
        return view('inventory.transfers.create', ['locations' => Location::where('is_active', true)->get()]);
    }

    public function store(Request $request, InventoryService $inventory)
    {
        $data = $request->validate([
            'from_location_id' => 'required|exists:locations,id', 'to_location_id' => 'required|exists:locations,id|different:from_location_id',
            'notes' => 'nullable|string|max:255', 'items' => 'required|array|min:1', 'items.*.product_id' => 'required|exists:products,id', 'items.*.qty' => 'required|numeric|min:0.001',
        ], ['to_location_id.different' => 'Lokasi tujuan harus berbeda dari lokasi asal.']);
        $tr = DB::transaction(function () use ($data, $request, $inventory) {
            $tr = StockTransfer::create(['transfer_no' => DocumentNumber::next('TRF'), 'from_location_id' => $data['from_location_id'], 'to_location_id' => $data['to_location_id'],
                'notes' => $data['notes'] ?? null, 'user_id' => $request->user()->id]);
            foreach (collect($data['items'])->sortBy('product_id') as $row) {
                $inventory->transfer((int) $row['product_id'], (int) $data['from_location_id'], (int) $data['to_location_id'], (float) $row['qty'], [
                    'reference_type' => 'stock_transfer', 'reference_id' => $tr->id, 'reference_no' => $tr->transfer_no, 'user_id' => $request->user()->id, 'notes' => $data['notes'] ?? null,
                ]);
                $tr->items()->create(['product_id' => $row['product_id'], 'qty' => $row['qty']]);
            }

            return $tr;
        });
        AuditLogger::log('transfer', 'stock', "Transfer stok {$tr->transfer_no}: {$tr->fromLocation->name} → {$tr->toLocation->name}", $tr);

        return redirect()->route('inventory.transfers.show', $tr)->with('success', 'Transfer stok berhasil.');
    }

    public function show(StockTransfer $transfer)
    {
        return view('inventory.transfers.show', ['transfer' => $transfer->load('items.product.unit', 'fromLocation', 'toLocation', 'user')]);
    }
}
