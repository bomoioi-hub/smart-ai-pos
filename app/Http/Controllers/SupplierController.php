<?php

namespace App\Http\Controllers;

use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Services\AuditLogger;
use App\Services\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $suppliers = Supplier::withCount('products')
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%$t%")->orWhere('code', 'like', "%$t%")->orWhere('contact_person', 'like', "%$t%")))
            ->orderBy('name')->get();

        return view('suppliers.index', compact('suppliers'));
    }

    public function show(Supplier $supplier)
    {
        $supplier->load(['products' => fn ($q) => $q->with('unit')->orderBy('name')]);
        $orders = $supplier->purchaseOrders()->orderByDesc('id')->limit(20)->get();
        $invoices = PurchaseInvoice::where('supplier_id', $supplier->id)->whereIn('status', ['unpaid', 'partial'])->orderBy('due_date')->get();
        $stats = [
            'po_count' => $supplier->purchaseOrders()->count(),
            'purchased_12m' => (float) $supplier->purchaseOrders()->whereIn('status', ['received', 'partially_received'])->where('order_date', '>=', now()->subYear())->sum('total'),
            'overdue' => (float) $invoices->where('due_date', '<', now()->startOfDay())->sum(fn ($i) => $i->total - $i->paid_amount - $i->return_credit),
        ];

        return view('suppliers.show', compact('supplier', 'orders', 'invoices', 'stats'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['code'] = ($data['code'] ?? null) ?: DocumentNumber::masterCode('suppliers', 'SUP', 3);
        $s = Supplier::create($data);
        AuditLogger::log('create', 'supplier', "Menambah supplier {$s->name}", $s);

        return back()->with('success', 'Supplier ditambahkan.');
    }

    public function update(Request $request, Supplier $supplier)
    {
        $supplier->update($this->validated($request, $supplier));
        AuditLogger::log('update', 'supplier', "Mengubah supplier {$supplier->name}", $supplier);

        return back()->with('success', 'Supplier diperbarui.');
    }

    public function destroy(Supplier $supplier)
    {
        if ((float) $supplier->balance > 0) {
            return back()->with('error', 'Supplier masih memiliki utang '.rupiah($supplier->balance).'.');
        }
        $supplier->update(['is_active' => false]);
        $supplier->delete();
        AuditLogger::log('delete', 'supplier', "Mengarsipkan supplier {$supplier->name}", $supplier);

        return redirect()->route('suppliers.index')->with('success', 'Supplier diarsipkan.');
    }

    protected function validated(Request $request, ?Supplier $s = null): array
    {
        $data = $request->validate([
            'code' => ['nullable', 'alpha_dash', 'max:20', Rule::unique('suppliers')->ignore($s?->id)],
            'name' => 'required|string|max:150', 'contact_person' => 'nullable|string|max:120', 'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150', 'address' => 'nullable|string|max:500', 'lead_time_days' => 'required|integer|min:1|max:180',
            'payment_term_days' => 'required|integer|min:0|max:365', 'notes' => 'nullable|string|max:1000',
        ]);

        return $data + ['is_active' => $request->boolean('is_active', true)];
    }
}
