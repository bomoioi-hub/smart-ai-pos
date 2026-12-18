<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Illuminate\Http\Request;

class PurchaseOrderController extends Controller
{
    public function __construct(protected PurchaseService $purchase)
    {
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->hasPermission('purchase.order', 'purchase.approve', 'purchase.receive'), 403);
        $orders = PurchaseOrder::with('supplier', 'creator')->withCount('items')
            ->when($request->status, fn ($q, $v) => $v === 'approved' ? $q->whereIn('status', ['approved', 'partially_received']) : $q->where('status', $v))
            ->when($request->supplier, fn ($q, $v) => $q->where('supplier_id', $v))
            ->when($request->q, fn ($q, $v) => $q->where('po_no', 'like', "%$v%"))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return view('purchasing.orders.index', ['orders' => $orders, 'suppliers' => Supplier::orderBy('name')->get(['id', 'name'])]);
    }

    public function create(Request $request)
    {
        return view('purchasing.orders.create', ['suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(), 'locations' => Location::where('is_active', true)->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id', 'location_id' => 'required|exists:locations,id', 'order_date' => 'required|date',
            'expected_date' => 'nullable|date|after_or_equal:order_date', 'notes' => 'nullable|string|max:500', 'discount' => 'nullable|numeric|min:0', 'tax' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1', 'items.*.product_id' => 'required|exists:products,id', 'items.*.qty' => 'required|numeric|min:0.001', 'items.*.unit_cost' => 'required|numeric|min:0',
            'submit' => 'nullable|boolean',
        ]);
        $po = $this->purchase->createOrder((int) $data['supplier_id'], $data['items'], $request->user(), (int) $data['location_id'], $data['order_date'],
            $data['expected_date'] ?? null, $data['notes'] ?? null, null, (float) ($data['discount'] ?? 0), (float) ($data['tax'] ?? 0));
        if ($request->boolean('submit')) {
            $this->purchase->submitOrder($po);
        }

        return redirect()->route('purchasing.orders.show', $po)->with('success', 'Purchase order dibuat'.($request->boolean('submit') ? ' dan diajukan ke manajer.' : ' sebagai draft.'));
    }

    public function show(Request $request, PurchaseOrder $order)
    {
        abort_unless($request->user()->hasPermission('purchase.order', 'purchase.approve', 'purchase.receive', 'purchase.invoice'), 403);

        return view('purchasing.orders.show', ['po' => $order->load('items.product.unit', 'supplier', 'location', 'creator', 'approver', 'receipts.items', 'invoices', 'request')]);
    }

    public function print(PurchaseOrder $order)
    {
        return view('purchasing.orders.print', ['po' => $order->load('items.product.unit', 'supplier', 'location', 'creator', 'approver')]);
    }

    public function submit(PurchaseOrder $order)
    {
        $this->purchase->submitOrder($order);

        return back()->with('success', 'PO diajukan untuk persetujuan manajer.');
    }

    public function decide(Request $request, PurchaseOrder $order)
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'required_if:decision,reject|nullable|string|max:255']);
        $this->purchase->decideOrder($order, $data['decision'] === 'approve', $request->user(), $data['reason'] ?? null);

        return back()->with('success', $data['decision'] === 'approve' ? 'PO disetujui dan siap dikirim ke supplier.' : 'PO ditolak.');
    }

    public function cancel(Request $request, PurchaseOrder $order)
    {
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $this->purchase->cancelOrder($order, $data['reason']);

        return back()->with('success', 'PO dibatalkan.');
    }
}
