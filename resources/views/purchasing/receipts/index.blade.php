@extends('layouts.app')
@section('title', 'Penerimaan Barang')
@section('content')
@if($pending->count())<div class="card mb-3"><div class="card-header">PO menunggu penerimaan ({{ $pending->count() }})</div><div class="table-responsive"><table class="table table-sm align-middle mb-0"><tbody>
@foreach($pending as $o)<tr><td><a href="{{ route('purchasing.orders.show', $o) }}">{{ $o->po_no }}</a></td><td>{{ $o->supplier->name }}</td><td class="small {{ $o->expected_date?->isPast() ? 'text-danger' : '' }}">tiba {{ tgl($o->expected_date) }}</td><td>{!! status_badge($o->status) !!}</td><td class="num">{{ rupiah($o->total) }}</td>
<td class="text-end">@perm('purchase.receive')<a href="{{ route('purchasing.receipts.create', $o) }}" class="btn btn-sm btn-success">Terima</a>@endperm</td></tr>@endforeach</tbody></table></div></div>@endif
<div class="card"><div class="card-header">Riwayat penerimaan</div><div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>No.</th><th>Tanggal</th><th>PO</th><th>Supplier</th><th>Surat jalan</th><th class="num">Item</th><th class="num">Nilai</th><th>Penerima</th></tr></thead><tbody>
@forelse($receipts as $r)<tr><td><a href="{{ route('purchasing.receipts.show', $r) }}">{{ $r->receipt_no }}</a></td><td class="small">{{ tgl($r->received_date) }}</td><td class="small">{{ $r->order->po_no }}</td><td>{{ $r->supplier->name }}</td><td class="small">{{ $r->supplier_delivery_no }}</td><td class="num">{{ $r->items_count }}</td><td class="num">{{ rupiah($r->total) }}</td><td class="small">{{ $r->receiver->name }}</td></tr>
@empty<tr><td colspan="8" class="empty-state">Belum ada penerimaan.</td></tr>@endforelse</tbody></table></div><div class="card-footer bg-white">{{ $receipts->links() }}</div></div>
@endsection
