@extends('layouts.app')
@section('title', 'Riwayat Pergerakan Stok')
@section('content')
<form class="filter-bar row g-2 align-items-end">
    <div class="col-md-2"><label class="form-label small">Dari</label><input type="date" name="from" value="{{ request('from', now()->subDays(7)->toDateString()) }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Sampai</label><input type="date" name="to" value="{{ request('to', now()->toDateString()) }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Jenis</label><select name="type" class="form-select form-select-sm"><option value="">Semua</option>@foreach(['opening','purchase_receipt','sale','sale_void','sale_return','adjustment_in','adjustment_out','opname','transfer_in','transfer_out','damaged','expired','supplier_return'] as $t)<option value="{{ $t }}" @selected(request('type')===$t)>{{ movement_type_label($t) }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label small">Lokasi</label><select name="location" class="form-select form-select-sm"><option value="">Semua</option>@foreach($locations as $l)<option value="{{ $l->id }}" @selected(request('location')==$l->id)>{{ $l->name }}</option>@endforeach</select></div>
    <div class="col-md-4 d-flex gap-1"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Produk / no. referensi"><button class="btn btn-sm btn-primary"><i class="bi bi-search"></i></button></div>
</form>
<div class="card"><div class="table-responsive"><table class="table table-sm table-hover mb-0"><thead><tr><th>Waktu</th><th>Produk</th><th>Jenis</th><th>Referensi</th><th>Lokasi</th><th class="num">Qty</th><th class="num">Sebelum</th><th class="num">Sesudah</th><th>Pengguna</th></tr></thead><tbody>
@foreach($movements as $m)<tr><td class="small text-nowrap">{{ tgl($m->created_at, true) }}</td><td class="small"><a href="{{ route('inventory.card', $m->product_id) }}">{{ $m->product->name }}</a></td><td class="small">{{ movement_type_label($m->type) }}</td><td class="small">{{ $m->reference_no }}</td><td class="small">{{ $m->location->name }}</td>
<td class="num {{ $m->qty < 0 ? 'text-danger' : 'text-success' }}">{{ $m->qty > 0 ? '+' : '' }}{{ qty($m->qty) }}</td><td class="num small">{{ qty($m->stock_before) }}</td><td class="num small">{{ qty($m->stock_after) }}</td><td class="small">{{ $m->user->name ?? 'sistem' }}</td></tr>@endforeach
</tbody></table></div><div class="card-footer bg-white">{{ $movements->links() }}</div></div>
@endsection
