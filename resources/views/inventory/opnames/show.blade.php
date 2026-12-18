@extends('layouts.app')
@section('title', 'Stock Opname '.$opname->opname_no)
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>{!! status_badge($opname->status) !!} <span class="ms-2">{{ $opname->location->name }} · {{ tgl($opname->created_at, true) }}</span>
        <div class="progress mt-2" style="width:320px;height:8px"><div class="progress-bar bg-primary" style="width:{{ $progress['total'] ? $progress['filled'] / $progress['total'] * 100 : 0 }}%"></div></div>
        <div class="small text-muted">{{ $progress['filled'] }} / {{ $progress['total'] }} dihitung · {{ $progress['diff'] }} selisih</div></div>
    <div class="d-flex gap-2"><a href="{{ route('inventory.opnames.print', $opname) }}" target="_blank" class="btn btn-light border"><i class="bi bi-printer me-1"></i>Cetak Lembar Hitung</a>
    @if($opname->status === 'draft')
        <form method="POST" action="{{ route('inventory.opnames.cancel', $opname) }}" data-confirm="Batalkan opname ini?">@csrf<button class="btn btn-outline-secondary">Batalkan</button></form>
        <form method="POST" action="{{ route('inventory.opnames.complete', $opname) }}" data-confirm="Selesaikan opname? Stok sistem akan disesuaikan dengan hasil hitung fisik ({{ $progress['filled'] }} produk). Produk yang belum dihitung tidak diubah.">@csrf<button class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>Selesaikan & Sesuaikan Stok</button></form>
    @endif</div>
</div>
<form class="filter-bar row g-2"><div class="col-md-6"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Cari / scan barcode untuk langsung ke produk"></div>
<div class="col-md-4"><select name="filter" class="form-select form-select-sm"><option value="">Semua</option><option value="empty" @selected(request('filter')==='empty')>Belum dihitung</option><option value="diff" @selected(request('filter')==='diff')>Ada selisih</option></select></div><div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div></form>
<form method="POST" action="{{ route('inventory.opnames.update', $opname) }}">@csrf @method('PUT')
<div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Rak</th><th>Produk</th><th class="num">Stok sistem</th><th style="width:140px">Stok fisik</th><th class="num">Selisih</th><th>Catatan</th></tr></thead><tbody>
@foreach($items as $it)<tr><td class="small text-muted">{{ $it->product->storage_location }}</td><td>{{ $it->product->name }}<div class="small text-muted">{{ $it->product->barcode }}</div></td><td class="num">{{ qty($it->system_qty) }} {{ $it->product->unit->symbol }}</td>
<td><input type="number" step="any" min="0" name="counts[{{ $it->id }}][physical_qty]" value="{{ $it->physical_qty !== null ? (float) $it->physical_qty : '' }}" class="form-control form-control-sm cnt" data-sys="{{ (float) $it->system_qty }}" @disabled($opname->status !== 'draft')></td>
<td class="num diff {{ $it->difference < 0 ? 'text-danger' : ($it->difference > 0 ? 'text-success' : '') }}">{{ $it->difference !== null ? ($it->difference > 0 ? '+' : '').qty($it->difference) : '' }}</td>
<td><input name="counts[{{ $it->id }}][notes]" value="{{ $it->notes }}" class="form-control form-control-sm" @disabled($opname->status !== 'draft')></td></tr>@endforeach
</tbody></table></div><div class="card-footer bg-white d-flex justify-content-between align-items-center">{{ $items->links() }}@if($opname->status === 'draft')<button class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan Hasil Hitung Halaman Ini</button>@endif</div></div>
</form>
@endsection
@push('scripts')<script>$('.cnt').on('input', function () { const d = this.value === '' ? null : (+this.value - +this.dataset.sys); const td = $(this).closest('tr').find('.diff'); td.text(d === null ? '' : (d > 0 ? '+' : '') + fmtQty(d)).toggleClass('text-danger', d < 0).toggleClass('text-success', d > 0); });</script>@endpush
