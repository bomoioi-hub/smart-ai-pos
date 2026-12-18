@extends('layouts.app')
@section('title', 'Invoice '.$inv->invoice_no)
@section('content')
@php($left = $inv->total - $inv->paid_amount - $inv->return_credit)
<div class="row g-3">
<div class="col-lg-7"><div class="card mb-3"><div class="card-body"><div class="d-flex justify-content-between"><div><b>{{ $inv->supplier->name }}</b><div class="small text-muted">No. supplier: {{ $inv->supplier_invoice_no ?: '-' }} · PO <a href="{{ route('purchasing.orders.show', $inv->order) }}">{{ $inv->order?->po_no }}</a> · GRN <a href="{{ route('purchasing.receipts.show', $inv->receipt) }}">{{ $inv->receipt?->receipt_no }}</a></div></div><div>{!! status_badge($inv->status) !!}</div></div>
<table class="table table-sm mt-3 mb-0"><tr><td>Tanggal invoice</td><td class="num">{{ tgl($inv->invoice_date) }}</td></tr><tr><td>Jatuh tempo</td><td class="num {{ $left > 0 && $inv->due_date->isPast() ? 'text-danger fw-bold' : '' }}">{{ tgl($inv->due_date) }}</td></tr>
<tr><td>Total</td><td class="num">{{ rupiah($inv->total) }}</td></tr><tr><td>Dibayar</td><td class="num">{{ rupiah($inv->paid_amount) }}</td></tr><tr><td>Kredit retur</td><td class="num">{{ rupiah($inv->return_credit) }}</td></tr><tr class="fw-bold fs-5"><td>Sisa tagihan</td><td class="num">{{ rupiah($left) }}</td></tr></table></div></div>
<div class="card"><div class="card-header">Riwayat pembayaran</div><table class="table table-sm mb-0"><thead><tr><th>No.</th><th>Tanggal</th><th>Metode</th><th>Ref.</th><th class="num">Nominal</th><th>Oleh</th></tr></thead><tbody>
@forelse($inv->payments as $p)<tr><td>{{ $p->payment_no }}</td><td>{{ tgl($p->payment_date) }}</td><td>{{ payment_method_label($p->method) }}</td><td class="small">{{ $p->reference }}</td><td class="num">{{ rupiah($p->amount) }}</td><td class="small">{{ $p->user->name }}</td></tr>@empty<tr><td colspan="6" class="text-muted">Belum ada pembayaran.</td></tr>@endforelse</tbody></table></div></div>
<div class="col-lg-5">@if($left > 0)<form method="POST" action="{{ route('purchasing.invoices.pay', $inv) }}" class="card" data-confirm="Catat pembayaran ke supplier?">@csrf<div class="card-header">Catat Pembayaran</div><div class="card-body row g-2">
<div class="col-6"><label class="form-label small">Nominal</label><input name="amount" type="number" min="1" max="{{ $left }}" value="{{ (float) $left }}" class="form-control" required></div>
<div class="col-6"><label class="form-label small">Tanggal</label><input name="payment_date" type="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="form-control" required></div>
<div class="col-6"><label class="form-label small">Metode</label><select name="method" class="form-select"><option value="transfer">Transfer Bank</option><option value="cash">Tunai</option><option value="giro">Giro</option><option value="other">Lainnya</option></select></div>
<div class="col-6"><label class="form-label small">Referensi</label><input name="reference" class="form-control" placeholder="no. bukti transfer"></div>
<div class="col-12"><button class="btn btn-primary w-100">Simpan Pembayaran</button></div></div></form>@else<div class="alert alert-success">Invoice sudah lunas.</div>@endif</div>
</div>
@endsection
