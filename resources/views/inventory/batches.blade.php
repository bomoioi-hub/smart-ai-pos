@extends('layouts.app')
@section('title', 'Batch & Kedaluwarsa')
@section('content')
<div class="row g-3 mb-3">
    <div class="col-md-4"><a href="?expired=1" class="text-decoration-none text-reset"><div class="card stat-card"><div class="icon icon-rose"><i class="bi bi-calendar-x"></i></div><div><div class="label">Batch sudah kedaluwarsa</div><div class="value">{{ $stats['expired'] }}</div><div class="sub">Nilai {{ rupiah($stats['expired_value']) }}</div></div></div></a></div>
    <div class="col-md-4"><a href="?expiry=30" class="text-decoration-none text-reset"><div class="card stat-card"><div class="icon icon-amber"><i class="bi bi-hourglass-split"></i></div><div><div class="label">Kedaluwarsa ≤ 30 hari</div><div class="value">{{ $stats['d30'] }}</div><div class="sub">Prioritaskan penjualan (FEFO)</div></div></div></a></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body small">Kasir otomatis menjual batch dengan tanggal kedaluwarsa paling dekat lebih dulu (<b>FEFO</b>). Batch yang sudah lewat tanggal sebaiknya dikeluarkan lewat menu <b>Barang Kedaluwarsa</b>.</div></div></div>
</div>
<form class="filter-bar row g-2 align-items-end">
    <div class="col-md-4"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Produk / no. batch"></div>
    <div class="col-md-3"><select name="location" class="form-select form-select-sm"><option value="">Semua lokasi</option>@foreach($locations as $l)<option value="{{ $l->id }}" @selected(request('location')==$l->id)>{{ $l->name }}</option>@endforeach</select></div>
    <div class="col-md-3"><select name="expiry" class="form-select form-select-sm"><option value="">Semua batch berstok</option>@foreach([7, 30, 60, 90] as $d)<option value="{{ $d }}" @selected(request('expiry')==$d)>Kedaluwarsa ≤ {{ $d }} hari</option>@endforeach</select></div>
    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
</form>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Produk</th><th>Batch</th><th>Lokasi</th><th>Diterima</th><th>Kedaluwarsa</th><th class="num">Sisa</th><th class="num">Nilai</th><th></th></tr></thead><tbody>
@forelse($batches as $b)
@php($days = $b->expiry_date ? now()->startOfDay()->diffInDays($b->expiry_date, false) : null)
<tr class="{{ $days !== null && $days < 0 ? 'table-danger' : ($days !== null && $days <= 30 ? 'table-warning' : '') }}"><td><a href="{{ route('products.show', $b->product_id) }}">{{ $b->product->name }}</a></td><td class="small">{{ $b->batch_no }}</td><td class="small">{{ $b->location->name }}</td><td class="small">{{ tgl($b->received_at) }}</td>
<td>{{ $b->expiry_date ? tgl($b->expiry_date) : '-' }} @if($days !== null)<span class="small">({{ $days < 0 ? 'lewat '.abs($days).' hari' : $days.' hari lagi' }})</span>@endif</td>
<td class="num">{{ qty($b->qty_remaining) }} {{ $b->product->unit->symbol }}</td><td class="num">{{ rupiah($b->qty_remaining * $b->unit_cost) }}</td>
<td>@perm('inventory.adjust')@if($days !== null && $days <= 30)<a href="{{ route('inventory.adjustments.create', ['type' => 'expired', 'batch' => $b->id, 'product' => $b->product_id, 'location' => $b->location_id]) }}" class="btn btn-sm btn-outline-danger">Keluarkan</a>@endif @endperm</td></tr>
@empty<tr><td colspan="8" class="empty-state">Tidak ada batch.</td></tr>@endforelse
</tbody></table></div><div class="card-footer bg-white">{{ $batches->links() }}</div></div>
@endsection
