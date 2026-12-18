@extends('layouts.app')
@section('title', 'Buat Purchase Order')
@section('content')
<form method="POST" action="{{ route('purchasing.orders.store') }}">@csrf
<div class="card mb-3"><div class="card-body row g-3">
<div class="col-md-4"><label class="form-label">Supplier</label><select name="supplier_id" id="supplier" class="form-select" required><option value="">Pilih…</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" data-lead="{{ $s->lead_time_days }}">{{ $s->name }}</option>@endforeach</select></div>
<div class="col-md-2"><label class="form-label">Tanggal pesan</label><input type="date" name="order_date" id="od" value="{{ now()->toDateString() }}" class="form-control" required></div>
<div class="col-md-2"><label class="form-label">Estimasi tiba</label><input type="date" name="expected_date" id="ed" class="form-control"></div>
<div class="col-md-4"><label class="form-label">Diterima di</label><select name="location_id" class="form-select">@foreach($locations as $l)<option value="{{ $l->id }}" @selected($l->type==='warehouse')>{{ $l->name }}</option>@endforeach</select></div>
<div class="col-12"><label class="form-label">Tambah barang</label><input id="pick" class="form-control" placeholder="Cari / scan produk" autocomplete="off"><div class="form-text">Barang dari supplier lain tetap boleh ditambahkan; harga diisi dari harga beli terakhir.</div></div>
</div></div>
<div class="card mb-3"><table class="table align-middle mb-0"><thead><tr><th>Produk</th><th class="num">Stok</th><th style="width:130px">Qty</th><th style="width:150px">Harga beli</th><th class="num" style="width:150px">Subtotal</th><th></th></tr></thead><tbody id="rows"></tbody>
<tfoot><tr><td colspan="4" class="text-end">Subtotal</td><td class="num fw-semibold" id="sub">Rp 0</td><td></td></tr>
<tr><td colspan="4" class="text-end">Diskon</td><td><input name="discount" type="number" min="0" value="0" class="form-control form-control-sm calc"></td><td></td></tr>
<tr><td colspan="4" class="text-end">Pajak</td><td><input name="tax" type="number" min="0" value="0" class="form-control form-control-sm calc"></td><td></td></tr>
<tr><td colspan="4" class="text-end fw-bold">Total</td><td class="num fw-bold fs-5" id="tot">Rp 0</td><td></td></tr></tfoot></table></div>
<div class="row"><div class="col-md-6"><textarea name="notes" class="form-control" rows="2" placeholder="Catatan untuk supplier"></textarea></div>
<div class="col-md-6 d-flex justify-content-end align-items-end gap-2"><button class="btn btn-light border" name="submit" value="0">Simpan Draft</button><button class="btn btn-primary" name="submit" value="1">Simpan & Ajukan Persetujuan</button></div></div></form>
@endsection
@push('scripts')<script src="{{ asset('assets/js/item-picker.js') }}"></script><script>
let n = 0;
function total() { let s = 0; document.querySelectorAll('#rows tr').forEach(tr => { const v = (+tr.querySelector('.q').value || 0) * (+tr.querySelector('.c').value || 0); tr.querySelector('.st').textContent = rupiah(v); s += v; });
  document.getElementById('sub').textContent = rupiah(s); const d = +document.querySelector('[name=discount]').value || 0, t = +document.querySelector('[name=tax]').value || 0; document.getElementById('tot').textContent = rupiah(s - d + t); }
document.querySelectorAll('.calc').forEach(e => e.addEventListener('input', total));
function eta() { const o = document.getElementById('supplier').selectedOptions[0]; if (!o || !o.dataset.lead) return; const d = new Date(document.getElementById('od').value); d.setDate(d.getDate() + +o.dataset.lead); document.getElementById('ed').value = d.toISOString().slice(0, 10); }
document.getElementById('supplier').addEventListener('change', eta); document.getElementById('od').addEventListener('change', eta);
new ItemPicker({ input: '#pick', url: @json(route('inventory.lookup')), onPick: p => { const i = n++, tr = document.createElement('tr');
  tr.innerHTML = `<td><b></b><input type="hidden" name="items[${i}][product_id]" value="${p.id}"></td><td class="num">${fmtQty(p.stock)}</td><td><input name="items[${i}][qty]" type="number" min="0.001" step="any" value="1" class="form-control form-control-sm q" required></td><td><input name="items[${i}][unit_cost]" type="number" min="0" value="${Math.round(p.purchase_price)}" class="form-control form-control-sm c" required></td><td class="num st"></td><td><button type="button" class="btn btn-sm btn-light rm"><i class="bi bi-x"></i></button></td>`;
  tr.querySelector('b').textContent = p.name; tr.querySelectorAll('input').forEach(x => x.addEventListener('input', total)); tr.querySelector('.rm').onclick = () => { tr.remove(); total(); };
  document.getElementById('rows').appendChild(tr); total(); } });
</script>@endpush
