@extends('layouts.app')
@section('title', 'Transfer Stok Baru')
@section('content')
<form method="POST" action="{{ route('inventory.transfers.store') }}">@csrf
<div class="card mb-3"><div class="card-body row g-3">
<div class="col-md-3"><label class="form-label">Dari lokasi</label><select name="from_location_id" id="from" class="form-select">@foreach($locations as $l)<option value="{{ $l->id }}" @selected($l->type==='warehouse')>{{ $l->name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Ke lokasi</label><select name="to_location_id" class="form-select">@foreach($locations as $l)<option value="{{ $l->id }}" @selected($l->is_sales_location)>{{ $l->name }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label">Catatan</label><input name="notes" class="form-control" placeholder="mis. isi ulang rak display"></div>
<div class="col-12"><label class="form-label">Tambah barang</label><input id="pick" class="form-control" placeholder="Cari / scan barcode lalu Enter" autocomplete="off"></div></div></div>
<div class="card mb-3"><table class="table align-middle mb-0"><thead><tr><th>Produk</th><th class="num">Stok di lokasi asal</th><th style="width:160px">Jumlah transfer</th><th></th></tr></thead><tbody id="rows"></tbody></table><div class="empty-state" id="empty">Belum ada barang.</div></div>
<div class="d-flex justify-content-between"><a href="{{ route('inventory.transfers.index') }}" class="btn btn-light">Batal</a><button class="btn btn-primary">Proses Transfer</button></div></form>
@endsection
@push('scripts')<script src="{{ asset('assets/js/item-picker.js') }}"></script><script>
let n = 0; new ItemPicker({ input: '#pick', url: @json(route('inventory.lookup')), location: () => document.getElementById('from').value, onPick: p => {
  const i = n++, tr = document.createElement('tr'); tr.innerHTML = `<td><b></b><input type="hidden" name="items[${i}][product_id]" value="${p.id}"></td><td class="num">${fmtQty(p.stock_at)} ${$('<div>').text(p.unit).html()}</td><td><input name="items[${i}][qty]" type="number" min="0.001" max="${p.stock_at}" step="any" value="${Math.min(1, p.stock_at) || 1}" class="form-control form-control-sm" required></td><td><button type="button" class="btn btn-sm btn-light" onclick="this.closest('tr').remove()"><i class="bi bi-x"></i></button></td>`;
  tr.querySelector('b').textContent = p.name; document.getElementById('rows').appendChild(tr); document.getElementById('empty').style.display = 'none'; } });
</script>@endpush
