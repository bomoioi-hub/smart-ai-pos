@extends('layouts.app')
@section('title', $product->name)
@section('content')
@php($rec = $product->latestRecommendation)
<div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
    <div><span class="text-muted">{{ $product->code }}</span> · {!! $product->is_active ? '<span class="badge text-bg-success">Aktif</span>' : '<span class="badge text-bg-secondary">Nonaktif</span>' !!}
        @if($product->track_expiry)<span class="badge text-bg-warning">FEFO</span>@endif</div>
    <div class="d-flex gap-2">
        @perm('ai.view')<a href="{{ route('ai.product', $product) }}" class="btn btn-light border"><i class="bi bi-cpu me-1"></i>Prediksi AI</a>@endperm
        @perm('inventory.view')<a href="{{ route('inventory.card', $product) }}" class="btn btn-light border"><i class="bi bi-journal-text me-1"></i>Kartu Stok</a>@endperm
        @perm('products.barcode')<a href="{{ route('products.barcodes', ['ids' => [$product->id]]) }}" class="btn btn-light border"><i class="bi bi-upc me-1"></i>Cetak Label</a>@endperm
        @perm('products.manage')<a href="{{ route('products.edit', $product) }}" class="btn btn-primary"><i class="bi bi-pencil me-1"></i>Ubah</a>@endperm
    </div>
