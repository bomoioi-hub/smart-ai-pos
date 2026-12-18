<?php

namespace App\Http\Controllers;

use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Illuminate\Http\Request;

class PurchaseInvoiceController extends Controller
{
    public function index(Request $request)
    {
        $q = PurchaseInvoice::with('supplier')
            ->when($request->status, fn ($q, $v) => $v === 'overdue' ? $q->whereIn('status', ['unpaid', 'partial'])->whereDate('due_date', '<', now()) : $q->where('status', $v))
            ->when($request->supplier, fn ($q, $v) => $q->where('supplier_id', $v));
        $outstanding = (float) PurchaseInvoice::whereIn('status', ['unpaid', 'partial'])->selectRaw('SUM(total - paid_amount - return_credit) v')->value('v');
        $overdue = (float) PurchaseInvoice::whereIn('status', ['unpaid', 'partial'])->whereDate('due_date', '<', now())->selectRaw('SUM(total - paid_amount - return_credit) v')->value('v');

        return view('purchasing.invoices.index', ['invoices' => $q->orderByRaw("FIELD(status, 'unpaid', 'partial', 'paid')")->orderBy('due_date')->paginate(30)->withQueryString(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']), 'outstanding' => $outstanding, 'overdue' => $overdue]);
    }

    public function show(PurchaseInvoice $invoice)
    {
        return view('purchasing.invoices.show', ['inv' => $invoice->load('supplier', 'order', 'receipt.items.product', 'payments.user')]);
    }

    public function pay(Request $request, PurchaseInvoice $invoice, PurchaseService $purchase)
    {
        $data = $request->validate(['amount' => 'required|numeric|min:1', 'method' => 'required|in:cash,transfer,giro,other', 'payment_date' => 'required|date|before_or_equal:today', 'reference' => 'nullable|string|max:100']);
        $p = $purchase->pay($invoice, (float) $data['amount'], $data['method'], $request->user(), $data['payment_date'], $data['reference'] ?? null);

        return back()->with('success', "Pembayaran {$p->payment_no} sebesar ".rupiah($p->amount).' tercatat.');
    }
}
