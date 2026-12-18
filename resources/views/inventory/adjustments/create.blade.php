@extends('layouts.app')
@section('title', $types[$type] ?? 'Stok Masuk/Keluar')
@section('content')
<form method="POST" action="{{ route('inventory.adjustments.store') }}" id="adjForm">@csrf
<div class="card mb-3"><div class="card-body row g-3">
    <div class="col-md-3"><label class="form-label">Jenis</label><select name="type" id="type" class="form-select">@foreach($types as $k => $l)<option value="{{ $k }}" @selected($type===$k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label">Lokasi</label><select name="location_id" id="location" class="form-select">@foreach($locations as $l)<option value="{{ $l->id }}" @selected(request('location', $l->is_sales_location ? $l->id : null)==$l->id)>{{ $l->name }}</option>@endforeach</select></div>
    <div class="col-md-6"><label class="form-label">Alasan / keterangan</label><input name="reason" class="form-control" required value="{{ old('reason') }}" placeholder="mis. kemasan sobek, hadiah supplier, koreksi hitung"></div>
    <div class="col-12"><label class="form-label">Tambah barang</label><input id="pick" class="form-control" placeholder="Cari nama / kode / scan barcode lalu Enter" autocomplete="off"></div>
</div></div>
<div class="card mb-3"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Produk</th><th class="num">Stok lokasi</th><th style="width:130px" id="qtyHead">Jumlah</th><th class="in-only">Batch / Kedaluwarsa</th><th class="out-only">Ambil dari batch</th><th class="in-only" style="width:130px">Harga pokok</th><th>Catatan</th><th></th></tr></thead><tbody id="rows"></tbody></table>
<div class="empty-state" id="empty"><i class="bi bi-inbox"></i>Belum ada barang.</div></div></div>
<div class="d-flex justify-content-between"><a href="{{ route('inventory.adjustments.index') }}" class="btn btn-light">Batal</a><button class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan</button></div>
</form>
@endsection
@push('scripts')
<script src="{{ asset('assets/js/item-picker.js') }}"></script>
<script>
let n = 0; const typeSel = document.getElementById('type');
function mode() { const t = typeSel.value; return t === 'stock_in' ? 'in' : (t === 'adjustment' ? 'both' : 'out'); }
function syncMode() { const m = mode(); document.querySelectorAll('.in-only').forEach(e => e.style.display = m === 'out' ? 'none' : ''); document.querySelectorAll('.out-only').forEach(e => e.style.display = m === 'in' ? 'none' : '');
  document.getElementById('qtyHead').textContent = m === 'both' ? 'Jumlah (+/−)' : (m === 'in' ? 'Jumlah masuk' : 'Jumlah keluar'); }
typeSel.addEventListener('change', syncMode);
function addRow(p, presetBatch) {
  const i = n++, tr = document.createElement('tr'); const today = new Date().toISOString().slice(0, 10);
  tr.innerHTML = `<td><b></b><div class="small text-muted"></div><input type="hidden" name="items[${i}][product_id]" value="${p.id}"></td><td class="num">${fmtQty(p.stock_at ?? 0)}</td>
    <td><input name="items[${i}][qty]" type="number" step="${p.decimal ? '0.001' : '1'}" class="form-control form-control-sm" required value="1"></td>
    <td class="in-only"><input name="items[${i}][batch_no]" class="form-control form-control-sm mb-1" placeholder="no. batch"><input name="items[${i}][expiry_date]" type="date" min="${today}" class="form-control form-control-sm" ${p.track_expiry ? 'required' : ''}></td>
    <td class="out-only"><select name="items[${i}][batch_id]" class="form-select form-select-sm"><option value="">Otomatis (FEFO)</option>${(p.batches || []).map(b => `<option value="${b.id}" ${presetBatch == b.id ? 'selected' : ''}>${$('<div>').text(b.label).html()}</option>`).join('')}</select></td>
    <td class="in-only"><input name="items[${i}][unit_cost]" type="number" min="0" class="form-control form-control-sm" value="${Math.round(p.cost)}"></td>
    <td><input name="items[${i}][notes]" class="form-control form-control-sm"></td><td><button type="button" class="btn btn-sm btn-light" onclick="this.closest('tr').remove()"><i class="bi bi-x"></i></button></td>`;
  tr.querySelector('b').textContent = p.name; tr.querySelector('.text-muted').textContent = (p.barcode || p.code) + ' · ' + p.unit;
  document.getElementById('rows').appendChild(tr); document.getElementById('empty').style.display = 'none'; syncMode();
}
new ItemPicker({ input: '#pick', url: @json(route('inventory.lookup')), location: () => document.getElementById('location').value, onPick: p => addRow(p) });
syncMode();
@if(request('product'))
$.get(@json(route('inventory.lookup')), { q: @json(\App\Models\Product::find(request('product'))?->code), location: @json(request('location')) }).done(l => l[0] && addRow(l[0], @json($batchId)));
@endif
</script>
@endpush
