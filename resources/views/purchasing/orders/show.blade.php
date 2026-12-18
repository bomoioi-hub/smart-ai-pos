@extends('layouts.app')
@section('title', 'Purchase Order '.$po->po_no)
@section('content')
@php($me = auth()->user())
<div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><div>{!! status_badge($po->status) !!} <span class="ms-2">{{ $po->supplier->name }}</span> @if($po->request)<span class="small text-muted">· dari <a href="{{ route('purchasing.requests.show', $po->request) }}">{{ $po->request->request_no }}</a></span>@endif</div>
<div class="d-flex flex-wrap gap-2"><a href="{{ route('purchasing.orders.print', $po) }}" target="_blank" class="btn btn-light border"><i class="bi bi-printer me-1"></i>Cetak PO</a>
@if(in_array($po->status, ['draft','rejected']))@perm('purchase.order')<form method="POST" action="{{ route('purchasing.orders.submit', $po) }}">@csrf<button class="btn btn-primary">Ajukan Persetujuan</button></form>@endperm @endif
@if($po->status === 'pending_approval')@perm('purchase.approve')
<form method="POST" action="{{ route('purchasing.orders.decide', $po) }}" class="d-flex gap-1">@csrf<input name="reason" class="form-control form-control-sm" placeholder="Alasan bila ditolak"><button name="decision" value="reject" class="btn btn-outline-danger">Tolak</button>
<button name="decision" value="approve" class="btn btn-success" @disabled($po->created_by === $me->id && !$me->isSuperAdmin()) title="{{ $po->created_by === $me->id ? 'Pembuat PO tidak boleh menyetujui sendiri' : '' }}">Setujui</button></form>@endperm @endif
@if(in_array($po->status, ['approved','partially_received']))@perm('purchase.receive')<a href="{{ route('purchasing.receipts.create', $po) }}" class="btn btn-success"><i class="bi bi-box-arrow-in-down me-1"></i>Terima Barang</a>@endperm @endif
@if(in_array($po->status, ['draft','pending_approval','approved','rejected']))@perm('purchase.order')<button class="btn btn-outline-secondary" onclick="cancelPo()">Batalkan</button>@endperm @endif
</div></div>
@if($po->rejection_reason)<div class="alert alert-danger">Ditolak oleh {{ $po->approver?->name }}: {{ $po->rejection_reason }}</div>@endif
<div class="row g-3 mb-3"><div class="col-md-8"><div class="card h-100"><div class="card-body row small">
<div class="col-md-3"><span class="text-muted">Tgl pesan</span><br>{{ tgl($po->order_date) }}</div><div class="col-md-3"><span class="text-muted">Estimasi tiba</span><br>{{ tgl($po->expected_date) }}</div><div class="col-md-3"><span class="text-muted">Diterima di</span><br>{{ $po->location->name }}</div>
<div class="col-md-3"><span class="text-muted">Dibuat / disetujui</span><br>{{ $po->creator->name }}@if($po->approver && $po->status !== 'rejected') / {{ $po->approver->name }}@endif</div>
@if($po->notes)<div class="col-12 mt-2">{!! nl2br(e($po->notes)) !!}</div>@endif</div></div></div>
<div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="d-flex justify-content-between"><span>Subtotal</span><span>{{ rupiah($po->subtotal) }}</span></div><div class="d-flex justify-content-between"><span>Diskon</span><span>−{{ rupiah($po->discount) }}</span></div><div class="d-flex justify-content-between"><span>Pajak</span><span>{{ rupiah($po->tax) }}</span></div><div class="d-flex justify-content-between fw-bold fs-5"><span>Total</span><span>{{ rupiah($po->total) }}</span></div></div></div></div></div>
<div class="card mb-3"><div class="card-header">Pencocokan PO vs barang diterima</div><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Produk</th><th class="num">Dipesan</th><th class="num">Diterima</th><th class="num">Sisa</th><th style="width:160px">Progres</th><th class="num">Harga</th><th class="num">Subtotal</th></tr></thead><tbody>
@foreach($po->items as $i)@php($pct = $i->qty_ordered > 0 ? min(100, $i->qty_received / $i->qty_ordered * 100) : 0)
<tr><td>{{ $i->product->name }}</td><td class="num">{{ qty($i->qty_ordered) }} {{ $i->product->unit->symbol }}</td><td class="num">{{ qty($i->qty_received) }}</td><td class="num {{ $i->qty_ordered - $i->qty_received > 0 ? 'text-warning fw-semibold' : '' }}">{{ qty(max(0, $i->qty_ordered - $i->qty_received)) }}</td>
<td><div class="progress" style="height:8px"><div class="progress-bar {{ $pct >= 100 ? 'bg-success' : 'bg-warning' }}" style="width:{{ $pct }}%"></div></div></td><td class="num">{{ rupiah($i->unit_cost) }}</td><td class="num">{{ rupiah($i->subtotal) }}</td></tr>@endforeach</tbody></table></div></div>
@if($po->receipts->count())<div class="card"><div class="card-header">Penerimaan & invoice</div><div class="card-body small">@foreach($po->receipts as $r)<div><a href="{{ route('purchasing.receipts.show', $r) }}">{{ $r->receipt_no }}</a> · {{ tgl($r->received_date) }} · {{ rupiah($r->total) }}</div>@endforeach
@foreach($po->invoices as $inv)<div>Invoice <a href="{{ route('purchasing.invoices.show', $inv) }}">{{ $inv->invoice_no }}</a> {!! status_badge($inv->status) !!}</div>@endforeach</div></div>@endif
<form method="POST" action="{{ route('purchasing.orders.cancel', $po) }}" id="cancelForm">@csrf<input type="hidden" name="reason" id="cancelReason"></form>
@endsection
@push('scripts')<script>function cancelPo(){ Swal.fire({ title: 'Batalkan PO?', input: 'text', inputLabel: 'Alasan pembatalan', showCancelButton: true, preConfirm: v => v || Swal.showValidationMessage('Alasan wajib diisi') }).then(r => { if (r.isConfirmed) { cancelReason.value = r.value; cancelForm.submit(); } }); }</script>@endpush
