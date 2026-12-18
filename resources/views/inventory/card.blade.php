@extends('layouts.app')
@section('title', 'Kartu Stok — '.$product->name)
@section('content')
<form class="filter-bar row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small">Dari</label><input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm"></div>
    <div class="col-md-3"><label class="form-label small">Sampai</label><input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm"></div>
    <div class="col-md-3"><label class="form-label small">Lokasi</label><select name="location" class="form-select form-select-sm"><option value="">Semua lokasi</option>@foreach($locations as $l)<option value="{{ $l->id }}" @selected(request('location')==$l->id)>{{ $l->name }}</option>@endforeach</select></div>
    <div class="col-md-3 d-flex gap-1"><button class="btn btn-sm btn-primary flex-fill">Tampilkan</button><button name="export" value="xlsx" class="btn btn-sm btn-light border" title="Export Excel"><i class="bi bi-file-earmark-excel"></i></button><button type="button" onclick="window.print()" class="btn btn-sm btn-light border"><i class="bi bi-printer"></i></button></div>
</form>
<div class="row g-2 mb-3">
    <div class="col-6 col-md-2"><div class="card p-2 text-center"><div class="small text-muted">Saldo awal</div><div class="fw-bold">{{ qty($opening) }}</div></div></div>
    @foreach($summary as $type => $total)<div class="col-6 col-md-2"><div class="card p-2 text-center"><div class="small text-muted">{{ movement_type_label($type) }}</div><div class="fw-bold {{ $total < 0 ? 'text-danger' : 'text-success' }}">{{ $total > 0 ? '+' : '' }}{{ qty($total) }}</div></div></div>@endforeach
    <div class="col-6 col-md-2"><div class="card p-2 text-center border-primary"><div class="small text-muted">Saldo akhir</div><div class="fw-bold">{{ qty($opening + $summary->sum()) }} {{ $product->unit->symbol }}</div></div></div>
</div>
<div class="card"><div class="table-responsive"><table class="table table-sm table-hover mb-0"><thead><tr><th>Waktu</th><th>Jenis</th><th>Referensi</th><th>Lokasi</th><th>Batch</th><th class="num">Masuk</th><th class="num">Keluar</th><th class="num">Saldo</th><th>Pengguna</th><th>Catatan</th></tr></thead><tbody>
@php($run = $runStart)
<tr class="table-light"><td colspan="7" class="fw-semibold">Saldo sebelumnya</td><td class="num fw-semibold">{{ qty($run) }}</td><td colspan="2"></td></tr>
@forelse($movements as $m)@php($run += $m->qty)
<tr><td class="small text-nowrap">{{ tgl($m->created_at, true) }}</td><td class="small">{{ movement_type_label($m->type) }}</td>
<td class="small">@if($m->reference_type === 'sale')<a href="{{ route('sales.show', $m->reference_id) }}">{{ $m->reference_no }}</a>@else{{ $m->reference_no }}@endif</td><td class="small">{{ $m->location->name }}</td><td class="small text-muted">{{ $m->batch?->batch_no }}</td>
<td class="num text-success">{{ $m->qty > 0 ? qty($m->qty) : '' }}</td><td class="num text-danger">{{ $m->qty < 0 ? qty(-$m->qty) : '' }}</td><td class="num fw-semibold">{{ qty($run) }}</td><td class="small">{{ $m->user->name ?? 'sistem' }}</td><td class="small text-muted">{{ $m->notes }}</td></tr>
@empty<tr><td colspan="10" class="empty-state">Tidak ada pergerakan pada periode ini.</td></tr>@endforelse
</tbody></table></div><div class="card-footer bg-white">{{ $movements->links() }}</div></div>
@endsection
