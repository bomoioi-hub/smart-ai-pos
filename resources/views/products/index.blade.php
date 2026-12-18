@extends('layouts.app')
@section('title', 'Produk')
@section('content')
<div class="d-flex flex-wrap gap-2 justify-content-end mb-2">
    @perm('products.import')
    <button class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#importModal"><i class="bi bi-file-earmark-arrow-up me-1"></i>Import Excel</button>
    <a href="{{ route('products.export', request()->query()) }}" class="btn btn-light border"><i class="bi bi-file-earmark-excel me-1"></i>Export Excel</a>
    @endperm
    @perm('products.barcode')<a href="{{ route('products.barcodes') }}" class="btn btn-light border"><i class="bi bi-upc me-1"></i>Cetak Barcode</a>@endperm
    @perm('products.manage')<a href="{{ route('products.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Tambah Produk</a>@endperm
</div>
<form class="filter-bar row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small">Cari (nama / kode / scan barcode)</label><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Ketik atau scan…" autofocus></div>
    <div class="col-md-2"><label class="form-label small">Kategori</label><select name="category" class="form-select"><option value="">Semua</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category')==$c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label small">Supplier</label><select name="supplier" class="form-select"><option value="">Semua</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier')==$s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label small">Stok</label><select name="stock" class="form-select"><option value="">Semua</option><option value="low" @selected(request('stock')==='low')>Hampir habis</option><option value="out" @selected(request('stock')==='out')>Habis</option><option value="over" @selected(request('stock')==='over')>Berlebih</option></select></div>
    <div class="col-md-2"><label class="form-label small">Status</label><select name="status" class="form-select"><option value="">Semua</option><option value="active" @selected(request('status')==='active')>Aktif</option><option value="inactive" @selected(request('status')==='inactive')>Nonaktif</option></select></div>
    <div class="col-md-1"><button class="btn btn-primary w-100"><i class="bi bi-funnel"></i></button></div>
</form>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Produk</th><th>Kategori</th><th>Supplier</th><th class="num">Harga Beli</th><th class="num">Harga Jual</th><th class="num">Margin</th><th class="num">Stok</th><th>Status</th><th></th></tr></thead>
<tbody>
@forelse ($products as $p)
@php($st = $p->stock_status)
<tr>
    <td><div class="d-flex align-items-center gap-2">
        @if($p->image_url)<img src="{{ $p->image_url }}" style="width:38px;height:38px;object-fit:cover" class="rounded">@else<div class="rounded bg-light d-grid" style="width:38px;height:38px;place-items:center"><i class="bi bi-box text-muted"></i></div>@endif
        <div><a href="{{ route('products.show', $p) }}" class="fw-semibold text-decoration-none">{{ $p->name }}</a><div class="small text-muted">{{ $p->code }} · {{ $p->barcode ?: 'tanpa barcode' }}</div></div></div></td>
    <td class="small">{{ $p->category?->name }}<br><span class="text-muted">{{ $p->subcategory?->name }}</span></td>
    <td class="small">{{ $p->supplier?->name ?? '-' }}</td>
    <td class="num">{{ rupiah($p->purchase_price) }}</td>
    <td class="num fw-semibold">{{ rupiah($p->selling_price) }}@if($p->wholesale_price)<div class="small text-muted">grosir {{ rupiah($p->wholesale_price) }}</div>@endif</td>
    <td class="num {{ $p->margin_percent < 5 ? 'text-danger' : '' }}">{{ number_format($p->margin_percent, 1, ',', '.') }}%</td>
    <td class="num"><span class="badge {{ ['out' => 'text-bg-danger', 'low' => 'text-bg-warning', 'over' => 'text-bg-info', 'ok' => 'text-bg-light border'][$st] }}">{{ qty($p->stock) }} {{ $p->unit->symbol }}</span></td>
    <td>{!! $p->is_active ? '<span class="badge text-bg-success">Aktif</span>' : '<span class="badge text-bg-secondary">Nonaktif</span>' !!}</td>
    <td class="text-end text-nowrap">
        @perm('products.manage')<a href="{{ route('products.edit', $p) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>@endperm
        @perm('inventory.view')<a href="{{ route('inventory.card', $p) }}" class="btn btn-sm btn-light" title="Kartu stok"><i class="bi bi-journal-text"></i></a>@endperm
    </td>
</tr>
@empty
<tr><td colspan="9"><div class="empty-state"><i class="bi bi-box-seam"></i>Produk tidak ditemukan.</div></td></tr>
@endforelse
</tbody></table></div>
<div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2"><span class="small text-muted">{{ $products->total() }} produk</span>{{ $products->links() }}</div></div>

@perm('products.import')
<div class="modal fade" id="importModal" tabindex="-1"><div class="modal-dialog"><form method="POST" action="{{ route('products.import') }}" enctype="multipart/form-data" class="modal-content">@csrf
<div class="modal-header"><h5 class="modal-title">Import Produk dari Excel</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body">
    <ol class="small ps-3"><li>Unduh <a href="{{ route('products.import.template') }}">template import</a> (atau hasil Export).</li><li>Isi/ubah baris produk. Kode kosong = dibuat otomatis; kode/barcode yang sudah ada = diperbarui.</li><li>Unggah file .xlsx di bawah. Stok tidak diubah lewat import — gunakan Stok Masuk / Penerimaan.</li></ol>
    <input type="file" name="file" accept=".xlsx,.xls,.csv" class="form-control" required>
</div>
<div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Import</button></div>
</form></div></div>
@endperm
@endsection
