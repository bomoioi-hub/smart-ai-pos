@extends('layouts.app')
@section('title', $customer->name)
@section('content')
<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="card stat-card"><div class="icon icon-teal"><i class="bi bi-star"></i></div><div><div class="label">Poin</div><div class="value">{{ number_format($customer->points, 0, ',', '.') }}</div><div class="sub">≈ {{ rupiah($customer->points * (float) setting('point_value', 100)) }}</div></div></div></div>
    <div class="col-md-3"><div class="card stat-card"><div class="icon icon-sky"><i class="bi bi-bag"></i></div><div><div class="label">Total belanja</div><div class="value">{{ rupiah($customer->total_spent) }}</div><div class="sub">{{ $sales->total() }} transaksi</div></div></div></div>
    <div class="col-md-6"><div class="card h-100"><div class="card-body small">{{ $customer->code }} @if($customer->is_member)· <span class="badge text-bg-primary">{{ ucfirst($customer->member_level) }}</span> {{ $customer->member_no }} sejak {{ tgl($customer->member_since) }}@endif<br>{{ $customer->phone }} · {{ $customer->email }}<br>{{ $customer->address }}
    @perm('customers.manage')<form method="POST" action="{{ route('customers.points', $customer) }}" class="row g-1 mt-2">@csrf<div class="col-3"><input name="points" type="number" class="form-control form-control-sm" placeholder="±poin" required></div><div class="col-6"><input name="reason" class="form-control form-control-sm" placeholder="Alasan penyesuaian" required></div><div class="col-3"><button class="btn btn-sm btn-light border w-100">Sesuaikan</button></div></form>@endperm
    </div></div></div>
</div>
<div class="row g-3">
<div class="col-lg-7"><div class="card"><div class="card-header">Riwayat belanja</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Invoice</th><th>Waktu</th><th>Kasir</th><th>Status</th><th class="num">Total</th><th class="num">Poin</th></tr></thead><tbody>
@foreach($sales as $s)<tr><td><a href="{{ route('sales.show', $s) }}">{{ $s->invoice_no }}</a></td><td class="small">{{ tgl($s->created_at, true) }}</td><td class="small">{{ $s->user->name }}</td><td>{!! status_badge($s->status) !!}</td><td class="num">{{ rupiah($s->total) }}</td><td class="num">+{{ $s->points_earned }}@if($s->points_redeemed) / -{{ $s->points_redeemed }}@endif</td></tr>@endforeach
</tbody></table></div><div class="card-footer bg-white">{{ $sales->links() }}</div></div></div>
<div class="col-lg-5"><div class="card mb-3"><div class="card-header">Produk favorit</div><ul class="list-group list-group-flush">@foreach($favorites as $f)<li class="list-group-item d-flex justify-content-between small"><span>{{ $f->product_name }}</span><span class="text-muted">{{ $f->n }}× beli</span></li>@endforeach</ul></div>
<div class="card"><div class="card-header">Mutasi poin</div><div class="table-responsive" style="max-height:320px"><table class="table table-sm mb-0"><tbody>@foreach($points as $p)<tr><td class="small">{{ tgl($p->created_at) }}</td><td class="small">{{ $p->description }}</td><td class="num {{ $p->points < 0 ? 'text-danger' : 'text-success' }}">{{ $p->points > 0 ? '+' : '' }}{{ $p->points }}</td><td class="num small text-muted">{{ $p->balance_after }}</td></tr>@endforeach</tbody></table></div></div></div>
</div>
@endsection
