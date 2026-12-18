@extends('layouts.app')
@section('title', 'Transfer Stok')
@section('content')
<div class="d-flex justify-content-end mb-3"><a href="{{ route('inventory.transfers.create') }}" class="btn btn-primary"><i class="bi bi-arrow-left-right me-1"></i>Transfer Baru</a></div>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>No.</th><th>Tanggal</th><th>Dari</th><th>Ke</th><th class="num">Item</th><th>Oleh</th><th>Catatan</th></tr></thead><tbody>
@forelse($transfers as $t)<tr><td><a href="{{ route('inventory.transfers.show', $t) }}">{{ $t->transfer_no }}</a></td><td class="small">{{ tgl($t->created_at, true) }}</td><td>{{ $t->fromLocation->name }}</td><td>{{ $t->toLocation->name }}</td><td class="num">{{ $t->items_count }}</td><td class="small">{{ $t->user->name }}</td><td class="small">{{ $t->notes }}</td></tr>
@empty<tr><td colspan="7" class="empty-state">Belum ada transfer.</td></tr>@endforelse</tbody></table></div><div class="card-footer bg-white">{{ $transfers->links() }}</div></div>
@endsection
