@extends('layouts.app')
@section('title', 'Stok Masuk / Keluar')
@section('content')
<div class="d-flex flex-wrap gap-2 justify-content-between mb-3">
    <form><select name="type" class="form-select" onchange="this.form.submit()"><option value="">Semua jenis</option>@foreach($types as $k => $l)<option value="{{ $k }}" @selected(request('type')===$k)>{{ $l }}</option>@endforeach</select></form>
    <div class="d-flex flex-wrap gap-2">@foreach($types as $k => $l)<a href="{{ route('inventory.adjustments.create', ['type' => $k]) }}" class="btn {{ in_array($k, ['damaged','expired']) ? 'btn-outline-danger' : ($k === 'stock_in' ? 'btn-primary' : 'btn-light border') }}">+ {{ $l }}</a>@endforeach</div>
</div>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>No.</th><th>Tanggal</th><th>Jenis</th><th>Lokasi</th><th>Alasan</th><th class="num">Item</th><th>Oleh</th></tr></thead><tbody>
@forelse($adjustments as $a)<tr><td><a href="{{ route('inventory.adjustments.show', $a) }}">{{ $a->adjustment_no }}</a></td><td class="small">{{ tgl($a->created_at, true) }}</td><td><span class="badge {{ in_array($a->type, ['damaged','expired']) ? 'text-bg-danger' : 'text-bg-light border' }}">{{ $types[$a->type] }}</span></td><td class="small">{{ $a->location->name }}</td><td class="small">{{ $a->reason }}</td><td class="num">{{ $a->items_count }}</td><td class="small">{{ $a->user->name }}</td></tr>
@empty<tr><td colspan="7" class="empty-state">Belum ada data.</td></tr>@endforelse</tbody></table></div><div class="card-footer bg-white">{{ $adjustments->links() }}</div></div>
@endsection
