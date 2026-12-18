<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\PurchaseRequest;
use App\Services\PurchaseService;
use Illuminate\Http\Request;

class PurchaseRequestController extends Controller
{
    public function __construct(protected PurchaseService $purchase)
    {
    }

    public function index(Request $request)
    {
        return view('purchasing.requests.index', ['requests' => PurchaseRequest::with('requester', 'approver')->withCount('items')
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))->orderByDesc('id')->paginate(25)->withQueryString()]);
    }

    public function create()
    {
        return view('purchasing.requests.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['notes' => 'nullable|string|max:500', 'items' => 'required|array|min:1', 'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty' => 'required|numeric|min:0.001', 'items.*.notes' => 'nullable|string|max:255', 'submit' => 'nullable|boolean']);
        $pr = $this->purchase->createRequest($data['items'], $request->user(), $data['notes'] ?? null);
        if ($request->boolean('submit')) {
            $this->purchase->submitRequest($pr);
        }

        return redirect()->route('purchasing.requests.show', $pr)->with('success', 'Purchase request dibuat.');
    }

    public function show(PurchaseRequest $purchaseRequest)
    {
        return view('purchasing.requests.show', ['pr' => $purchaseRequest->load('items.product.unit', 'items.supplier', 'requester', 'approver', 'purchaseOrders'),
            'locations' => Location::where('is_active', true)->get()]);
    }

    public function submit(PurchaseRequest $purchaseRequest)
    {
        $this->purchase->submitRequest($purchaseRequest);

        return back()->with('success', 'Purchase request diajukan ke manajer.');
    }

    public function decide(Request $request, PurchaseRequest $purchaseRequest)
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'required_if:decision,reject|nullable|string|max:255']);
        $this->purchase->decideRequest($purchaseRequest, $data['decision'] === 'approve', $request->user(), $data['reason'] ?? null);

        return back()->with('success', $data['decision'] === 'approve' ? 'Purchase request disetujui.' : 'Purchase request ditolak.');
    }

    public function convert(Request $request, PurchaseRequest $purchaseRequest)
    {
        $data = $request->validate(['location_id' => 'required|exists:locations,id']);
        $orders = $this->purchase->convertRequest($purchaseRequest, $request->user(), (int) $data['location_id']);

        return redirect()->route('purchasing.orders.index')->with('success', count($orders).' PO draft dibuat (dipisah per supplier). Periksa harga lalu ajukan persetujuan.');
    }
}
