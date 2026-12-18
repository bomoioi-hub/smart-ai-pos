@extends('layouts.app')
@section('title', 'Penerimaan '.$receipt->receipt_no)
@section('content')
<div class="card mb-3"><div class="card-body row small"><div class="col-md-3"><span class="text-muted">PO</span><br><a href="{{ route('purchasing.orders.show', $receipt->order) }}">{{ $receipt->order->po_no }}</a></div><div class="col-md-3"><span class="text-muted">Supplier</span><br>{{ $receipt->supplier->name }}</div>
<div class="col-md-3"><span class="text-muted">Tanggal · lokasi</span><br>{{ tgl($receipt->received_date) }} · {{ $receipt->location->name }}</div><div class="col-md-3"><span class="text-muted">Surat jalan · penerima</span><br>{{ $receipt->supplier_delivery_no ?: '-' }} · {{ $receipt->receiver->name }}</div>
@if($receipt->invoice)<div class="col-12 mt-2">Invoice: <a href="{{ route('purchasing.invoices.show', $receipt->invoice) }}">{{ $receipt->invoice->invoice_no }}</a> {!! status_badge($receipt->invoice->status) !!} · jatuh tempo {{ tgl($receipt->invoice->due_date) }}</div>@endif</div></div>
<div class="card"><table class="table mb-0"><thead><tr><th>Produk</th><th class="num">Diterima</th><th class="num">Ditolak</th><th>Batch</th><th>Kedaluwarsa</th><th class="num">Harga</th><th class="num">Nilai</th></tr></thead><tbody>
@foreach($receipt->items as $i)<tr><td>{{ $i->product->name }}</td><td class="num">{{ qty($i->qty_received) }} {{ $i->product->unit->symbol }}</td><td class="num {{ $i->qty_rejected > 0 ? 'text-danger' : '' }}">{{ qty($i->qty_rejected) }}</td><td class="small">{{ $i->batch_no }}</td><td class="small">{{ $i->expiry_date ? tgl($i->expiry_date) : '-' }}</td><td class="num">{{ rupiah($i->unit_cost) }}</td><td class="num">{{ rupiah($i->qty_received * $i->unit_cost) }}</td></tr>@endforeach
<tr class="fw-bold"><td colspan="6">Total</td><td class="num">{{ rupiah($receipt->total) }}</td></tr></tbody></table></div>
<button onclick="window.print()" class="btn btn-light border mt-3 no-print"><i class="bi bi-printer me-1"></i>Cetak Bukti Terima</button>
@endsection
