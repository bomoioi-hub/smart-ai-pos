@extends('layouts.app')
@section('title', 'Retur / Refund '.$sale->invoice_no)
@section('content')
@php($needAuth = setting('void_requires_authorization') == '1' && !auth()->user()->hasPermission('pos.authorize'))
@php($ratio = $sale->items->sum('line_total') > 0 ? $sale->total / $sale->items->sum('line_total') : 0)
<form method="POST" action="{{ route('sales.return.store', $sale) }}" data-confirm="Proses retur & refund?">@csrf
<div class="card mb-3"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Produk</th><th class="num">Dibeli</th><th class="num">Sudah retur</th><th class="num">Refund/unit</th><th style="width:130px">Qty retur</th><th style="width:160px">Kondisi</th></tr></thead><tbody>
@foreach($sale->items as $i => $it)
@php($left = $it->qty - $it->returned_qty)
<tr><td>{{ $it->product_name }}<input type="hidden" name="items[{{ $i }}][sale_item_id]" value="{{ $it->id }}"></td><td class="num">{{ qty($it->qty) }}</td><td class="num">{{ qty($it->returned_qty) }}</td><td class="num">{{ rupiah($it->line_total / $it->qty * $ratio) }}</td>
<td><input type="number" name="items[{{ $i }}][qty]" class="form-control form-control-sm rq" data-unit="{{ $it->line_total / $it->qty * $ratio }}" min="0" max="{{ $left }}" step="any" value="0" @disabled($left <= 0)></td>
<td><select name="items[{{ $i }}][condition]" class="form-select form-select-sm"><option value="good">Layak jual (kembali ke stok)</option><option value="damaged">Rusak (dicatat barang rusak)</option></select></td></tr>
@endforeach</tbody></table></div></div>
<div class="row g-3"><div class="col-md-6"><div class="card"><div class="card-body row g-2">
<div class="col-12"><label class="form-label">Alasan retur</label><input name="reason" class="form-control" required></div>
<div class="col-6"><label class="form-label">Metode refund</label><select name="refund_method" class="form-select">@foreach(['cash','qris','debit','credit','transfer','ewallet'] as $m)<option value="{{ $m }}">{{ payment_method_label($m) }}</option>@endforeach</select></div>
<div class="col-6"><label class="form-label">Estimasi refund</label><div class="fs-4 fw-bold text-primary" id="est">Rp 0</div></div>
@if($needAuth)<div class="col-6"><input name="auth_username" class="form-control form-control-sm" placeholder="Username supervisor" required></div><div class="col-6"><input name="auth_pin" type="password" class="form-control form-control-sm" placeholder="PIN supervisor" required></div>@endif
</div></div></div>
<div class="col-md-6"><div class="alert alert-info small">Nilai refund dihitung proporsional termasuk diskon transaksi, voucher, poin, dan pajak yang melekat pada transaksi. Refund tunai mengurangi saldo kas shift Anda yang sedang terbuka. Poin member yang didapat dari barang yang diretur ikut ditarik.</div>
<div class="d-flex justify-content-end gap-2"><a href="{{ route('sales.show', $sale) }}" class="btn btn-light">Batal</a><button class="btn btn-warning">Proses Retur</button></div></div></div>
</form>
@endsection
@push('scripts')<script>$('.rq').on('input', () => { let t = 0; $('.rq').each((_, el) => t += (+el.value || 0) * (+el.dataset.unit)); $('#est').text(rupiah(t)); });</script>@endpush
