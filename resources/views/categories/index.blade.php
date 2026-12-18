@extends('layouts.app')
@section('title', 'Kategori, Merek & Satuan')
@section('content')
@php($tab = request('tab', 'categories'))
<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link {{ $tab==='categories'?'active':'' }}" href="?tab=categories">Kategori & Subkategori</a></li>
    <li class="nav-item"><a class="nav-link {{ $tab==='brands'?'active':'' }}" href="?tab=brands">Merek</a></li>
    <li class="nav-item"><a class="nav-link {{ $tab==='units'?'active':'' }}" href="?tab=units">Satuan</a></li>
</ul>
@if($tab === 'categories')
<div class="row g-3"><div class="col-lg-8">
@foreach($categories as $c)
<div class="card mb-2"><div class="card-header d-flex justify-content-between align-items-center">
    <span><code class="me-2">{{ $c->code }}</code>{{ $c->name }} @unless($c->is_active)<span class="badge text-bg-secondary">nonaktif</span>@endunless <span class="badge text-bg-light border ms-1">{{ $c->products_count }} produk</span></span>
    <span class="text-nowrap"><button class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#ec{{ $c->id }}"><i class="bi bi-pencil"></i></button>
    <form method="POST" action="{{ route('categories.destroy', $c) }}" class="d-inline" data-confirm="Hapus kategori {{ $c->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="bi bi-trash"></i></button></form></span></div>
    <div class="collapse" id="ec{{ $c->id }}"><form method="POST" action="{{ route('categories.update', $c) }}" class="card-body row g-2 border-bottom">@csrf @method('PUT')
        <div class="col-3"><input name="code" value="{{ $c->code }}" class="form-control form-control-sm"></div><div class="col-5"><input name="name" value="{{ $c->name }}" class="form-control form-control-sm"></div>
        <div class="col-2 small"><label><input type="checkbox" name="is_active" value="1" @checked($c->is_active)> aktif</label></div><div class="col-2"><button class="btn btn-sm btn-primary w-100">Simpan</button></div></form></div>
    <div class="card-body py-2">@forelse($c->children as $s)
        <span class="badge rounded-pill text-bg-light border me-1 mb-1 fw-normal">{{ $s->name }} <span class="text-muted">({{ \App\Models\Product::where('subcategory_id', $s->id)->count() }})</span>
            <form method="POST" action="{{ route('categories.destroy', $s) }}" class="d-inline" data-confirm="Hapus subkategori {{ $s->name }}?">@csrf @method('DELETE')<button class="btn btn-link btn-sm p-0 ms-1 text-danger" style="font-size:.7rem"><i class="bi bi-x-lg"></i></button></form></span>
    @empty<span class="small text-muted">Belum ada subkategori.</span>@endforelse</div>
</div>
@endforeach
</div>
<div class="col-lg-4"><form method="POST" action="{{ route('categories.store') }}" class="card">@csrf<div class="card-header">Tambah Kategori / Subkategori</div><div class="card-body">
    <div class="mb-2"><label class="form-label">Induk</label><select name="parent_id" class="form-select"><option value="">— Kategori utama —</option>@foreach($categories as $c)<option value="{{ $c->id }}">Sub dari: {{ $c->name }}</option>@endforeach</select></div>
    <div class="mb-2"><label class="form-label">Kode</label><input name="code" class="form-control" required></div>
    <div class="mb-3"><label class="form-label">Nama</label><input name="name" class="form-control" required></div>
    <button class="btn btn-primary w-100">Tambah</button></div></form></div></div>
@elseif($tab === 'brands')
<div class="row g-3"><div class="col-lg-8"><div class="card"><table class="table datatable mb-0"><thead><tr><th>Merek</th><th class="num">Produk</th><th></th></tr></thead><tbody>
@foreach($brands as $b)<tr><td><form method="POST" action="{{ route('brands.update', $b) }}" class="d-flex gap-2">@csrf @method('PUT')<input name="name" value="{{ $b->name }}" class="form-control form-control-sm"><button class="btn btn-sm btn-light">Simpan</button></form></td>
<td class="num">{{ $b->products_count }}</td><td class="text-end"><form method="POST" action="{{ route('brands.destroy', $b) }}" data-confirm="Hapus merek?">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="bi bi-trash"></i></button></form></td></tr>@endforeach
</tbody></table></div></div>
<div class="col-lg-4"><form method="POST" action="{{ route('brands.store') }}" class="card">@csrf<div class="card-header">Tambah Merek</div><div class="card-body"><input name="name" class="form-control mb-2" required><button class="btn btn-primary w-100">Tambah</button></div></form></div></div>
@else
<div class="row g-3"><div class="col-lg-8"><div class="card"><table class="table mb-0"><thead><tr><th>Satuan</th><th>Simbol</th><th>Desimal</th><th></th></tr></thead><tbody>
@foreach($units as $u)<tr>
<td><input form="uf{{ $u->id }}" name="name" value="{{ $u->name }}" class="form-control form-control-sm"></td><td><input form="uf{{ $u->id }}" name="symbol" value="{{ $u->symbol }}" class="form-control form-control-sm"></td>
<td><input form="uf{{ $u->id }}" type="checkbox" name="allow_decimal" value="1" class="form-check-input" @checked($u->allow_decimal)></td><td class="text-end text-nowrap">
<form id="uf{{ $u->id }}" method="POST" action="{{ route('units.update', $u) }}" class="d-inline">@csrf @method('PUT')<button class="btn btn-sm btn-light">Simpan</button></form>
<form method="POST" action="{{ route('units.destroy', $u) }}" class="d-inline" data-confirm="Hapus satuan?">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="bi bi-trash"></i></button></form></td></tr>@endforeach
</tbody></table></div></div>
<div class="col-lg-4"><form method="POST" action="{{ route('units.store') }}" class="card">@csrf<div class="card-header">Tambah Satuan</div><div class="card-body">
<input name="name" class="form-control mb-2" placeholder="Nama (mis. Kilogram)" required><input name="symbol" class="form-control mb-2" placeholder="Simbol (kg)" required>
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="allow_decimal" value="1" id="ad"><label class="form-check-label" for="ad">Boleh jumlah desimal (barang timbang)</label></div>
<button class="btn btn-primary w-100">Tambah</button></div></form></div></div>
@endif
@endsection
