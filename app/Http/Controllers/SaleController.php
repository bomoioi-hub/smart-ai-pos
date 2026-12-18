<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SaleService;
use Illuminate\Http\Request;

class SaleController extends Controller
{
    public function __construct(protected SaleService $sales)
    {
    }

    public function index(Request $request)
    {
        $u = $request->user();
        abort_unless($u->hasPermission('pos.access', 'pos.history.all'), 403);
        $all = $u->hasPermission('pos.history.all');
        $query = Sale::with(['user', 'customer', 'payments'])
            ->when(! $all, fn ($q) => $q->where('user_id', $u->id))
            ->when($request->q, fn ($q, $v) => $q->where(fn ($w) => $w->where('invoice_no', 'like', "%$v%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$v%"))))
            ->when($request->from, fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($request->to, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
            ->when($all && $request->cashier, fn ($q) => $q->where('user_id', $request->cashier))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->shift, fn ($q, $v) => $q->where('cash_shift_id', $v))
            ->when($request->method, fn ($q, $v) => $q->whereHas('payments', fn ($p) => $p->where('method', $v)));
        if (! $request->from && ! $request->to && ! $request->q && ! $request->shift) {
            $query->where('created_at', '>=', now()->subDays(6)->startOfDay());
        }
        $totals = (clone $query)->where('status', '!=', 'voided')->selectRaw('COUNT(*) c, COALESCE(SUM(total),0) t')->reorder()->first();

        return view('sales.index', [
            'sales' => $query->orderByDesc('id')->paginate(30)->withQueryString(), 'totals' => $totals,
            'cashiers' => $all ? User::whereHas('role.permissions', fn ($q) => $q->where('key', 'pos.access'))->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function show(Request $request, Sale $sale)
    {
        $this->authorizeView($request, $sale);
        $sale->load(['items.promotion', 'payments', 'customer', 'user', 'shift', 'voucher', 'returns.items.saleItem', 'returns.user', 'voider', 'voidAuthorizer']);

        return view('sales.show', compact('sale'));
    }

    public function void(Request $request, Sale $sale)
    {
        $this->authorizeView($request, $sale);
        $data = $request->validate(['reason' => 'required|string|max:255', 'auth_username' => 'nullable|string', 'auth_pin' => 'nullable|string']);
        $authorizer = $this->authorizer($request, $data);
        $this->sales->void($sale, $data['reason'], $request->user(), $authorizer);

        return back()->with('success', "Transaksi {$sale->invoice_no} berhasil di-void. Stok telah dikembalikan.");
    }

    public function returnForm(Request $request, Sale $sale)
    {
        $this->authorizeView($request, $sale);
        $sale->load('items', 'customer');

        return view('sales.return', compact('sale'));
    }

    public function processReturn(Request $request, Sale $sale)
    {
        $this->authorizeView($request, $sale);
        $data = $request->validate([
            'items' => 'required|array', 'items.*.sale_item_id' => 'required|integer', 'items.*.qty' => 'nullable|numeric|min:0',
            'items.*.condition' => 'nullable|in:good,damaged', 'reason' => 'required|string|max:255',
            'refund_method' => 'required|in:cash,debit,credit,qris,transfer,ewallet', 'auth_username' => 'nullable|string', 'auth_pin' => 'nullable|string',
        ]);
        $authorizer = $this->authorizer($request, $data);
        $ret = $this->sales->processReturn($sale, $data['items'], $data['reason'], $data['refund_method'], $request->user(), $authorizer);

        return redirect()->route('sales.show', $sale)->with('success', "Retur {$ret->return_no} tersimpan. Refund ".rupiah($ret->refund_amount).' via '.payment_method_label($ret->refund_method).'.');
    }

    public function reprint(Request $request, Sale $sale)
    {
        $this->authorizeView($request, $sale);
        $sale->increment('print_count');

        return redirect()->route('pos.receipt', ['sale' => $sale, 'reprint' => 1, 'autoprint' => 1, 'width' => $request->width]);
    }

    /** Otorisasi supervisor wajib (bila diatur) kecuali pengguna sendiri berwenang memberi otorisasi. */
    protected function authorizer(Request $request, array $data): ?User
    {
        $u = $request->user();
        if ($u->hasPermission('pos.authorize')) {
            return $u;
        }
        if (setting('void_requires_authorization') != '1') {
            return null;
        }

        return $this->sales->verifyAuthorizer($data['auth_username'] ?? null, $data['auth_pin'] ?? null);
    }

    protected function authorizeView(Request $request, Sale $sale): void
    {
        $u = $request->user();
        abort_unless($sale->user_id === $u->id || $u->hasPermission('pos.history.all'), 403, 'Anda hanya dapat melihat transaksi milik sendiri.');
    }
}
