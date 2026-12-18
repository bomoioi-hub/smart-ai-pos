@extends('layouts.app')
@section('title', $supplier->name)
@section('content')
<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="card stat-card"><div class="icon icon-rose"><i class="bi bi-wallet2"></i></div><div><div class="label">Saldo utang</div><div class="value">{{ rupiah($supplier->balance) }}</div><div class="sub text-danger">Jatuh tempo lewat {{ rupiah($stats['overdue']) }}</div></div></div></div>
    <div class="col-md-3"><div class="card stat-card"><div class="icon icon-teal"><i class="bi bi-bag-check"></i></div><div><div class="label">Pembelian 12 bulan</div><div class="value">{{ rupiah($stats['purchased_12m']) }}</div><div class="sub">{{ $stats['po_count'] }} PO total</div></div></div></div>
    <div class="col-md-6"><div class="card h-100"><div class="card-body small"><b>{{ $supplier->code }}</b> · {{ $supplier->contact_person }} · {{ $supplier->phone }} · {{ $supplier->email }}<br>{{ $supplier->address }}<br>Lead time {{ $supplier->lead_time_days }} hari · termin {{ $supplier->payment_term_days }} hari</div></div></div>
</div>
<div class="row g-3">
<div class="col-lg-6"><div class="card mb-3"><div class="card-header">Tagihan belum lunas</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Invoice</th><th>Jatuh tempo</th><th class="num">Sisa</th><th></th></tr></thead><tbody>
@forelse($invoices as $i)<tr><td>{{ $i->invoice_no }}</td><td class="{{ $i->due_date->isPast() ? 'text-danger' : '' }}">{{ tgl($i->due_date) }}</td><td class="num">{{ rupiah($i->total - $i->paid_amount - $i->return_credit) }}</td>
<td>@perm('purchase.invoice')<a href="{{ route('purchasing.invoices.show', $i) }}" class="btn btn-sm btn-light">Bayar</a>@endperm</td></tr>@empty<tr><td colspan="4" class="text-muted">Tidak ada tagihan.</td></tr>@endforelse</tbody></table></div></div>
<div class="card"><div class="card-header">Riwayat pembelian (PO terakhir)</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>PO</th><th>Tanggal</th><th>Status</th><th class="num">Total</th></tr></thead><tbody>
@foreach($orders as $o)<tr><td><a href="{{ route('purchasing.orders.show', $o) }}">{{ $o->po_no }}</a></td><td>{{ tgl($o->order_date) }}</td><td>{!! status_badge($o->status) !!}</td><td class="num">{{ rupiah($o->total) }}</td></tr>@endforeach</tbody></table></div></div></div>
<div class="col-lg-6"><div class="card"><div class="card-header">Produk yang disediakan ({{ $supplier->products->count() }})</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Produk</th><th class="num">Harga beli</th><th class="num">Stok</th></tr></thead><tbody>
@foreach($supplier->products as $p)<tr><td><a href="{{ route('products.show', $p) }}">{{ $p->name }}</a></td><td class="num">{{ rupiah($p->purchase_price) }}</td><td class="num">{{ qty($p->stock) }} {{ $p->unit->symbol }}</td></tr>@endforeach</tbody></table></div></div></div>
</div>
@endsection
