@extends('layouts.app')
@section('title', 'Shift & Kas')
@section('content')
@if($current)<div class="alert alert-info d-flex justify-content-between align-items-center"><span>Anda memiliki kas terbuka <b>{{ $current->code }}</b> sejak {{ tgl($current->opened_at, true) }}.</span><a href="{{ route('shifts.show', $current) }}" class="btn btn-sm btn-primary">Lihat / Tutup</a></div>@endif
<form class="filter-bar row g-2 align-items-end"><div class="col-md-3"><label class="form-label small">Dari</label><input type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm"></div>
<div class="col-md-3"><label class="form-label small">Sampai</label><input type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm"></div>
<div class="col-md-3"><label class="form-label small">Status</label><select name="status" class="form-select form-select-sm"><option value="">Semua</option><option value="open" @selected(request('status')==='open')>Buka</option><option value="closed" @selected(request('status')==='closed')>Tutup</option></select></div>
<div class="col-md-3"><button class="btn btn-sm btn-primary w-100">Filter</button></div></form>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Shift</th><th>Kasir</th><th>Buka</th><th>Tutup</th><th class="num">Modal</th><th class="num">Sistem</th><th class="num">Fisik</th><th class="num">Selisih</th><th>Status</th></tr></thead><tbody>
@forelse($shifts as $s)<tr><td><a href="{{ route('shifts.show', $s) }}">{{ $s->code }}</a><div class="small text-muted">{{ $s->register_name }}</div></td><td>{{ $s->user->name }}</td><td class="small">{{ tgl($s->opened_at, true) }}</td><td class="small">{{ $s->closed_at ? tgl($s->closed_at, true) : '-' }}</td>
<td class="num">{{ rupiah($s->opening_balance) }}</td><td class="num">{{ $s->expected_cash !== null ? rupiah($s->expected_cash) : '-' }}</td><td class="num">{{ $s->actual_cash !== null ? rupiah($s->actual_cash) : '-' }}</td>
<td class="num {{ $s->difference < 0 ? 'text-danger fw-semibold' : ($s->difference > 0 ? 'text-warning' : '') }}">{{ $s->difference !== null ? rupiah($s->difference) : '-' }}</td><td>{!! status_badge($s->status) !!}</td></tr>
@empty<tr><td colspan="9" class="empty-state">Belum ada shift.</td></tr>@endforelse</tbody></table></div><div class="card-footer bg-white">{{ $shifts->links() }}</div></div>
@endsection
