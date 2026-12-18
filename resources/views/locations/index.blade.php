@extends('layouts.app')
@section('title', 'Lokasi / Gudang')
@section('content')
<div class="row g-3"><div class="col-lg-8"><div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
<thead><tr><th>Kode</th><th>Nama</th><th>Tipe</th><th class="num">SKU berstok</th><th class="num">Nilai stok</th><th>Status</th><th></th></tr></thead><tbody>
@foreach ($locations as $l)
<tr><td><code>{{ $l->code }}</code></td><td>{{ $l->name }} @if($l->is_sales_location)<span class="badge text-bg-primary ms-1">Lokasi kasir</span>@endif</td><td>{{ $l->type === 'store' ? 'Toko' : 'Gudang' }}</td>
<td class="num">{{ $l->sku }}</td><td class="num">{{ rupiah($l->stock_value) }}</td><td>{!! $l->is_active ? '<span class="badge text-bg-success">Aktif</span>' : '<span class="badge text-bg-secondary">Nonaktif</span>' !!}</td>
<td><button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#edit{{ $l->id }}"><i class="bi bi-pencil"></i></button></td></tr>
<tr class="collapse" id="edit{{ $l->id }}"><td colspan="7"><form method="POST" action="{{ route('locations.update', $l) }}" class="row g-2 align-items-end">@csrf @method('PUT')
    <div class="col-md-2"><input name="code" value="{{ $l->code }}" class="form-control form-control-sm"></div><div class="col-md-3"><input name="name" value="{{ $l->name }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><select name="type" class="form-select form-select-sm"><option value="store" @selected($l->type==='store')>Toko</option><option value="warehouse" @selected($l->type==='warehouse')>Gudang</option></select></div>
    <div class="col-md-2 small"><label><input type="checkbox" name="is_sales_location" value="1" @checked($l->is_sales_location)> Lokasi kasir</label><br><label><input type="checkbox" name="is_active" value="1" @checked($l->is_active)> Aktif</label></div>
    <div class="col-md-2"><button class="btn btn-sm btn-primary">Simpan</button></div></form></td></tr>
@endforeach
</tbody></table></div></div></div>
<div class="col-lg-4"><form method="POST" action="{{ route('locations.store') }}" class="card">@csrf<div class="card-header">Tambah Lokasi</div><div class="card-body">
    <div class="mb-2"><label class="form-label">Kode</label><input name="code" class="form-control" required></div>
    <div class="mb-2"><label class="form-label">Nama</label><input name="name" class="form-control" required></div>
    <div class="mb-2"><label class="form-label">Tipe</label><select name="type" class="form-select"><option value="warehouse">Gudang</option><option value="store">Toko</option></select></div>
    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="is_sales_location" value="1" id="isl"><label class="form-check-label" for="isl">Jadikan lokasi yang dipotong kasir</label></div>
    <input type="hidden" name="is_active" value="1"><button class="btn btn-primary w-100">Tambah</button></div></form>
<div class="alert alert-info small mt-3">Penjualan kasir selalu memotong stok di <b>lokasi kasir</b>. Gunakan Transfer Stok untuk memindahkan barang dari gudang ke area penjualan.</div></div></div>
@endsection
