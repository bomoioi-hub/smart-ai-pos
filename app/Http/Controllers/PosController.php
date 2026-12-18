<?php

namespace App\Http\Controllers;

use App\Exceptions\BusinessException;
use App\Models\Customer;
use App\Models\HeldSale;
use App\Models\Product;
use App\Models\Sale;
use App\Services\AuditLogger;
use App\Services\SaleService;
use App\Services\ShiftService;
use Illuminate\Http\Request;

class PosController extends Controller
{
    public function __construct(protected SaleService $sales, protected ShiftService $shifts)
    {
    }

    public function index(Request $request)
    {
        $shift = $this->shifts->current($request->user());

        return view('pos.index', [
            'shift' => $shift,
            'summary' => $shift ? $this->shifts->summary($shift) : null,
            'heldCount' => HeldSale::where('user_id', $request->user()->id)->count(),
        ]);
    }

    /** Pencarian produk (nama/kode/barcode) untuk kasir. */
    public function search(Request $request)
    {
        $q = trim((string) $request->q);
        if ($q === '') {
            return [];
        }

        return Product::active()->search($q)->with('unit')->orderBy('name')->limit(15)->get()->map(fn ($p) => $this->productPayload($p));
    }

    /** Scan barcode: cocok persis barcode atau kode produk. */
    public function scan(Request $request)
    {
        $code = trim((string) $request->code);
        $product = Product::active()->with('unit')->where(fn ($q) => $q->where('barcode', $code)->orWhere('code', $code))->first();
        if (! $product) {
            return response()->json(['message' => "Barcode/kode \"{$code}\" tidak ditemukan."], 404);
        }

        return $this->productPayload($product);
    }

