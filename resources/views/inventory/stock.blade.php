@extends('layouts.app')
@section('title', 'Stok & Kartu Stok')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <div class="small text-muted">Nilai persediaan (HPP rata-rata): <b class="text-dark">{{ rupiah($value) }}</b></div>
    <div class="d-flex gap-2"><a href="{{ route('inventory.movements') }}" class="btn btn-light border"><i class="bi bi-list-columns me-1"></i>Semua Pergerakan</a>
    @perm('inventory.adjust')<a href="{{ route('inventory.adjustments.create') }}" class="btn btn-primary"><i class="bi bi-plus-slash-minus me-1"></i>Stok Masuk/Keluar</a>@endperm</div>
</div>
<form class="filter-bar row g-2 align-items-end">
    <div class="col-md-5"><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama / kode / scan barcode"></div>
    <div class="col-md-3"><select name="category" class="form-select"><option value="">Semua kategori</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category')==$c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-md-3"><select name="status" class="form-select"><option value="">Semua status stok</option><option value="low" @selected(request('status')==='low')>Hampir habis (≤ minimum)</option><option value="out" @selected(request('status')==='out')>Habis</option><option value="over" @selected(request('status')==='over')>Berlebih (> maksimum)</option></select></div>
    <div class="col-md-1"><button class="btn btn-primary w-100"><i class="bi bi-funnel"></i></button></div>
</form>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Produk</th>@foreach($locations as $l)<th class="num">{{ $l->name }}</th>@endforeach<th class="num">Total</th><th class="num">Min / Maks</th><th class="num">Nilai</th><th></th></tr></thead><tbody>
@forelse($products as $p)
@php($st = $p->stock_status)
<tr><td><a href="{{ route('products.show', $p) }}" class="text-decoration-none fw-semibold">{{ $p->name }}</a><div class="small text-muted">{{ $p->code }} · {{ $p->storage_location }}</div></td>
@foreach($locations as $l)<td class="num">{{ qty($p->stocks->firstWhere('location_id', $l->id)->qty ?? 0) }}</td>@endforeach
<td class="num"><span class="badge {{ ['out' => 'text-bg-danger', 'low' => 'text-bg-warning', 'over' => 'text-bg-info', 'ok' => 'text-bg-light border'][$st] }} fs-6">{{ qty($p->stock) }}</span> <span class="small text-muted">{{ $p->unit->symbol }}</span></td>
<td class="num small">{{ qty($p->min_stock) }} / {{ qty($p->max_stock) }}</td><td class="num small">{{ rupiah(max(0, $p->stock) * $p->average_cost) }}</td>
<td class="text-end"><a href="{{ route('inventory.card', $p) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-journal-text"></i> Kartu</a></td></tr>
@empty<tr><td colspan="{{ 5 + $locations->count() }}" class="empty-state">Tidak ada produk.</td></tr>@endforelse
</tbody></table></div><div class="card-footer bg-white">{{ $products->links() }}</div></div>
@endsection
