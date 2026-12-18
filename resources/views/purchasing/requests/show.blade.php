@extends('layouts.app')
@section('title', 'Purchase Request '.$pr->request_no)
@section('content')
<div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><div>{!! status_badge($pr->status) !!} @if($pr->source==='ai')<span class="badge text-bg-info"><i class="bi bi-cpu"></i> dari rekomendasi AI</span>@endif <span class="ms-2 small text-muted">{{ $pr->requester->name }} · {{ tgl($pr->created_at, true) }}</span></div>
<div class="d-flex gap-2">
@if($pr->status === 'draft')@perm('purchase.request')<form method="POST" action="{{ route('purchasing.requests.submit', $pr) }}">@csrf<button class="btn btn-primary">Ajukan ke Manajer</button></form>@endperm @endif
@if($pr->status === 'submitted')@perm('purchase.approve')
<form method="POST" action="{{ route('purchasing.requests.decide', $pr) }}" class="d-flex gap-1">@csrf<input name="reason" class="form-control form-control-sm" placeholder="Alasan (bila ditolak)"><button name="decision" value="reject" class="btn btn-outline-danger">Tolak</button><button name="decision" value="approve" class="btn btn-success">Setujui</button></form>@endperm @endif
@if($pr->status === 'approved')@perm('purchase.order')<form method="POST" action="{{ route('purchasing.requests.convert', $pr) }}" class="d-flex gap-1">@csrf<select name="location_id" class="form-select form-select-sm">@foreach($locations as $l)<option value="{{ $l->id }}" @selected($l->type==='warehouse')>Terima di {{ $l->name }}</option>@endforeach</select><button class="btn btn-primary text-nowrap">Buat PO per Supplier</button></form>@endperm @endif
</div></div>
@if($pr->rejection_reason)<div class="alert alert-danger">Ditolak: {{ $pr->rejection_reason }}</div>@endif
@if($pr->notes)<div class="alert alert-light border small">{{ $pr->notes }}</div>@endif
<div class="card"><table class="table mb-0"><thead><tr><th>Produk</th><th>Supplier</th><th class="num">Stok</th><th class="num">Rekomendasi AI</th><th class="num">Diminta</th><th class="num">Est. harga</th><th class="num">Est. nilai</th><th>Catatan</th></tr></thead><tbody>
@foreach($pr->items as $i)<tr><td>{{ $i->product->name }}</td><td class="small">{{ $i->supplier->name ?? '-' }}</td><td class="num">{{ qty($i->product->stock) }}</td><td class="num">{{ $i->ai_recommended_qty !== null ? qty($i->ai_recommended_qty) : '-' }}</td><td class="num fw-semibold">{{ qty($i->qty) }} {{ $i->product->unit->symbol }}</td><td class="num">{{ rupiah($i->estimated_price) }}</td><td class="num">{{ rupiah($i->qty * $i->estimated_price) }}</td><td class="small">{{ $i->notes }}</td></tr>@endforeach
<tr class="fw-bold"><td colspan="6">Estimasi total</td><td class="num">{{ rupiah($pr->items->sum(fn($i) => $i->qty * $i->estimated_price)) }}</td><td></td></tr></tbody></table></div>
@if($pr->purchaseOrders->count())<div class="card mt-3"><div class="card-header">PO yang dibuat</div><div class="card-body">@foreach($pr->purchaseOrders as $po)<a href="{{ route('purchasing.orders.show', $po) }}" class="me-3">{{ $po->po_no }}</a>@endforeach</div></div>@endif
@endsection
