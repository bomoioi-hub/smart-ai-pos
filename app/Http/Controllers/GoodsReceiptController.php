<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Services\PurchaseService;
use Illuminate\Http\Request;

class GoodsReceiptController extends Controller
{
    public function index(Request $request)
    {
        return view('purchasing.receipts.index', [
            'receipts' => GoodsReceipt::with('supplier', 'order', 'receiver')->withCount('items')
                ->when($request->q, fn ($q, $v) => $q->where('receipt_no', 'like', "%$v%"))->orderByDesc('id')->paginate(25)->withQueryString(),
            'pending' => PurchaseOrder::with('supplier')->whereIn('status', ['approved', 'partially_received'])->orderBy('expected_date')->get(),
        ]);
    }

    public function create(PurchaseOrder $order)
    {
        abort_unless(in_array($order->status, ['approved', 'partially_received'], true), 422, 'PO belum disetujui atau sudah diterima penuh.');

        return view('purchasing.receipts.create', ['po' => $order->load('items.product.unit', 'supplier'), 'locations' => Location::where('is_active', true)->get()]);
    }

    public function store(Request $request, PurchaseOrder $order, PurchaseService $purchase)
    {
        $data = $request->validate([
            'location_id' => 'required|exists:locations,id', 'received_date' => 'required|date|before_or_equal:today', 'delivery_no' => 'nullable|string|max:60',
            'supplier_invoice_no' => 'nullable|string|max:60', 'notes' => 'nullable|string|max:500',
            'items' => 'required|array', 'items.*.purchase_order_item_id' => 'required|integer', 'items.*.qty_received' => 'nullable|numeric|min:0',
            'items.*.qty_rejected' => 'nullable|numeric|min:0', 'items.*.unit_cost' => 'nullable|numeric|min:0', 'items.*.batch_no' => 'nullable|string|max:60',
            'items.*.expiry_date' => 'nullable|date|after:received_date', 'items.*.notes' => 'nullable|string|max:255',
        ], ['items.*.expiry_date.after' => 'Tanggal kedaluwarsa harus setelah tanggal terima.']);
        $receipt = $purchase->receive($order, $data['items'], $request->user(), [
            'location_id' => $data['location_id'], 'received_date' => $data['received_date'], 'delivery_no' => $data['delivery_no'] ?? null,
            'supplier_invoice_no' => $data['supplier_invoice_no'] ?? null, 'notes' => $data['notes'] ?? null,
        ]);

        return redirect()->route('purchasing.receipts.show', $receipt)->with('success', 'Barang diterima, stok & HPP diperbarui, invoice supplier dibuat.');
    }

    public function show(GoodsReceipt $receipt)
    {
        return view('purchasing.receipts.show', ['receipt' => $receipt->load('items.product.unit', 'items.orderItem', 'order', 'supplier', 'location', 'receiver', 'invoice')]);
    }
}
