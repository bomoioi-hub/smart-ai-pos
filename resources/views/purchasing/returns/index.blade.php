@extends('layouts.app')
@section('title', 'Retur Supplier')
@section('content')
<div class="d-flex justify-content-end mb-3"><a href="{{ route('purchasing.returns.create') }}" class="btn btn-primary"><i class="bi bi-arrow-return-left me-1"></i>Buat Retur</a></div>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>No.</th><th>Tanggal</th><th>Supplier</th><th>Lokasi</th><th class="num">Item</th><th class="num">Nilai</th><th>Alasan</th><th>Oleh</th></tr></thead><tbody>
@forelse($returns as $r)<tr><td><a href="{{ route('purchasing.returns.show', $r) }}">{{ $r->return_no }}</a></td><td class="small">{{ tgl($r->return_date) }}</td><td>{{ $r->supplier->name }}</td><td class="small">{{ $r->location->name }}</td><td class="num">{{ $r->items_count }}</td><td class="num">{{ rupiah($r->total) }}</td><td class="small">{{ $r->reason }}</td><td class="small">{{ $r->user->name }}</td></tr>
@empty<tr><td colspan="8" class="empty-state">Belum ada retur supplier.</td></tr>@endforelse</tbody></table></div><div class="card-footer bg-white">{{ $returns->links() }}</div></div>
@endsection
