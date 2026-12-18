<?php

namespace App\Http\Controllers;

use App\Exceptions\BusinessException;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\AuditLogger;
use App\Services\BarcodeService;
use App\Services\DocumentNumber;
use App\Services\ExcelExporter;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $products = $this->filtered($request)->with(['category', 'subcategory', 'unit', 'supplier', 'brand'])
            ->orderBy(in_array($request->sort, ['name', 'code', 'stock', 'selling_price', 'created_at'], true) ? $request->sort : 'name')->paginate(25)->withQueryString();

        return view('products.index', [
            'products' => $products,
            'categories' => Category::whereNull('parent_id')->orderBy('name')->get(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** JSON ringkas untuk pencarian produk di form (PO, penyesuaian, dll.). */
    public function data(Request $request)
    {
        return Product::active()->search($request->q)->with('unit')->orderBy('name')->limit(20)
            ->get(['id', 'code', 'barcode', 'name', 'stock', 'purchase_price', 'selling_price', 'unit_id', 'track_expiry', 'supplier_id'])
            ->map(fn ($p) => $p->only(['id', 'code', 'barcode', 'name', 'stock', 'purchase_price', 'selling_price', 'track_expiry', 'supplier_id']) + ['unit' => $p->unit->symbol]);
    }

    public function show(Product $product)
    {
        $product->load(['category', 'subcategory', 'unit', 'brand', 'supplier', 'suppliers', 'stocks.location', 'latestRecommendation']);
        $batches = $product->batches()->with('location')->where('qty_remaining', '>', 0)->orderByRaw('expiry_date IS NULL, expiry_date')->get();
        $movements = $product->movements()->with('user', 'location')->orderByDesc('id')->limit(15)->get();
        $sales30 = (float) DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sales.status', '!=', 'voided')
            ->where('sale_items.product_id', $product->id)->where('sales.created_at', '>=', now()->subDays(30))->sum(DB::raw('sale_items.qty - sale_items.returned_qty'));

        return view('products.show', compact('product', 'batches', 'movements', 'sales30'));
    }

    public function create()
    {
        return view('products.form', $this->formData(new Product(['is_active' => true, 'min_order_qty' => 1])));
    }

    public function store(Request $request, InventoryService $inventory)
    {
        $data = $this->validated($request);
        $opening = $request->validate([
            'opening_qty' => 'nullable|numeric|min:0', 'opening_location_id' => 'nullable|exists:locations,id',
            'opening_expiry' => 'nullable|date|after:today', 'opening_batch' => 'nullable|string|max:60',
        ]);

        $product = DB::transaction(function () use ($data, $request, $opening, $inventory) {
            $data['code'] = ($data['code'] ?? null) ?: DocumentNumber::masterCode('products', 'PRD');
            $data['average_cost'] = $data['purchase_price'];
            $data['image'] = $this->storeImage($request);
            $product = Product::create($data);
            $this->syncSuppliers($product, $request);
            if ((float) ($opening['opening_qty'] ?? 0) > 0) {
                if ($product->track_expiry && empty($opening['opening_expiry'])) {
                    throw new BusinessException('Tanggal kedaluwarsa stok awal wajib diisi untuk produk berkedaluwarsa.');
                }
                $inventory->receive($product->id, (int) ($opening['opening_location_id'] ?? Location::where('is_sales_location', true)->value('id')),
                    (float) $opening['opening_qty'], 'opening', [
                        'unit_cost' => (float) $product->purchase_price, 'batch_no' => $opening['opening_batch'] ?? null,
                        'expiry_date' => $opening['opening_expiry'] ?? null, 'reference_type' => 'product', 'reference_id' => $product->id,
                        'reference_no' => $product->code, 'notes' => 'Stok awal saat input produk',
                    ]);
            }

            return $product;
        });
        AuditLogger::log('create', 'product', "Menambah produk {$product->code} {$product->name}", $product, null, $product->only(['name', 'purchase_price', 'selling_price']));

        return redirect()->route('products.show', $product)->with('success', 'Produk berhasil ditambahkan.');
    }

    public function edit(Product $product)
    {
        return view('products.form', $this->formData($product));
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validated($request, $product);
        $priceFields = ['purchase_price', 'selling_price', 'wholesale_price'];
        $old = $product->only(array_merge($priceFields, ['name', 'min_stock', 'max_stock', 'is_active']));
        if ($request->hasFile('image') || $request->boolean('remove_image')) {
            $this->deleteImage($product->image);
            $data['image'] = $this->storeImage($request);
        }
        $product->update($data);
        $this->syncSuppliers($product, $request);

        $changedPrices = collect($priceFields)->filter(fn ($f) => (float) $old[$f] !== (float) $product->{$f});
        if ($changedPrices->isNotEmpty()) {
            AuditLogger::log('price_change', 'product', "Perubahan harga {$product->name}: ".$changedPrices->map(fn ($f) => "{$f} ".rupiah($old[$f]).' → '.rupiah($product->{$f}))->implode(', '),
                $product, $changedPrices->mapWithKeys(fn ($f) => [$f => $old[$f]])->all(), $changedPrices->mapWithKeys(fn ($f) => [$f => $product->{$f}])->all());
        }
        AuditLogger::log('update', 'product', "Mengubah produk {$product->code} {$product->name}", $product, $old, $product->only(array_keys($old)));

        return redirect()->route('products.show', $product)->with('success', 'Produk diperbarui.');
    }

    /**
     * Hapus aman: produk yang sudah memiliki transaksi/stok tidak dihapus permanen,
     * hanya dinonaktifkan + soft delete agar laporan historis tetap utuh.
     */
    public function destroy(Product $product)
    {
        if ((float) $product->stock > 0) {
            return back()->with('error', 'Produk masih memiliki stok '.qty($product->stock).'. Kosongkan stok (penyesuaian/retur) atau nonaktifkan saja.');
        }
        $product->update(['is_active' => false]);
        $product->delete();
        AuditLogger::log('delete', 'product', "Menghapus (arsip) produk {$product->code} {$product->name}", $product);

        return redirect()->route('products.index')->with('success', 'Produk diarsipkan. Riwayat transaksinya tetap tersimpan.');
    }

    public function generateBarcode(BarcodeService $barcodes)
    {
        return response()->json(['barcode' => $barcodes->generateEan13()]);
    }

    public function barcodeSvg(Product $product, BarcodeService $barcodes)
    {
        abort_unless($product->barcode, 404);

        return response($barcodes->svg($product->barcode), 200, ['Content-Type' => 'image/svg+xml']);
    }

    public function barcodeForm(Request $request)
    {
        $selected = $request->ids ? Product::whereIn('id', (array) $request->ids)->get() : collect();

        return view('products.barcodes', compact('selected'));
    }

    public function barcodePrint(Request $request, BarcodeService $barcodes)
    {
        $data = $request->validate(['items' => 'required|array|min:1', 'items.*.id' => 'required|exists:products,id', 'items.*.copies' => 'required|integer|min:1|max:500',
            'size' => 'required|in:small,medium,large', 'show_price' => 'nullable|boolean']);
        $labels = [];
        foreach ($data['items'] as $row) {
            $p = Product::find($row['id']);
            if (! $p->barcode) {
                continue;
            }
            $svg = $barcodes->svg($p->barcode, $data['size'] === 'small' ? 1.2 : ($data['size'] === 'large' ? 2 : 1.5), $data['size'] === 'small' ? 32 : 45);
            for ($i = 0; $i < $row['copies']; $i++) {
                $labels[] = ['product' => $p, 'svg' => $svg];
            }
        }

        return view('products.barcode-print', ['labels' => $labels, 'size' => $data['size'], 'showPrice' => $request->boolean('show_price')]);
    }

    public function export(Request $request, ExcelExporter $excel)
    {
        $rows = $this->filtered($request)->with(['category', 'subcategory', 'unit', 'brand', 'supplier'])->orderBy('name')->get()->map(fn ($p) => [
            'code' => $p->code, 'barcode' => $p->barcode, 'name' => $p->name, 'category' => $p->category?->name, 'subcategory' => $p->subcategory?->name,
            'brand' => $p->brand?->name, 'unit' => $p->unit?->name, 'supplier' => $p->supplier?->code, 'purchase_price' => $p->purchase_price,
            'selling_price' => $p->selling_price, 'wholesale_price' => $p->wholesale_price, 'wholesale_min_qty' => $p->wholesale_min_qty,
            'min_stock' => $p->min_stock, 'max_stock' => $p->max_stock, 'stock' => $p->stock, 'margin' => $p->margin_percent,
            'storage_location' => $p->storage_location, 'track_expiry' => $p->track_expiry ? 'Ya' : 'Tidak', 'status' => $p->is_active ? 'Aktif' : 'Nonaktif',
        ]);

        return $excel->download('produk-'.now()->format('Ymd-His').'.xlsx', 'Daftar Produk', $this->excelColumns(), $rows, ['Jumlah produk' => $rows->count()]);
    }

    public function importTemplate(ExcelExporter $excel)
    {
        $sample = [['code' => '', 'barcode' => '', 'name' => 'Contoh Produk 1L', 'category' => 'Minuman', 'subcategory' => 'Air Mineral', 'brand' => 'Generik',
            'unit' => 'Botol', 'supplier' => 'SUP001', 'purchase_price' => 5000, 'selling_price' => 6500, 'wholesale_price' => '', 'wholesale_min_qty' => '',
            'min_stock' => 10, 'max_stock' => 60, 'stock' => '', 'margin' => '', 'storage_location' => 'Rak A-1', 'track_expiry' => 'Ya', 'status' => 'Aktif']];

        return $excel->download('template-import-produk.xlsx', 'Template Import Produk', $this->excelColumns(), $sample, [
            'Petunjuk' => 'Kode kosong = dibuat otomatis. Kode/barcode yang sudah ada = data diperbarui. Kolom Stok & Margin diabaikan saat import.',
        ]);
    }

    /** Import/pembaruan massal dari Excel. Baris yang gagal dilaporkan tanpa membatalkan baris lain. */
    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv|max:10240']);
        $sheet = IOFactory::load($request->file('file')->getRealPath())->getActiveSheet()->toArray(null, true, false, false);
        $labels = array_column($this->excelColumns(), 'label');
        $headerIndex = null;
        foreach ($sheet as $i => $row) {
            if (in_array('Nama Produk', array_map(fn ($v) => trim((string) $v), $row), true)) {
                $headerIndex = $i;
                break;
            }
        }
        if ($headerIndex === null) {
            return back()->with('error', 'Header kolom tidak ditemukan. Gunakan template import dari aplikasi.');
        }
        $map = [];
        foreach ($sheet[$headerIndex] as $col => $label) {
            $pos = array_search(trim((string) $label), $labels, true);
            if ($pos !== false) {
                $map[$this->excelColumns()[$pos]['key']] = $col;
            }
        }
        $created = $updated = 0;
        $errors = [];
        $units = Unit::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [Str::lower($n) => $id]);
        foreach (array_slice($sheet, $headerIndex + 1, null, true) as $i => $row) {
            $get = fn ($k) => isset($map[$k]) ? trim((string) ($row[$map[$k]] ?? '')) : '';
            if ($get('name') === '') {
                continue;
            }
            try {
                DB::transaction(function () use ($get, $units, &$created, &$updated) {
                    $category = Category::firstOrCreate(['name' => $get('category') ?: 'Produk Lainnya', 'parent_id' => null],
                        ['code' => 'C'.Str::upper(Str::random(5))]);
                    $sub = $get('subcategory') ? Category::firstOrCreate(['name' => $get('subcategory'), 'parent_id' => $category->id], ['code' => 'S'.Str::upper(Str::random(5))]) : null;
                    $unitId = $units[Str::lower($get('unit'))] ?? throw new BusinessException("Satuan '{$get('unit')}' tidak dikenal");
                    $num = fn ($k) => $get($k) === '' ? null : (float) str_replace([',', ' '], ['.', ''], preg_replace('/[^\d,.\- ]/', '', $get($k)));
                    $payload = [
                        'name' => $get('name'), 'category_id' => $category->id, 'subcategory_id' => $sub?->id, 'unit_id' => $unitId,
                        'brand_id' => $get('brand') ? Brand::firstOrCreate(['name' => $get('brand')])->id : null,
                        'supplier_id' => $get('supplier') ? Supplier::where('code', $get('supplier'))->orWhere('name', $get('supplier'))->value('id') : null,
                        'purchase_price' => $num('purchase_price') ?? 0, 'selling_price' => $num('selling_price') ?? throw new BusinessException('Harga jual wajib'),
                        'wholesale_price' => $num('wholesale_price'), 'wholesale_min_qty' => $num('wholesale_min_qty'),
                        'min_stock' => $num('min_stock') ?? 0, 'max_stock' => $num('max_stock') ?? 0, 'storage_location' => $get('storage_location') ?: null,
                        'track_expiry' => in_array(Str::lower($get('track_expiry')), ['ya', 'yes', '1', 'y'], true),
                        'is_active' => Str::lower($get('status')) !== 'nonaktif',
                    ];
                    if ($payload['selling_price'] <= 0) {
                        throw new BusinessException('Harga jual harus lebih dari 0');
                    }
                    $existing = ($get('code') ? Product::withTrashed()->where('code', $get('code'))->first() : null)
                        ?? ($get('barcode') ? Product::withTrashed()->where('barcode', $get('barcode'))->first() : null);
                    if ($existing) {
                        if ($get('barcode') && $existing->barcode !== $get('barcode') && Product::where('barcode', $get('barcode'))->where('id', '!=', $existing->id)->exists()) {
                            throw new BusinessException("Barcode {$get('barcode')} sudah dipakai produk lain");
                        }
                        $existing->restore();
                        $existing->update($payload + ['barcode' => $get('barcode') ?: $existing->barcode]);
                        $updated++;
                    } else {
                        if ($get('barcode') && Product::withTrashed()->where('barcode', $get('barcode'))->exists()) {
                            throw new BusinessException("Barcode {$get('barcode')} sudah dipakai");
                        }
                        Product::create($payload + [
                            'code' => $get('code') ?: DocumentNumber::masterCode('products', 'PRD'),
                            'barcode' => $get('barcode') ?: app(BarcodeService::class)->generateEan13(),
                            'average_cost' => $payload['purchase_price'],
                        ]);
                        $created++;
                    }
                });
            } catch (\Throwable $e) {
                $errors[] = 'Baris '.($i + 1).': '.($e instanceof BusinessException ? $e->getMessage() : 'data tidak valid');
            }
        }
        AuditLogger::log('import', 'product', "Import produk: {$created} baru, {$updated} diperbarui, ".count($errors).' gagal');
        $msg = "Import selesai: {$created} produk baru, {$updated} diperbarui.";

        return back()->with($errors ? 'warning' : 'success', $msg.($errors ? ' '.count($errors).' baris gagal — '.implode('; ', array_slice($errors, 0, 8)) : ''));
    }

    protected function filtered(Request $request)
    {
        return Product::query()->search($request->q)
            ->when($request->category, fn ($q, $c) => $q->where(fn ($w) => $w->where('category_id', $c)->orWhere('subcategory_id', $c)))
            ->when($request->supplier, fn ($q, $s) => $q->where('supplier_id', $s))
            ->when($request->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->stock === 'low', fn ($q) => $q->lowStock())
            ->when($request->stock === 'out', fn ($q) => $q->where('stock', '<=', 0))
            ->when($request->stock === 'over', fn ($q) => $q->where('max_stock', '>', 0)->whereColumn('stock', '>', 'max_stock'));
    }

    protected function formData(Product $product): array
    {
        return [
            'product' => $product,
            'categories' => Category::whereNull('parent_id')->with('children')->orderBy('name')->get(),
            'brands' => Brand::orderBy('name')->get(), 'units' => Unit::orderBy('name')->get(),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(),
            'locations' => Location::where('is_active', true)->get(),
            'selectedSuppliers' => $product->exists ? $product->suppliers()->pluck('suppliers.id')->all() : [],
        ];
    }

    protected function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'code' => ['nullable', 'alpha_dash', 'max:30', Rule::unique('products')->ignore($product?->id)],
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[0-9A-Za-z\-]+$/', Rule::unique('products')->ignore($product?->id)],
            'name' => 'required|string|max:200',
            'category_id' => ['required', Rule::exists('categories', 'id')->whereNull('parent_id')],
            'subcategory_id' => ['nullable', Rule::exists('categories', 'id')->where('parent_id', $request->category_id)],
            'brand_id' => 'nullable|exists:brands,id', 'unit_id' => 'required|exists:units,id', 'supplier_id' => 'nullable|exists:suppliers,id',
            'purchase_price' => 'required|numeric|min:0', 'selling_price' => 'required|numeric|min:1',
            'wholesale_price' => 'nullable|numeric|min:1|lte:selling_price', 'wholesale_min_qty' => 'nullable|required_with:wholesale_price|numeric|min:2',
            'min_stock' => 'required|numeric|min:0', 'max_stock' => 'required|numeric|min:0|gte:min_stock',
            'safety_stock' => 'nullable|numeric|min:0', 'min_order_qty' => 'required|numeric|min:1', 'lead_time_days' => 'nullable|integer|min:1|max:180',
            'storage_location' => 'nullable|string|max:100',
            'image' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
        ], [
            'wholesale_price.lte' => 'Harga grosir tidak boleh melebihi harga jual.',
            'max_stock.gte' => 'Stok maksimum harus ≥ stok minimum.',
        ], ['category_id' => 'kategori', 'unit_id' => 'satuan', 'selling_price' => 'harga jual', 'purchase_price' => 'harga beli']);
        unset($data['image']);
        $data['track_expiry'] = $request->boolean('track_expiry');
        $data['allow_negative_stock'] = $request->boolean('allow_negative_stock') && $request->user()->hasPermission('settings.manage', 'products.manage');
        $data['is_active'] = $request->boolean('is_active');
        if ((float) $data['selling_price'] < (float) $data['purchase_price'] && ! $request->boolean('confirm_below_cost')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['selling_price' => 'Harga jual di bawah harga beli. Centang "Saya sadar harga jual di bawah modal" untuk tetap menyimpan.']);
        }

        return $data;
    }

    protected function syncSuppliers(Product $product, Request $request): void
    {
        $ids = array_filter(array_map('intval', (array) $request->input('supplier_ids', [])));
        if ($product->supplier_id) {
            $ids[] = $product->supplier_id;
        }
        $product->suppliers()->syncWithoutDetaching(array_unique($ids));
        $product->suppliers()->detach(array_diff($product->suppliers()->pluck('suppliers.id')->all(), array_unique($ids)));
    }

    protected function storeImage(Request $request): ?string
    {
        if (! $request->hasFile('image')) {
            return null;
        }
        $file = $request->file('image');
        $name = Str::random(20).'.'.$file->extension();
        $file->move(public_path('uploads/products'), $name);

        return 'uploads/products/'.$name;
    }

    protected function deleteImage(?string $path): void
    {
        if ($path && str_starts_with($path, 'uploads/products/') && File::exists(public_path($path))) {
            File::delete(public_path($path));
        }
    }

    protected function excelColumns(): array
    {
        return [
            ['label' => 'Kode', 'key' => 'code'], ['label' => 'Barcode', 'key' => 'barcode'], ['label' => 'Nama Produk', 'key' => 'name'],
            ['label' => 'Kategori', 'key' => 'category'], ['label' => 'Subkategori', 'key' => 'subcategory'], ['label' => 'Merek', 'key' => 'brand'],
            ['label' => 'Satuan', 'key' => 'unit'], ['label' => 'Kode Supplier', 'key' => 'supplier'],
            ['label' => 'Harga Beli', 'key' => 'purchase_price', 'type' => 'money'], ['label' => 'Harga Jual', 'key' => 'selling_price', 'type' => 'money'],
            ['label' => 'Harga Grosir', 'key' => 'wholesale_price', 'type' => 'money'], ['label' => 'Min. Qty Grosir', 'key' => 'wholesale_min_qty', 'type' => 'qty'],
            ['label' => 'Stok Minimum', 'key' => 'min_stock', 'type' => 'qty'], ['label' => 'Stok Maksimum', 'key' => 'max_stock', 'type' => 'qty'],
            ['label' => 'Stok', 'key' => 'stock', 'type' => 'qty'], ['label' => 'Margin %', 'key' => 'margin', 'type' => 'number'],
            ['label' => 'Lokasi Rak', 'key' => 'storage_location'], ['label' => 'Ada Kedaluwarsa', 'key' => 'track_expiry'], ['label' => 'Status', 'key' => 'status'],
        ];
    }
}
