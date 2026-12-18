@extends('layouts.app')
@section('title', 'Buat Retur Supplier')
@section('content')
<form method="POST" action="{{ route('purchasing.returns.store') }}" data-confirm="Simpan retur? Stok akan dikurangi.">@csrf
<div class="card mb-3"><div class="card-body row g-3">
<div class="col-md-4"><label class="form-label">Supplier</label><select name="supplier_id" id="sup" class="form-select" required><option value="">Pilih…</option>@foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Lokasi barang</label><select name="location_id" id="loc" class="form-select">@foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></div>
<div class="col-md-5"><label class="form-label">Potong dari invoice (opsional)</label><select name="purchase_invoice_id" id="inv" class="form-select"><option value="">— tidak dipotongkan —</option>@foreach($invoices as $i)<option value="{{ $i->id }}" data-sup="{{ $i->supplier_id }}">{{ $i->invoice_no }} · sisa {{ rupiah($i->total - $i->paid_amount - $i->return_credit) }}</option>@endforeach</select></div>
<div class="col-md-12"><label class="form-label">Alasan</label><input name="reason" class="form-control" required placeholder="mis. barang rusak saat diterima, salah kirim"></div>
<div class="col-12"><label class="form-label">Tambah barang</label><input id="pick" class="form-control" placeholder="Cari / scan produk" autocomplete="off"></div></div></div>
<div class="card mb-3"><table class="table align-middle mb-0"><thead><tr><th>Produk</th><th class="num">Stok lokasi</th><th style="width:130px">Qty retur</th><th style="width:150px">Harga</th><th></th></tr></thead><tbody id="rows"></tbody></table><div class="empty-state" id="empty">Belum ada barang.</div></div>
<div class="d-flex justify-content-end gap-2"><a href="{{ route('purchasing.returns.index') }}" class="btn btn-light">Batal</a><button class="btn btn-primary">Simpan Retur</button></div></form>
@endsection
@push('scripts')<script src="{{ asset('assets/js/item-picker.js') }}"></script><script>
document.getElementById('sup').addEventListener('change', function () { document.querySelectorAll('#inv option[data-sup]').forEach(o => o.hidden = o.dataset.sup !== this.value); document.getElementById('inv').value = ''; });
let n = 0; new ItemPicker({ input: '#pick', url: @json(route('inventory.lookup')), location: () => document.getElementById('loc').value, onPick: p => { const i = n++, tr = document.createElement('tr');
  tr.innerHTML = `<td><b></b><input type="hidden" name="items[${i}][product_id]" value="${p.id}"></td><td class="num">${fmtQty(p.stock_at)}</td><td><input name="items[${i}][qty]" type="number" min="0.001" max="${p.stock_at}" step="any" value="1" class="form-control form-control-sm" required></td><td><input name="items[${i}][unit_cost]" type="number" min="0" value="${Math.round(p.purchase_price)}" class="form-control form-control-sm" required></td><td><button type="button" class="btn btn-sm btn-light" onclick="this.closest('tr').remove()"><i class="bi bi-x"></i></button></td>`;
  tr.querySelector('b').textContent = p.name; document.getElementById('rows').appendChild(tr); document.getElementById('empty').style.display = 'none'; } });
</script>@endpush
