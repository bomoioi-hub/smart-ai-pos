@extends('layouts.app')
@section('title', 'Riwayat Transaksi')
@section('content')
<form class="filter-bar row g-2 align-items-end">
    <div class="col-md-2"><label class="form-label small">Dari</label><input type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Sampai</label><input type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm"></div>
    @if($cashiers->count())<div class="col-md-2"><label class="form-label small">Kasir</label><select name="cashier" class="form-select form-select-sm"><option value="">Semua</option>@foreach($cashiers as $c)<option value="{{ $c->id }}" @selected(request('cashier')==$c->id)>{{ $c->name }}</option>@endforeach</select></div>@endif
    <div class="col-md-2"><label class="form-label small">Status</label><select name="status" class="form-select form-select-sm"><option value="">Semua</option>@foreach(['completed' => 'Selesai', 'voided' => 'Void', 'partially_returned' => 'Retur sebagian', 'returned' => 'Diretur'] as $k => $l)<option value="{{ $k }}" @selected(request('status')===$k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label small">Pembayaran</label><select name="method" class="form-select form-select-sm"><option value="">Semua</option>@foreach(['cash','qris','debit','credit','transfer','ewallet'] as $m)<option value="{{ $m }}" @selected(request('method')===$m)>{{ payment_method_label($m) }}</option>@endforeach</select></div>
    <div class="col-md-2 d-flex gap-1"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="No. invoice / pelanggan"><button class="btn btn-sm btn-primary"><i class="bi bi-search"></i></button></div>
</form>
<div class="d-flex justify-content-between small text-muted mb-2"><span>{{ !request('from') && !request('to') && !request('q') && !request('shift') ? 'Menampilkan 7 hari terakhir.' : '' }}</span><span>{{ number_format($totals->c, 0, ',', '.') }} transaksi valid · total {{ rupiah($totals->t) }}</span></div>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Invoice</th><th>Waktu</th><th>Kasir</th><th>Pelanggan</th><th>Pembayaran</th><th class="num">Total</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($sales as $s)<tr><td><a href="{{ route('sales.show', $s) }}" class="fw-semibold text-decoration-none">{{ $s->invoice_no }}</a></td><td class="small">{{ tgl($s->created_at, true) }}</td><td class="small">{{ $s->user->name }}</td><td class="small">{{ $s->customer->name ?? 'Umum' }}</td>
<td class="small">{{ $s->payments->map(fn($p) => payment_method_label($p->method))->implode(' + ') }}</td><td class="num fw-semibold">{{ rupiah($s->total) }}</td><td>{!! status_badge($s->status) !!}</td>
<td class="text-end"><a href="{{ route('pos.receipt', $s) }}" target="_blank" class="btn btn-sm btn-light" title="Lihat struk"><i class="bi bi-receipt"></i></a></td></tr>
@empty<tr><td colspan="8" class="empty-state"><i class="bi bi-receipt"></i>Tidak ada transaksi.</td></tr>@endforelse</tbody></table></div><div class="card-footer bg-white">{{ $sales->links() }}</div></div>
@endsection
