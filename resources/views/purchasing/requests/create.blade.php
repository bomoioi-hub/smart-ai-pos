@extends('layouts.app')
@section('title', 'Buat Purchase Request')
@section('content')
<form method="POST" action="{{ route('purchasing.requests.store') }}">@csrf
<div class="card mb-3"><div class="card-body row g-3"><div class="col-md-8"><label class="form-label">Tambah barang</label><input id="pick" class="form-control" placeholder="Cari / scan produk" autocomplete="off"></div>
<div class="col-md-4"><label class="form-label">Catatan</label><input name="notes" class="form-control"></div></div></div>
<div class="card mb-3"><table class="table align-middle mb-0"><thead><tr><th>Produk</th><th class="num">Stok</th><th style="width:150px">Jumlah diminta</th><th>Catatan</th><th></th></tr></thead><tbody id="rows"></tbody></table><div class="empty-state" id="empty">Belum ada barang.</div></div>
<div class="d-flex justify-content-end gap-2"><button class="btn btn-light border" name="submit" value="0">Simpan Draft</button><button class="btn btn-primary" name="submit" value="1">Simpan & Ajukan</button></div></form>
@endsection
@push('scripts')<script src="{{ asset('assets/js/item-picker.js') }}"></script><script>
let n = 0; new ItemPicker({ input: '#pick', url: @json(route('inventory.lookup')), onPick: p => { const i = n++, tr = document.createElement('tr');
  tr.innerHTML = `<td><b></b><input type="hidden" name="items[${i}][product_id]" value="${p.id}"></td><td class="num">${fmtQty(p.stock)}</td><td><input name="items[${i}][qty]" type="number" min="0.001" step="any" value="1" class="form-control form-control-sm" required></td><td><input name="items[${i}][notes]" class="form-control form-control-sm"></td><td><button type="button" class="btn btn-sm btn-light" onclick="this.closest('tr').remove()"><i class="bi bi-x"></i></button></td>`;
  tr.querySelector('b').textContent = p.name; document.getElementById('rows').appendChild(tr); document.getElementById('empty').style.display = 'none'; } });
</script>@endpush
