@extends('layouts.app')
@section('title', 'Purchase Order')
@section('content')
<form class="filter-bar row g-2 align-items-end">
<div class="col-md-3"><select name="status" class="form-select form-select-sm"><option value="">Semua status</option>@foreach(['draft','pending_approval','approved','partially_received','received','rejected','cancelled'] as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{!! strip_tags(status_badge($s)) !!}</option>@endforeach</select></div>
<div class="col-md-3"><select name="supplier" class="form-select form-select-sm"><option value="">Semua supplier</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier')==$s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div class="col-md-3"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="No. PO"></div><div class="col-md-1"><button class="btn btn-sm btn-primary w-100"><i class="bi bi-search"></i></button></div>
<div class="col-md-2 text-end">@perm('purchase.order')<a href="{{ route('purchasing.orders.create') }}" class="btn btn-sm btn-primary w-100"><i class="bi bi-plus-lg"></i> Buat PO</a>@endperm</div></form>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>No. PO</th><th>Supplier</th><th>Tgl pesan</th><th>Estimasi tiba</th><th class="num">Item</th><th class="num">Total</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($orders as $o)<tr><td><a href="{{ route('purchasing.orders.show', $o) }}" class="fw-semibold">{{ $o->po_no }}</a><div class="small text-muted">{{ $o->creator->name }}</div></td><td>{{ $o->supplier->name }}</td><td class="small">{{ tgl($o->order_date) }}</td>
<td class="small {{ in_array($o->status, ['approved','partially_received']) && $o->expected_date?->isPast() ? 'text-danger fw-semibold' : '' }}">{{ tgl($o->expected_date) }}</td><td class="num">{{ $o->items_count }}</td><td class="num">{{ rupiah($o->total) }}</td><td>{!! status_badge($o->status) !!}</td>
<td>@if(in_array($o->status, ['approved','partially_received']))@perm('purchase.receive')<a href="{{ route('purchasing.receipts.create', $o) }}" class="btn btn-sm btn-success">Terima</a>@endperm @endif</td></tr>
@empty<tr><td colspan="8" class="empty-state">Belum ada PO.</td></tr>@endforelse</tbody></table></div><div class="card-footer bg-white">{{ $orders->links() }}</div></div>
@endsection
