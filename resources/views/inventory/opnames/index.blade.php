@extends('layouts.app')
@section('title', 'Stock Opname')
@section('content')
<div class="row g-3">
<div class="col-lg-8"><div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>No.</th><th>Lokasi</th><th>Dibuat</th><th class="num">Item</th><th>Status</th><th>Selesai</th></tr></thead><tbody>
@forelse($opnames as $o)<tr><td><a href="{{ route('inventory.opnames.show', $o) }}">{{ $o->opname_no }}</a></td><td>{{ $o->location->name }}</td><td class="small">{{ tgl($o->created_at, true) }} · {{ $o->user->name }}</td><td class="num">{{ $o->items_count }}</td><td>{!! status_badge($o->status) !!}</td><td class="small">{{ $o->completed_at ? tgl($o->completed_at, true) : '' }}</td></tr>
@empty<tr><td colspan="6" class="empty-state">Belum ada stock opname.</td></tr>@endforelse</tbody></table></div><div class="card-footer bg-white">{{ $opnames->links() }}</div></div></div>
<div class="col-lg-4"><form method="POST" action="{{ route('inventory.opnames.store') }}" class="card">@csrf<div class="card-header">Mulai Stock Opname</div><div class="card-body">
<div class="mb-2"><label class="form-label">Lokasi</label><select name="location_id" class="form-select">@foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></div>
<div class="mb-2"><label class="form-label">Kategori (opsional, untuk opname bertahap)</label><select name="category_id" class="form-select"><option value="">Semua produk</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
<div class="mb-3"><label class="form-label">Catatan</label><input name="notes" class="form-control"></div><button class="btn btn-primary w-100">Buat Lembar Hitung</button></div></form>
<div class="alert alert-info small mt-3"><b>Tips:</b> lakukan hitung fisik segera setelah lembar dibuat atau di luar jam operasional. Penjualan yang terjadi setelah lembar dibuat otomatis diperhitungkan saat opname diselesaikan.</div></div>
</div>
@endsection
