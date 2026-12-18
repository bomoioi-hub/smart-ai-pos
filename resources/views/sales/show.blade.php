@extends('layouts.app')
@section('title', 'Transaksi '.$sale->invoice_no)
@section('content')
@php($needAuth = setting('void_requires_authorization') == '1' && !auth()->user()->hasPermission('pos.authorize'))
<div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
    <div>{!! status_badge($sale->status) !!} <span class="ms-2 text-muted">{{ tgl($sale->created_at, true) }} · {{ $sale->user->name }} · shift {{ $sale->shift->code }}</span></div>
    <div class="d-flex gap-2">
        @perm('pos.reprint')<div class="btn-group"><form method="POST" action="{{ route('sales.reprint', $sale) }}" target="_blank" class="d-inline" data-no-loading="1">@csrf<button class="btn btn-light border"><i class="bi bi-printer me-1"></i>Cetak Ulang</button></form>
            <button class="btn btn-light border dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown"></button><ul class="dropdown-menu">
            <li><form method="POST" action="{{ route('sales.reprint', $sale) }}?width=58" target="_blank" data-no-loading="1">@csrf<button class="dropdown-item">Struk 58 mm</button></form></li>
            <li><form method="POST" action="{{ route('sales.reprint', $sale) }}?width=80" target="_blank" data-no-loading="1">@csrf<button class="dropdown-item">Struk 80 mm</button></form></li></ul></div>@endperm
        @if(in_array($sale->status, ['completed', 'partially_returned']))
            @perm('pos.refund')<a href="{{ route('sales.return', $sale) }}" class="btn btn-outline-warning"><i class="bi bi-arrow-return-left me-1"></i>Retur / Refund</a>@endperm
        @endif
        @if($sale->status === 'completed' && $sale->shift->status === 'open')
            @perm('pos.void')<button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#voidModal"><i class="bi bi-x-octagon me-1"></i>Void</button>@endperm
        @endif
    </div>
</div>
@if($sale->status === 'voided')<div class="alert alert-danger">Di-void {{ tgl($sale->voided_at, true) }} oleh {{ $sale->voider->name ?? '-' }}@if($sale->voidAuthorizer) (otorisasi {{ $sale->voidAuthorizer->name }})@endif. Alasan: {{ $sale->void_reason }}</div>@endif
<div class="row g-3">
<div class="col-lg-8"><div class="card"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Produk</th><th class="num">Qty</th><th class="num">Harga</th><th class="num">Promo</th><th class="num">Diskon</th><th class="num">Subtotal</th><th class="num">Diretur</th></tr></thead><tbody>
@foreach($sale->items as $it)<tr><td>{{ $it->product_name }}<div class="small text-muted">{{ $it->barcode }} @if($it->price_type==='wholesale')· grosir @endif @if($it->promotion)· {{ $it->promotion->name }}@endif</div></td><td class="num">{{ qty($it->qty) }}</td><td class="num">{{ rupiah($it->unit_price) }}</td>
<td class="num text-success">{{ $it->promo_discount > 0 ? '−'.rupiah($it->promo_discount) : '' }}</td><td class="num text-success">{{ $it->discount_amount > 0 ? '−'.rupiah($it->discount_amount) : '' }}</td><td class="num fw-semibold">{{ rupiah($it->line_total) }}</td><td class="num">{{ $it->returned_qty > 0 ? qty($it->returned_qty) : '' }}</td></tr>@endforeach
</tbody></table></div></div>
@if($sale->returns->count())<div class="card mt-3"><div class="card-header">Riwayat retur</div><div class="card-body small">@foreach($sale->returns as $r)<div class="mb-2"><b>{{ $r->return_no }}</b> · {{ tgl($r->created_at, true) }} · {{ $r->user->name }} · refund {{ rupiah($r->refund_amount) }} ({{ payment_method_label($r->refund_method) }}) — {{ $r->reason }}<br>
@foreach($r->items as $ri)<span class="text-muted">{{ $ri->saleItem->product_name }} × {{ qty($ri->qty) }} ({{ $ri->condition === 'damaged' ? 'rusak' : 'layak jual' }})</span>@if(!$loop->last), @endif @endforeach</div>@endforeach</div></div>@endif
</div>
<div class="col-lg-4"><div class="card"><div class="card-body"><table class="table table-sm mb-0">
<tr><td>Pelanggan</td><td class="num">{{ $sale->customer->name ?? 'Umum' }}</td></tr><tr><td>Subtotal</td><td class="num">{{ rupiah($sale->subtotal) }}</td></tr>
@foreach(['promo_discount' => 'Promo', 'item_discount' => 'Diskon item', 'transaction_discount' => 'Diskon transaksi', 'voucher_discount' => 'Voucher '.($sale->voucher->code ?? ''), 'points_discount' => 'Tukar poin'] as $f => $l)@if($sale->$f > 0)<tr class="text-success"><td>{{ $l }}</td><td class="num">−{{ rupiah($sale->$f) }}</td></tr>@endif @endforeach
<tr><td>{{ setting('tax_name') }}</td><td class="num">{{ rupiah($sale->tax_amount) }}</td></tr><tr class="fw-bold fs-5"><td>Total</td><td class="num">{{ rupiah($sale->total) }}</td></tr>
@foreach($sale->payments as $p)<tr><td>{{ payment_method_label($p->method) }} {{ $p->reference ? '('.$p->reference.')' : '' }}</td><td class="num">{{ rupiah($p->amount) }}</td></tr>@endforeach
<tr><td>Kembalian</td><td class="num">{{ rupiah($sale->change_amount) }}</td></tr>
@perm('dashboard.finance')<tr class="text-muted"><td>HPP</td><td class="num">{{ rupiah($sale->cost_total) }}</td></tr>@endperm
<tr class="text-muted"><td>Poin</td><td class="num">+{{ $sale->points_earned }} / −{{ $sale->points_redeemed }}</td></tr><tr class="text-muted"><td>Dicetak</td><td class="num">{{ $sale->print_count }}×</td></tr>
</table></div></div></div></div>

<div class="modal fade" id="voidModal" tabindex="-1"><div class="modal-dialog"><form method="POST" action="{{ route('sales.void', $sale) }}" class="modal-content" data-confirm="Void transaksi {{ $sale->invoice_no }}? Stok akan dikembalikan.">@csrf
<div class="modal-header"><h5 class="modal-title text-danger">Void Transaksi</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body"><div class="mb-3"><label class="form-label">Alasan</label><input name="reason" class="form-control" required placeholder="mis. salah input, pelanggan batal"></div>
@if($needAuth)<div class="border rounded p-2 bg-light"><div class="small fw-semibold mb-2">Otorisasi supervisor</div><div class="row g-2"><div class="col-6"><input name="auth_username" class="form-control form-control-sm" placeholder="Username" required></div><div class="col-6"><input name="auth_pin" type="password" class="form-control form-control-sm" placeholder="PIN" required></div></div></div>@endif
</div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-danger">Void</button></div></form></div></div>
@endsection
