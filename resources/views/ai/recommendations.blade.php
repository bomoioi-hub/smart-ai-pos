@extends('layouts.app')
@section('title', 'Rekomendasi Pembelian AI')
@section('content')
<div class="alert alert-info small"><i class="bi bi-shield-check me-1"></i>AI <b>tidak</b> melakukan pembelian otomatis. Pilih produk, sesuaikan jumlah, lalu buat Purchase Request — pembelian tetap harus disetujui Manajer. Rumus: <b>ROP = permintaan selama lead time + safety stock</b>; jumlah pesan = kebutuhan (lead time + periode review {{ setting('ai_review_period') }} hari) + safety stock − (stok + barang dalam perjalanan), disesuaikan MOQ.</div>
<form class="filter-bar row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small">Tampilkan</label><select name="filter" class="form-select form-select-sm"><option value="">Semua produk</option>@foreach(['order' => 'Perlu dipesan', 'risk' => 'Berisiko kehabisan', 'overstock' => 'Overstock', 'fast' => 'Fast moving', 'medium' => 'Medium', 'slow' => 'Slow moving', 'dead' => 'Tidak terjual 30 hari', 'up' => 'Tren meningkat'] as $k => $l)<option value="{{ $k }}" @selected(request('filter')===$k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small">Supplier</label><select name="supplier" class="form-select form-select-sm"><option value="">Semua</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier')==$s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small">Kategori</label><select name="category" class="form-select form-select-sm"><option value="">Semua</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category')==$c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-md-1"><button class="btn btn-sm btn-primary w-100"><i class="bi bi-funnel"></i></button></div>
    <div class="col-md-2 text-end"><a href="{{ route('ai.export') }}" class="btn btn-sm btn-light border w-100"><i class="bi bi-file-earmark-excel"></i> Export</a></div>
</form>
@if(!$latest)<div class="card"><div class="empty-state"><i class="bi bi-cpu"></i>Belum ada prediksi. @if(config('smartmart.ai.enabled'))Jalankan Train Model di Dashboard AI.@else Impor hasil AI dari komputer lokal (mode hosting).@endif</div></div>@else
<form method="POST" action="{{ route('ai.to-request') }}">@csrf
<div class="card"><div class="card-header d-flex justify-content-between align-items-center"><span>{{ $recs->count() }} produk · diperbarui {{ tgl($latest, true) }}</span>
    @perm('purchase.request')<button class="btn btn-sm btn-primary"><i class="bi bi-clipboard-plus me-1"></i>Buat Purchase Request dari yang dipilih</button>@endperm</div>
<div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0"><thead><tr><th><input type="checkbox" class="form-check-input" id="all"></th><th>Produk</th><th>Model</th><th class="num">Prediksi 7/14/30 hr</th><th class="num">Stok</th><th class="num">Dlm jalan</th><th class="num">Lead</th><th class="num">Safety</th><th class="num">ROP</th><th class="num">Tercukupi</th><th style="width:110px">Pesan</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($recs as $i => $r)
<tr class="{{ $r->stockout_risk ? 'table-danger' : '' }}">
<td><input type="checkbox" class="form-check-input pick" name="items[{{ $i }}][selected]" value="1" @checked($r->recommended_qty > 0)><input type="hidden" name="items[{{ $i }}][product_id]" value="{{ $r->product_id }}"><input type="hidden" name="items[{{ $i }}][ai_qty]" value="{{ (float) $r->recommended_qty }}"></td>
<td><a href="{{ route('ai.product', $r->product_id) }}" class="fw-semibold text-decoration-none">{{ $r->product->name }}</a><div class="small text-muted">{{ $r->product->supplier?->name }}</div></td>
<td class="small">{{ $labels[$r->model_type] ?? $r->model_type }}@if($r->data_quality !== 'ok')<br><span class="badge text-bg-warning">data {{ $r->data_quality === 'limited' ? 'terbatas' : 'kurang' }}</span>@endif</td>
<td class="num small">{{ qty(round($r->forecast_7d)) }} / {{ qty(round($r->forecast_14d)) }} / {{ qty(round($r->forecast_30d)) }}</td>
<td class="num">{{ qty($r->stock_on_hand) }}</td><td class="num">{{ qty($r->on_order_qty) }}</td><td class="num">{{ $r->lead_time_days }} hr</td><td class="num">{{ qty(round($r->safety_stock, 1)) }}</td><td class="num">{{ qty(round($r->reorder_point, 1)) }}</td>
<td class="num">{{ $r->days_of_cover !== null ? number_format($r->days_of_cover, 1, ',', '.').' hr' : '-' }}</td>
<td><div class="input-group input-group-sm"><input type="number" min="0" step="any" name="items[{{ $i }}][qty]" value="{{ (float) $r->recommended_qty }}" class="form-control form-control-sm"><span class="input-group-text">{{ $r->product->unit->symbol }}</span></div></td>
<td class="small text-nowrap">@if($r->stockout_risk)<span class="badge text-bg-danger">risiko habis</span>@endif @if($r->overstock)<span class="badge text-bg-warning">overstock</span>@endif
    <span class="badge text-bg-light border">{{ ['fast' => 'fast', 'medium' => 'medium', 'slow' => 'slow', 'dead' => 'tidak laku'][$r->movement_class] ?? '-' }}</span>
    @if($r->trend === 'up')<i class="bi bi-arrow-up-right text-success" title="Tren naik {{ $r->trend_pct }}%"></i>@elseif($r->trend === 'down')<i class="bi bi-arrow-down-right text-danger" title="Tren turun {{ $r->trend_pct }}%"></i>@endif</td>
<td><button type="button" class="btn btn-sm btn-light" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-content="{{ $r->explanation }}"><i class="bi bi-question-circle"></i></button></td></tr>
@empty<tr><td colspan="13" class="empty-state">Tidak ada produk pada filter ini.</td></tr>@endforelse
</tbody></table></div></div></form>@endif
@endsection
@push('scripts')<script>document.querySelectorAll('[data-bs-toggle=popover]').forEach(el => new bootstrap.Popover(el)); $('#all').on('change', function () { $('.pick').prop('checked', this.checked); });</script>@endpush
