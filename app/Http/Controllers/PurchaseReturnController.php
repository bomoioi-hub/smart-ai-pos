<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Illuminate\Http\Request;

class PurchaseReturnController extends Controller
{
    public function index()
    {
        return view('purchasing.returns.index', ['returns' => PurchaseReturn::with('supplier', 'user', 'location')->withCount('items')->orderByDesc('id')->paginate(25)]);
    }

    public function create()
    {
        return view('purchasing.returns.create', ['suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(), 'locations' => Location::where('is_active', true)->get(),
            'invoices' => PurchaseInvoice::whereIn('status', ['unpaid', 'partial'])->get(['id', 'invoice_no', 'supplier_id', 'total', 'paid_amount', 'return_credit'])]);
    }

    public function store(Request $request, PurchaseService $purchase)
    {
        $data = $request->validate(['supplier_id' => 'required|exists:suppliers,id', 'location_id' => 'required|exists:locations,id', 'purchase_invoice_id' => 'nullable|exists:purchase_invoices,id',
            'reason' => 'required|string|max:255', 'items' => 'required|array|min:1', 'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty' => 'required|numeric|min:0.001', 'items.*.unit_cost' => 'required|numeric|min:0']);
        if (! empty($data['purchase_invoice_id'])) {
            abort_unless(PurchaseInvoice::where('id', $data['purchase_invoice_id'])->where('supplier_id', $data['supplier_id'])->exists(), 422, 'Invoice bukan milik supplier tersebut.');
        }
        $ret = $purchase->returnToSupplier((int) $data['supplier_id'], (int) $data['location_id'], $data['items'], $data['reason'], $request->user(), $data['purchase_invoice_id'] ?? null);

        return redirect()->route('purchasing.returns.show', $ret)->with('success', 'Retur supplier tersimpan dan stok dikurangi.');
    }

    public function show(PurchaseReturn $return)
    {
        return view('purchasing.returns.show', ['ret' => $return->load('items.product.unit', 'supplier', 'location', 'user', 'invoice')]);
    }
}
