@extends('layouts.app')
@section('title', $adj->adjustment_no)
@section('content')
<div class="card mb-3"><div class="card-body row small"><div class="col-md-3"><span class="text-muted">Jenis</span><br><b>{{ $types[$adj->type] }}</b></div><div class="col-md-3"><span class="text-muted">Lokasi</span><br>{{ $adj->location->name }}</div><div class="col-md-3"><span class="text-muted">Waktu / oleh</span><br>{{ tgl($adj->created_at, true) }} · {{ $adj->user->name }}</div><div class="col-md-3"><span class="text-muted">Alasan</span><br>{{ $adj->reason }}</div></div></div>
<div class="card"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Produk</th><th class="num">Qty</th><th>Batch</th><th>Kedaluwarsa</th><th class="num">Harga pokok</th><th class="num">Nilai</th><th>Catatan</th></tr></thead><tbody>
@foreach($adj->items as $i)<tr><td>{{ $i->product->name }}</td><td class="num {{ $i->qty < 0 ? 'text-danger' : 'text-success' }}">{{ $i->qty > 0 ? '+' : '' }}{{ qty($i->qty) }} {{ $i->product->unit->symbol }}</td><td class="small">{{ $i->batch_no }}</td><td class="small">{{ $i->expiry_date ? tgl($i->expiry_date) : '' }}</td><td class="num">{{ rupiah($i->unit_cost) }}</td><td class="num">{{ rupiah($i->qty * $i->unit_cost) }}</td><td class="small">{{ $i->notes }}</td></tr>@endforeach
</tbody></table></div></div>
<button onclick="window.print()" class="btn btn-light border mt-3 no-print"><i class="bi bi-printer me-1"></i>Cetak</button>
@endsection
