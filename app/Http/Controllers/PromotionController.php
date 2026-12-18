<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Voucher;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PromotionController extends Controller
{
    public function index(Request $request)
    {
        $promotions = Promotion::with('items.product', 'items.category')->withCount('saleItems')
            ->when($request->status === 'active', fn ($q) => $q->where('is_active', true)->where('starts_at', '<=', now())->where('ends_at', '>=', now()))
            ->when($request->status === 'history', fn ($q) => $q->where('ends_at', '<', now()))
            ->orderByDesc('starts_at')->paginate(20)->withQueryString();

        return view('promotions.index', ['promotions' => $promotions, 'vouchers' => Voucher::orderByDesc('id')->get()]);
    }

    public function create()
    {
        return view('promotions.form', $this->formData(new Promotion(['type' => 'percent', 'scope' => 'product', 'min_qty' => 1, 'is_active' => true, 'starts_at' => now()->startOfDay(), 'ends_at' => now()->addDays(7)->endOfDay()])));
    }

    public function store(Request $request)
    {
        $promo = DB::transaction(function () use ($request) {
            $promo = Promotion::create($this->validated($request) + ['code' => 'PRM-'.Str::upper(Str::random(6))]);
            $this->syncItems($promo, $request);

            return $promo;
        });
        AuditLogger::log('create', 'promotion', "Membuat promosi {$promo->name}", $promo);

        return redirect()->route('promotions.index')->with('success', 'Promosi dibuat.');
    }

    public function edit(Promotion $promotion)
    {
        return view('promotions.form', $this->formData($promotion->load('items')));
    }

    public function update(Request $request, Promotion $promotion)
    {
        DB::transaction(function () use ($request, $promotion) {
            $promotion->update($this->validated($request));
            $this->syncItems($promotion, $request);
        });
        AuditLogger::log('update', 'promotion', "Mengubah promosi {$promotion->name}", $promotion);

        return redirect()->route('promotions.index')->with('success', 'Promosi diperbarui.');
    }

    public function destroy(Promotion $promotion)
    {
        if ($promotion->saleItems()->exists()) {
            $promotion->update(['is_active' => false, 'ends_at' => min(now(), $promotion->ends_at)]);

            return back()->with('success', 'Promosi sudah dipakai transaksi, jadi dinonaktifkan (tidak dihapus) agar laporan tetap utuh.');
        }
        $promotion->delete();

        return back()->with('success', 'Promosi dihapus.');
    }

    protected function formData(Promotion $promo): array
    {
        return ['promotion' => $promo, 'categories' => Category::orderBy('name')->get(),
            'products' => $promo->exists ? Product::whereIn('id', $promo->items->pluck('product_id')->filter())->get(['id', 'name', 'barcode']) : collect()];
    }

    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150', 'type' => 'required|in:percent,fixed,special_price,bogo', 'scope' => 'required|in:product,category',
            'value' => 'required_unless:type,bogo|nullable|numeric|min:0', 'buy_qty' => 'required_if:type,bogo|nullable|integer|min:1', 'get_qty' => 'required_if:type,bogo|nullable|integer|min:1',
            'min_qty' => 'required|numeric|min:1', 'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at', 'description' => 'nullable|string|max:500',
            'product_ids' => 'required_if:scope,product|array', 'product_ids.*' => 'exists:products,id',
            'category_ids' => 'required_if:scope,category|array', 'category_ids.*' => 'exists:categories,id',
        ], ['product_ids.required_if' => 'Pilih minimal satu produk.', 'category_ids.required_if' => 'Pilih minimal satu kategori.']);
        if ($data['type'] === 'percent' && (float) $data['value'] > 100) {
            throw \Illuminate\Validation\ValidationException::withMessages(['value' => 'Diskon persen maksimal 100.']);
        }
        unset($data['product_ids'], $data['category_ids']);

        return $data + ['value' => $data['value'] ?? 0, 'is_active' => $request->boolean('is_active'), 'member_only' => $request->boolean('member_only')];
    }

    protected function syncItems(Promotion $promo, Request $request): void
    {
        $promo->items()->delete();
        $ids = $promo->scope === 'product' ? (array) $request->product_ids : (array) $request->category_ids;
        foreach (array_unique($ids) as $id) {
            $promo->items()->create($promo->scope === 'product' ? ['product_id' => $id] : ['category_id' => $id]);
        }
    }
}
