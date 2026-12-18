@extends('layouts.app')
@section('title', $product->exists ? 'Ubah Produk' : 'Tambah Produk')
@section('content')
<form method="POST" action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}" enctype="multipart/form-data">
@csrf @if($product->exists) @method('PUT') @endif
<div class="row g-3">
<div class="col-xl-8">
    <div class="card mb-3"><div class="card-header">Informasi Produk</div><div class="card-body row g-3">
        <div class="col-md-8"><label class="form-label">Nama produk <span class="text-danger">*</span></label><input name="name" class="form-control" value="{{ old('name', $product->name) }}" required maxlength="200"></div>
        <div class="col-md-4"><label class="form-label">Kode produk</label><input name="code" class="form-control" value="{{ old('code', $product->code) }}" placeholder="Otomatis bila kosong"></div>
        <div class="col-md-8"><label class="form-label">Barcode</label><div class="input-group"><span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
            <input name="barcode" id="barcode" class="form-control" value="{{ old('barcode', $product->barcode) }}" placeholder="Scan barcode kemasan atau klik Generate">
            <button type="button" class="btn btn-outline-secondary" id="genBarcode">Generate EAN-13</button></div>
            <div class="form-text">Barcode hasil generate memakai prefix 20–29 (kode internal toko).</div></div>
        <div class="col-md-4"><label class="form-label">Lokasi rak</label><input name="storage_location" class="form-control" value="{{ old('storage_location', $product->storage_location) }}" placeholder="mis. Rak A-3"></div>
        <div class="col-md-4"><label class="form-label">Kategori <span class="text-danger">*</span></label><select name="category_id" id="category" class="form-select" required><option value="">Pilih…</option>
            @foreach($categories as $c)<option value="{{ $c->id }}" data-children='@json($c->children->map->only(["id","name"]))' @selected(old('category_id', $product->category_id)==$c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label">Subkategori</label><select name="subcategory_id" id="subcategory" class="form-select" data-selected="{{ old('subcategory_id', $product->subcategory_id) }}"><option value="">-</option></select></div>
        <div class="col-md-4"><label class="form-label">Merek</label><select name="brand_id" class="form-select"><option value="">-</option>@foreach($brands as $b)<option value="{{ $b->id }}" @selected(old('brand_id', $product->brand_id)==$b->id)>{{ $b->name }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label">Satuan <span class="text-danger">*</span></label><select name="unit_id" class="form-select" required>@foreach($units as $u)<option value="{{ $u->id }}" @selected(old('unit_id', $product->unit_id)==$u->id)>{{ $u->name }} ({{ $u->symbol }}){{ $u->allow_decimal ? ' — desimal' : '' }}</option>@endforeach</select></div>
        <div class="col-md-8"><label class="form-label">Foto produk</label><input type="file" name="image" accept="image/png,image/jpeg,image/webp" class="form-control">
            @if($product->image_url)<div class="d-flex align-items-center gap-2 mt-2"><img src="{{ $product->image_url }}" style="height:48px" class="rounded"><label class="small"><input type="checkbox" name="remove_image" value="1"> Hapus foto</label></div>@endif</div>
    </div></div>

    <div class="card mb-3"><div class="card-header">Harga</div><div class="card-body row g-3">
        <div class="col-md-3"><label class="form-label">Harga beli <span class="text-danger">*</span></label><input name="purchase_price" id="buy" type="number" min="0" step="1" class="form-control" value="{{ old('purchase_price', (float) $product->purchase_price) }}" required></div>
        <div class="col-md-3"><label class="form-label">Harga jual <span class="text-danger">*</span></label><input name="selling_price" id="sell" type="number" min="1" step="1" class="form-control" value="{{ old('selling_price', (float) $product->selling_price) }}" required></div>
        <div class="col-md-3"><label class="form-label">Harga grosir</label><input name="wholesale_price" type="number" min="1" step="1" class="form-control" value="{{ old('wholesale_price', $product->wholesale_price ? (float) $product->wholesale_price : '') }}"></div>
        <div class="col-md-3"><label class="form-label">Min. qty grosir</label><input name="wholesale_min_qty" type="number" min="2" step="any" class="form-control" value="{{ old('wholesale_min_qty', $product->wholesale_min_qty ? (float) $product->wholesale_min_qty : '') }}"></div>
        <div class="col-12"><div class="d-flex gap-4 small"><span>Margin: <b id="margin">-</b></span><span>Laba / unit: <b id="profit">-</b></span>
            @if($product->exists)<span class="text-muted">HPP rata-rata saat ini: {{ rupiah($product->average_cost) }}</span>@endif</div>
            <div class="form-check mt-2 d-none" id="belowCostBox"><input class="form-check-input" type="checkbox" name="confirm_below_cost" value="1" id="bc"><label class="form-check-label text-danger" for="bc">Saya sadar harga jual di bawah modal</label></div></div>
    </div></div>
</div>
<div class="col-xl-4">
    <div class="card mb-3"><div class="card-header">Persediaan & Pemesanan</div><div class="card-body row g-3">
        <div class="col-6"><label class="form-label">Stok minimum</label><input name="min_stock" type="number" min="0" step="any" class="form-control" value="{{ old('min_stock', (float) $product->min_stock) }}" required></div>
        <div class="col-6"><label class="form-label">Stok maksimum</label><input name="max_stock" type="number" min="0" step="any" class="form-control" value="{{ old('max_stock', (float) $product->max_stock) }}" required></div>
        <div class="col-6"><label class="form-label">Min. order (MOQ)</label><input name="min_order_qty" type="number" min="1" step="any" class="form-control" value="{{ old('min_order_qty', (float) ($product->min_order_qty ?: 1)) }}" required></div>
        <div class="col-6"><label class="form-label">Lead time (hari)</label><input name="lead_time_days" type="number" min="1" class="form-control" value="{{ old('lead_time_days', $product->lead_time_days) }}" placeholder="ikut supplier"></div>
        <div class="col-12"><label class="form-label">Safety stock manual</label><input name="safety_stock" type="number" min="0" step="any" class="form-control" value="{{ old('safety_stock', $product->safety_stock !== null ? (float) $product->safety_stock : '') }}" placeholder="kosong = dihitung AI"></div>
        <div class="col-12"><label class="form-label">Supplier utama</label><select name="supplier_id" class="form-select"><option value="">-</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id', $product->supplier_id)==$s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label">Supplier lain yang menyediakan</label><select name="supplier_ids[]" class="form-select" multiple size="4">@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(in_array($s->id, old('supplier_ids', $selectedSuppliers)))>{{ $s->name }}</option>@endforeach</select></div>
        <div class="col-12">
            <div class="form-check"><input class="form-check-input" type="checkbox" name="track_expiry" value="1" id="te" @checked(old('track_expiry', $product->track_expiry))><label class="form-check-label" for="te">Memiliki tanggal kedaluwarsa (FEFO)</label></div>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="allow_negative_stock" value="1" id="an" @checked(old('allow_negative_stock', $product->allow_negative_stock))><label class="form-check-label" for="an">Izinkan stok negatif <span class="text-muted small">(izin khusus)</span></label></div>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="ia" @checked(old('is_active', $product->is_active))><label class="form-check-label" for="ia">Produk aktif dijual</label></div>
        </div>
    </div></div>
    @unless($product->exists)
    <div class="card mb-3"><div class="card-header">Stok awal (opsional)</div><div class="card-body row g-2">
        <div class="col-6"><label class="form-label small">Jumlah</label><input name="opening_qty" type="number" min="0" step="any" class="form-control" value="{{ old('opening_qty') }}"></div>
        <div class="col-6"><label class="form-label small">Lokasi</label><select name="opening_location_id" class="form-select">@foreach($locations as $l)<option value="{{ $l->id }}" @selected($l->is_sales_location)>{{ $l->name }}</option>@endforeach</select></div>
        <div class="col-6"><label class="form-label small">No. batch</label><input name="opening_batch" class="form-control" value="{{ old('opening_batch') }}"></div>
        <div class="col-6"><label class="form-label small">Kedaluwarsa</label><input name="opening_expiry" type="date" class="form-control" value="{{ old('opening_expiry') }}"></div>
    </div></div>
    @endunless
</div>
</div>
<div class="d-flex justify-content-between">
    <a href="{{ $product->exists ? route('products.show', $product) : route('products.index') }}" class="btn btn-light">Batal</a>
    <div>@if($product->exists)<button type="button" class="btn btn-outline-danger me-1" onclick="document.getElementById('delForm').requestSubmit()">Hapus</button>@endif
    <button class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan Produk</button></div>
</div>
</form>
@if($product->exists)<form id="delForm" method="POST" action="{{ route('products.destroy', $product) }}" data-confirm="Arsipkan produk {{ $product->name }}? Riwayat transaksi tetap tersimpan.">@csrf @method('DELETE')</form>@endif
@endsection
@push('scripts')
<script>
const cat = document.getElementById('category'), sub = document.getElementById('subcategory');
function fillSub() {
  const opt = cat.selectedOptions[0], kids = opt && opt.dataset.children ? JSON.parse(opt.dataset.children) : [];
  sub.innerHTML = '<option value="">-</option>' + kids.map(k => `<option value="${k.id}">${$('<div>').text(k.name).html()}</option>`).join('');
  sub.value = sub.dataset.selected || ''; sub.dataset.selected = '';
}
cat.addEventListener('change', fillSub); fillSub();
function calc() {
  const b = +document.getElementById('buy').value, s = +document.getElementById('sell').value;
  document.getElementById('margin').textContent = s > 0 ? ((s - b) / s * 100).toFixed(1).replace('.', ',') + '%' : '-';
  document.getElementById('profit').textContent = rupiah(s - b);
  document.getElementById('belowCostBox').classList.toggle('d-none', !(s > 0 && s < b));
}
['buy', 'sell'].forEach(id => document.getElementById(id).addEventListener('input', calc)); calc();
document.getElementById('genBarcode').addEventListener('click', () => $.get(@json(route('products.generate-barcode'))).done(r => { document.getElementById('barcode').value = r.barcode; toast('success', 'Barcode dibuat'); }).fail(apiError));
document.getElementById('barcode').addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); }); // scanner mengirim Enter
</script>
@endpush
