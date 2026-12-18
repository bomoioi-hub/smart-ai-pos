@extends('layouts.app')
@section('title', 'Terima Barang — '.$po->po_no)
@section('content')
<form method="POST" action="{{ route('purchasing.receipts.store', $po) }}" data-confirm="Simpan penerimaan? Stok akan bertambah dan invoice supplier dibuat.">@csrf
<div class="card mb-3"><div class="card-body row g-3">
<div class="col-md-3"><label class="form-label">Supplier</label><input class="form-control" value="{{ $po->supplier->name }}" disabled></div>
<div class="col-md-2"><label class="form-label">Tanggal terima</label><input type="date" name="received_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="form-control" required></div>
<div class="col-md-3"><label class="form-label">Lokasi penerimaan</label><select name="location_id" class="form-select">@foreach($locations as $l)<option value="{{ $l->id }}" @selected($l->id===$po->location_id)>{{ $l->name }}</option>@endforeach</select></div>
<div class="col-md-2"><label class="form-label">No. surat jalan</label><input name="delivery_no" class="form-control"></div>
<div class="col-md-2"><label class="form-label">No. invoice supplier</label><input name="supplier_invoice_no" class="form-control"></div></div></div>
<div class="card mb-3"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Produk</th><th class="num">Dipesan</th><th class="num">Sisa</th><th style="width:110px">Diterima</th><th style="width:100px">Ditolak</th><th style="width:120px">Harga</th><th style="width:140px">No. batch</th><th style="width:150px">Kedaluwarsa</th><th>Cocok?</th></tr></thead><tbody>
@foreach($po->items as $k => $i)@php($left = max(0, $i->qty_ordered - $i->qty_received))
<tr><td>{{ $i->product->name }}<input type="hidden" name="items[{{ $k }}][purchase_order_item_id]" value="{{ $i->id }}">@if($i->product->track_expiry)<span class="badge text-bg-warning ms-1">exp</span>@endif</td><td class="num">{{ qty($i->qty_ordered) }}</td><td class="num">{{ qty($left) }}</td>
<td><input type="number" step="any" min="0" max="{{ $left }}" name="items[{{ $k }}][qty_received]" value="{{ (float) $left }}" class="form-control form-control-sm rcv" data-left="{{ $left }}" @disabled($left <= 0)></td>
<td><input type="number" step="any" min="0" name="items[{{ $k }}][qty_rejected]" value="0" class="form-control form-control-sm" @disabled($left <= 0)></td>
<td><input type="number" min="0" name="items[{{ $k }}][unit_cost]" value="{{ (float) $i->unit_cost }}" class="form-control form-control-sm" @disabled($left <= 0)></td>
<td><input name="items[{{ $k }}][batch_no]" class="form-control form-control-sm" @disabled($left <= 0)></td>
<td><input type="date" name="items[{{ $k }}][expiry_date]" class="form-control form-control-sm" min="{{ now()->addDay()->toDateString() }}" @required($i->product->track_expiry && $left > 0) @disabled($left <= 0)></td>
<td class="match">{!! $left <= 0 ? '<span class="badge text-bg-success">Lengkap</span>' : '<span class="badge text-bg-success">Sesuai</span>' !!}</td></tr>@endforeach
</tbody></table></div></div>
<div class="row g-3"><div class="col-md-8"><textarea name="notes" class="form-control" rows="2" placeholder="Catatan penerimaan (kondisi barang, kekurangan, dll.)"></textarea></div><div class="col-md-4 d-flex justify-content-end align-items-end gap-2"><a href="{{ route('purchasing.orders.show', $po) }}" class="btn btn-light">Batal</a><button class="btn btn-success"><i class="bi bi-box-arrow-in-down me-1"></i>Simpan Penerimaan</button></div></div>
</form>
@endsection
@push('scripts')<script>$('.rcv').on('input', function () { const l = +this.dataset.left, v = +this.value || 0; $(this).closest('tr').find('.match').html(v === l ? '<span class="badge text-bg-success">Sesuai</span>' : (v < l ? '<span class="badge text-bg-warning">Kurang ' + fmtQty(l - v) + '</span>' : '<span class="badge text-bg-danger">Lebih</span>')); });</script>@endpush
