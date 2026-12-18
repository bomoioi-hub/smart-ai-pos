@extends('layouts.app')
@section('title', 'Retur Supplier '.$ret->return_no)
@section('content')
<div class="card mb-3"><div class="card-body small">{{ $ret->supplier->name }} · {{ tgl($ret->return_date) }} · {{ $ret->location->name }} · {{ $ret->user->name }}<br>Alasan: {{ $ret->reason }}@if($ret->invoice)<br>Dipotongkan dari invoice <a href="{{ route('purchasing.invoices.show', $ret->invoice) }}">{{ $ret->invoice->invoice_no }}</a>@endif</div></div>
<div class="card"><table class="table mb-0"><thead><tr><th>Produk</th><th class="num">Qty</th><th class="num">Harga</th><th class="num">Subtotal</th></tr></thead><tbody>@foreach($ret->items as $i)<tr><td>{{ $i->product->name }}</td><td class="num">{{ qty($i->qty) }} {{ $i->product->unit->symbol }}</td><td class="num">{{ rupiah($i->unit_cost) }}</td><td class="num">{{ rupiah($i->subtotal) }}</td></tr>@endforeach
<tr class="fw-bold"><td colspan="3">Total</td><td class="num">{{ rupiah($ret->total) }}</td></tr></tbody></table></div>
<button onclick="window.print()" class="btn btn-light border mt-3 no-print"><i class="bi bi-printer me-1"></i>Cetak Nota Retur</button>
@endsection