</div>
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card mb-3"><div class="card-body text-center">
            @if($product->image_url)<img src="{{ $product->image_url }}" class="img-fluid rounded mb-3" style="max-height:180px">@endif
            @if($product->barcode)<img src="{{ route('products.barcode.svg', $product) }}" alt="barcode" style="max-width:100%;height:60px"><div class="small font-monospace mt-1">{{ $product->barcode }}</div>@else<div class="text-muted small">Belum ada barcode</div>@endif
        </div></div>
        <div class="card"><div class="card-body"><dl class="list-kv mb-0 row">
            <dt class="col-5">Kategori</dt><dd class="col-7">{{ $product->category?->name }} / {{ $product->subcategory?->name ?? '-' }}</dd>
            <dt class="col-5">Merek</dt><dd class="col-7">{{ $product->brand?->name ?? '-' }}</dd>
            <dt class="col-5">Satuan</dt><dd class="col-7">{{ $product->unit->name }}</dd>
            <dt class="col-5">Supplier utama</dt><dd class="col-7">{{ $product->supplier?->name ?? '-' }}</dd>
            <dt class="col-5">Supplier lain</dt><dd class="col-7">{{ $product->suppliers->where('id', '!=', $product->supplier_id)->pluck('name')->implode(', ') ?: '-' }}</dd>
            <dt class="col-5">Lokasi rak</dt><dd class="col-7">{{ $product->storage_location ?? '-' }}</dd>
            <dt class="col-5">MOQ / Lead time</dt><dd class="col-7">{{ qty($product->min_order_qty) }} / {{ $product->lead_time_days ?? ($product->supplier?->lead_time_days.' (supplier)') }} hari</dd>
        </dl></div></div>
    </div>
    <div class="col-lg-8">
        <div class="row g-3 mb-3">
            <div class="col-sm-3"><div class="card stat-card"><div><div class="label">Harga jual</div><div class="value fs-5">{{ rupiah($product->selling_price) }}</div><div class="sub">@if($product->wholesale_price)Grosir {{ rupiah($product->wholesale_price) }} ≥{{ qty($product->wholesale_min_qty) }}@else&nbsp;@endif</div></div></div></div>
            <div class="col-sm-3"><div class="card stat-card"><div><div class="label">Harga beli / HPP</div><div class="value fs-5">{{ rupiah($product->purchase_price) }}</div><div class="sub">HPP rata-rata {{ rupiah($product->average_cost) }}</div></div></div></div>
            <div class="col-sm-3"><div class="card stat-card"><div><div class="label">Margin</div><div class="value fs-5">{{ number_format($product->margin_percent, 1, ',', '.') }}%</div><div class="sub">Terjual 30 hr: {{ qty($sales30) }}</div></div></div></div>
            <div class="col-sm-3"><div class="card stat-card"><div><div class="label">Stok total</div><div class="value fs-5">{{ qty($product->stock) }} {{ $product->unit->symbol }}</div><div class="sub">Min {{ qty($product->min_stock) }} · Maks {{ qty($product->max_stock) }}</div></div></div></div>
        </div>
        @if($rec)
        <div class="alert {{ $rec->stockout_risk ? 'alert-danger' : 'alert-info' }} d-flex gap-3 align-items-start"><i class="bi bi-cpu fs-4"></i><div class="small">
            <b>Prediksi AI ({{ tgl($rec->generated_at, true) }}, model {{ $rec->model_type }}):</b> permintaan 7/14/30 hari ≈ {{ qty($rec->forecast_7d) }} / {{ qty($rec->forecast_14d) }} / {{ qty($rec->forecast_30d) }}.
            Reorder point {{ qty($rec->reorder_point) }}, safety stock {{ qty($rec->safety_stock) }}. Rekomendasi pesan: <b>{{ qty($rec->recommended_qty) }}</b>.</div></div>
        @endif
        <div class="card mb-3"><div class="card-header">Stok per lokasi</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Lokasi</th><th class="num">Stok</th></tr></thead><tbody>
            @forelse($product->stocks as $s)<tr><td>{{ $s->location->name }}</td><td class="num">{{ qty($s->qty) }}</td></tr>@empty<tr><td colspan="2" class="text-muted">Belum ada stok.</td></tr>@endforelse
        </tbody></table></div></div>
        <div class="card mb-3"><div class="card-header">Batch aktif (urutan FEFO)</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Batch</th><th>Lokasi</th><th>Diterima</th><th>Kedaluwarsa</th><th class="num">Sisa</th><th class="num">Harga pokok</th></tr></thead><tbody>
            @forelse($batches as $b)
            @php($days = $b->expiry_date ? now()->startOfDay()->diffInDays($b->expiry_date, false) : null)
            <tr><td class="small">{{ $b->batch_no }}</td><td class="small">{{ $b->location->name }}</td><td class="small">{{ tgl($b->received_at) }}</td>
                <td>@if($b->expiry_date)<span class="{{ $days < 0 ? 'text-danger fw-bold' : ($days <= 30 ? 'text-warning fw-semibold' : '') }}">{{ tgl($b->expiry_date) }}</span> <span class="small text-muted">({{ $days < 0 ? 'lewat '.abs($days) : $days }} hari)</span>@else - @endif</td>
                <td class="num">{{ qty($b->qty_remaining) }}</td><td class="num">{{ rupiah($b->unit_cost) }}</td></tr>
            @empty<tr><td colspan="6" class="text-muted">Tidak ada batch berstok.</td></tr>@endforelse
        </tbody></table></div></div>
        <div class="card"><div class="card-header d-flex justify-content-between"><span>Pergerakan stok terakhir</span>@perm('inventory.view')<a class="small" href="{{ route('inventory.card', $product) }}">Kartu stok lengkap</a>@endperm</div>
            <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Waktu</th><th>Jenis</th><th>Referensi</th><th class="num">Qty</th><th class="num">Saldo</th><th>Oleh</th></tr></thead><tbody>
            @foreach($movements as $m)<tr><td class="small">{{ tgl($m->created_at, true) }}</td><td class="small">{{ movement_type_label($m->type) }}</td><td class="small">{{ $m->reference_no }}</td>
                <td class="num {{ $m->qty < 0 ? 'text-danger' : 'text-success' }}">{{ $m->qty > 0 ? '+' : '' }}{{ qty($m->qty) }}</td><td class="num">{{ qty($m->stock_after) }}</td><td class="small">{{ $m->user->name ?? 'sistem' }}</td></tr>@endforeach
            </tbody></table></div></div>
    </div>
</div>
@endsection
