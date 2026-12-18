<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\PointTransaction;
use App\Services\AuditLogger;
use App\Services\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $customers = Customer::query()
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%$t%")->orWhere('phone', 'like', "%$t%")->orWhere('member_no', $t)->orWhere('code', $t)))
            ->when($request->type === 'member', fn ($q) => $q->where('is_member', true))
            ->when($request->type === 'regular', fn ($q) => $q->where('is_member', false))
            ->orderByDesc('total_spent')->paginate(25)->withQueryString();

        return view('customers.index', compact('customers'));
    }

    public function show(Customer $customer)
    {
        $sales = $customer->sales()->with('user')->orderByDesc('id')->paginate(15);
        $points = $customer->pointTransactions()->orderByDesc('id')->limit(30)->get();
        $favorites = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sales.customer_id', $customer->id)->where('sales.status', '!=', 'voided')
            ->selectRaw('sale_items.product_name, SUM(sale_items.qty) q, COUNT(DISTINCT sales.id) n')->groupBy('sale_items.product_name')->orderByDesc('n')->limit(8)->get();

        return view('customers.show', compact('customer', 'sales', 'points', 'favorites'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['code'] = DocumentNumber::masterCode('customers', 'CST', 5);
        if ($data['is_member']) {
            $data['member_no'] = 'MBR'.str_pad((string) (Customer::max('id') + 1), 6, '0', STR_PAD_LEFT);
            $data['member_since'] = now()->toDateString();
        }
        $c = Customer::create($data);
        AuditLogger::log('create', 'customer', "Menambah pelanggan {$c->name}", $c);

        if ($request->expectsJson()) {
            return response()->json($c->fresh());
        }

        return back()->with('success', 'Pelanggan ditambahkan.');
    }

    public function update(Request $request, Customer $customer)
    {
        $data = $this->validated($request, $customer);
        if ($data['is_member'] && ! $customer->member_no) {
            $data['member_no'] = 'MBR'.str_pad((string) $customer->id, 6, '0', STR_PAD_LEFT);
            $data['member_since'] = now()->toDateString();
        }
        $customer->update($data);

        return back()->with('success', 'Data pelanggan diperbarui.');
    }

    public function destroy(Customer $customer)
    {
        $customer->delete();

        return redirect()->route('customers.index')->with('success', 'Pelanggan diarsipkan.');
    }

    public function adjustPoints(Request $request, Customer $customer)
    {
        $data = $request->validate(['points' => 'required|integer|not_in:0|between:-100000,100000', 'reason' => 'required|string|max:255']);
        DB::transaction(function () use ($customer, $data) {
            $c = Customer::whereKey($customer->id)->lockForUpdate()->first();
            $c->points = max(0, $c->points + $data['points']);
            $c->save();
            PointTransaction::create(['customer_id' => $c->id, 'type' => 'adjustment', 'points' => $data['points'], 'balance_after' => $c->points, 'description' => $data['reason']]);
            AuditLogger::log('points_adjust', 'customer', "Penyesuaian poin {$c->name}: {$data['points']} ({$data['reason']})", $c);
        });

        return back()->with('success', 'Poin disesuaikan.');
    }

    protected function validated(Request $request, ?Customer $c = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150', 'phone' => ['nullable', 'string', 'max:30', Rule::unique('customers')->ignore($c?->id)->whereNull('deleted_at')],
            'email' => 'nullable|email|max:150', 'address' => 'nullable|string|max:500', 'member_level' => 'nullable|in:regular,silver,gold,platinum',
        ]);

        return $data + ['is_member' => $request->boolean('is_member'), 'member_level' => $data['member_level'] ?? 'regular', 'is_active' => true];
    }
}
