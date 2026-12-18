@extends('layouts.app')
@section('title', $transfer->transfer_no)
@section('content')
<div class="card mb-3"><div class="card-body small">{{ $transfer->fromLocation->name }} <i class="bi bi-arrow-right mx-2"></i> {{ $transfer->toLocation->name }} · {{ tgl($transfer->created_at, true) }} · {{ $transfer->user->name }}<br>{{ $transfer->notes }}</div></div>
<div class="card"><table class="table mb-0"><thead><tr><th>Produk</th><th class="num">Jumlah</th></tr></thead><tbody>@foreach($transfer->items as $i)<tr><td>{{ $i->product->name }}</td><td class="num">{{ qty($i->qty) }} {{ $i->product->unit->symbol }}</td></tr>@endforeach</tbody></table></div>
<button onclick="window.print()" class="btn btn-light border mt-3 no-print"><i class="bi bi-printer me-1"></i>Cetak Surat Jalan Internal</button>
@endsection