    public function customers(Request $request)
    {
        $q = trim((string) $request->q);

        return Customer::where('is_active', true)
            ->when($q, fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%$q%")->orWhere('phone', 'like', "%$q%")->orWhere('member_no', $q)->orWhere('code', $q)))
            ->orderByDesc('is_member')->orderBy('name')->limit(10)->get(['id', 'code', 'name', 'phone', 'is_member', 'member_no', 'member_level', 'points']);
    }

    /** Pratinjau total dari server (harga, promo, voucher, poin, pajak). */
    public function calculate(Request $request)
    {
        $data = $this->validateCart($request, false);
        $calc = $this->sales->calculate($data, $request->user());

        return response()->json($this->presentCalc($calc));
    }

    public function checkout(Request $request)
    {
        $data = $this->validateCart($request, true);
        $sale = $this->sales->checkout($data, $request->user());
        if (! empty($data['held_id'])) {
            HeldSale::where('id', $data['held_id'])->where('user_id', $request->user()->id)->delete();
        }

        return response()->json([
            'message' => 'Transaksi berhasil disimpan.',
            'sale' => ['id' => $sale->id, 'invoice_no' => $sale->invoice_no, 'total' => (float) $sale->total, 'paid' => (float) $sale->paid_amount,
                'change' => (float) $sale->change_amount, 'points_earned' => $sale->points_earned],
            'receipt_url' => route('pos.receipt', ['sale' => $sale->id, 'autoprint' => 1]),
        ]);
    }

    public function held(Request $request)
    {
        return HeldSale::with('customer:id,name')->where('user_id', $request->user()->id)->orderByDesc('id')->get()
            ->map(fn ($h) => ['id' => $h->id, 'label' => $h->label, 'customer' => $h->customer?->name, 'items' => count($h->payload['items'] ?? []), 'created_at' => tgl($h->created_at, true)]);
    }

    public function hold(Request $request)
    {
        $data = $request->validate(['label' => 'nullable|string|max:100', 'customer_id' => 'nullable|exists:customers,id', 'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer', 'items.*.qty' => 'required|numeric|min:0.001', 'items.*.discount_amount' => 'nullable|numeric|min:0',
            'transaction_discount' => 'nullable|numeric|min:0', 'voucher_code' => 'nullable|string|max:30', 'held_id' => 'nullable|integer']);
        if (! empty($data['held_id'])) {
            HeldSale::where('id', $data['held_id'])->where('user_id', $request->user()->id)->delete();
        }
        $held = HeldSale::create([
            'user_id' => $request->user()->id, 'customer_id' => $data['customer_id'] ?? null,
            'label' => $data['label'] ?: 'Transaksi '.now()->format('H:i'),
            'payload' => collect($data)->only(['items', 'transaction_discount', 'voucher_code', 'customer_id'])->all(),
        ]);

        return response()->json(['message' => "Transaksi ditahan: {$held->label}", 'count' => HeldSale::where('user_id', $request->user()->id)->count()]);
    }

    public function resume(Request $request, HeldSale $held)
    {
        abort_unless($held->user_id === $request->user()->id, 403);
        $payload = $held->payload;
        $products = Product::with('unit')->whereIn('id', collect($payload['items'])->pluck('product_id'))->get()->keyBy('id');
        $items = collect($payload['items'])->filter(fn ($i) => $products->has($i['product_id']))->map(fn ($i) => $this->productPayload($products[$i['product_id']]) + [
            'qty' => (float) $i['qty'], 'discount_amount' => (float) ($i['discount_amount'] ?? 0),
        ])->values();

        return response()->json(['held_id' => $held->id, 'items' => $items, 'customer' => $held->customer?->only(['id', 'name', 'is_member', 'member_no', 'points']),
            'transaction_discount' => (float) ($payload['transaction_discount'] ?? 0), 'voucher_code' => $payload['voucher_code'] ?? null]);
    }

    public function discardHeld(Request $request, HeldSale $held)
    {
        abort_unless($held->user_id === $request->user()->id, 403);
        $held->delete();

        return response()->json(['message' => 'Transaksi tertahan dihapus.']);
    }

    /** Struk thermal 58/80 mm. */
    public function receipt(Request $request, Sale $sale)
    {
        $user = $request->user();
        abort_unless($sale->user_id === $user->id || $user->hasPermission('pos.history.all', 'pos.reprint'), 403);
        $sale->load(['items', 'payments', 'customer', 'user', 'voucher']);
        $width = in_array($request->width, ['58', '80'], true) ? $request->width : setting('receipt_width', '80');
        if ($request->boolean('reprint')) {
            AuditLogger::log('reprint', 'sale', "Cetak ulang struk {$sale->invoice_no}", $sale);
        }

        return view('pos.receipt', ['sale' => $sale, 'width' => $width, 'autoprint' => $request->boolean('autoprint'), 'copy' => $request->boolean('reprint')]);
    }

    protected function validateCart(Request $request, bool $checkout): array
    {
        $rules = [
            'customer_id' => 'nullable|integer|exists:customers,id',
            'items' => 'required|array|min:1|max:300',
            'items.*.product_id' => 'required|integer',
            'items.*.qty' => 'required|numeric|min:0.001|max:100000',
            'items.*.discount_amount' => 'nullable|numeric|min:0',
            'transaction_discount' => 'nullable|numeric|min:0',
            'voucher_code' => 'nullable|string|max:30',
            'redeem_points' => 'nullable|integer|min:0',
            'held_id' => 'nullable|integer',
            'authorization.username' => 'nullable|string|max:50',
            'authorization.pin' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:255',
        ];
        if ($checkout) {
            $rules += [
                'client_uuid' => 'required|uuid',
                'payments' => 'required|array|min:1|max:6',
                'payments.*.method' => 'required|in:cash,debit,credit,qris,transfer,ewallet',
                'payments.*.amount' => 'required|numeric|min:0',
                'payments.*.reference' => 'nullable|string|max:100',
            ];
        }

        return $request->validate($rules, [], ['items' => 'keranjang', 'payments' => 'pembayaran']);
    }

    protected function presentCalc(array $calc): array
    {
        return [
            'lines' => collect($calc['lines'])->map(fn ($l) => collect($l)->except('product')->all())->values(),
            'customer' => $calc['customer']?->only(['id', 'name', 'is_member', 'member_no', 'points']),
            'voucher' => $calc['voucher']?->only(['code', 'name']),
        ] + collect($calc)->only(['subtotal', 'item_discount', 'promo_discount', 'transaction_discount', 'voucher_discount', 'points_redeemed',
            'points_discount', 'tax_amount', 'total', 'points_earned', 'manual_discount_total'])->all() + [
            'tax_label' => setting('tax_enabled') == '1' ? setting('tax_name').' '.(float) setting('tax_rate').'%'.(setting('tax_inclusive') == '1' ? ' (termasuk)' : '') : null,
            'discount_limit' => (float) setting('discount_limit_cashier', 10),
        ];
    }

    protected function productPayload(Product $p): array
    {
        return ['product_id' => $p->id, 'code' => $p->code, 'barcode' => $p->barcode, 'name' => $p->name, 'price' => (float) $p->selling_price,
            'wholesale_price' => $p->wholesale_price ? (float) $p->wholesale_price : null, 'wholesale_min_qty' => $p->wholesale_min_qty ? (float) $p->wholesale_min_qty : null,
            'stock' => (float) $p->stock, 'unit' => $p->unit->symbol, 'decimal' => (bool) $p->unit->allow_decimal, 'image' => $p->image_url];
    }
}
