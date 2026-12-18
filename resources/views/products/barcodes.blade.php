@extends('layouts.app')
@section('title', 'Cetak Label Barcode')
@section('content')
<form method="POST" action="{{ route('products.barcodes.print') }}" target="_blank" class="card">@csrf
<div class="card-body">
    <div class="row g-2 mb-3 align-items-end">
        <div class="col-md-6"><label class="form-label">Tambah produk (ketik nama/kode atau scan)</label><input id="pSearch" class="form-control" placeholder="Cari produk…" autocomplete="off"><div id="pResults" class="list-group position-absolute shadow" style="z-index:10;max-width:540px"></div></div>
        <div class="col-md-2"><label class="form-label">Ukuran label</label><select name="size" class="form-select"><option value="small">Kecil (rak)</option><option value="medium" selected>Sedang</option><option value="large">Besar</option></select></div>
        <div class="col-md-2"><div class="form-check"><input class="form-check-input" type="checkbox" name="show_price" value="1" id="sp" checked><label class="form-check-label" for="sp">Tampilkan harga</label></div></div>
    </div>
    <table class="table align-middle"><thead><tr><th>Produk</th><th>Barcode</th><th style="width:140px">Jumlah label</th><th></th></tr></thead><tbody id="rows">
    @foreach($selected as $p)<tr><td>{{ $p->name }}<input type="hidden" name="items[{{ $loop->index }}][id]" value="{{ $p->id }}"></td><td class="font-monospace small">{{ $p->barcode ?: '— (generate dulu)' }}</td><td><input type="number" name="items[{{ $loop->index }}][copies]" value="10" min="1" max="500" class="form-control form-control-sm"></td><td><button type="button" class="btn btn-sm btn-light" onclick="this.closest('tr').remove()"><i class="bi bi-x"></i></button></td></tr>@endforeach
    </tbody></table>
    <div class="text-muted small" id="emptyHint" @if($selected->count()) style="display:none" @endif>Belum ada produk dipilih.</div>
</div>
<div class="card-footer bg-white text-end"><button class="btn btn-primary"><i class="bi bi-printer me-1"></i>Pratinjau & Cetak</button></div>
</form>
@endsection
@push('scripts')
<script>
let idx = {{ $selected->count() }};
const search = document.getElementById('pSearch'), results = document.getElementById('pResults');
let t; search.addEventListener('input', () => { clearTimeout(t); t = setTimeout(find, 250); });
search.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); find(true); } });
function find(auto) {
  const q = search.value.trim(); if (!q) { results.innerHTML = ''; return; }
  $.get(@json(route('products.data')), { q }).done(list => {
    if (auto && list.length === 1) { add(list[0]); return; }
    results.innerHTML = ''; list.forEach(p => { const a = document.createElement('a'); a.href = '#'; a.className = 'list-group-item list-group-item-action small';
      a.textContent = p.name + ' — ' + (p.barcode || 'tanpa barcode'); a.onclick = e => { e.preventDefault(); add(p); }; results.appendChild(a); });
  });
}
function add(p) {
  const tr = document.createElement('tr');
  tr.innerHTML = `<td></td><td class="font-monospace small"></td><td><input type="number" name="items[${idx}][copies]" value="10" min="1" max="500" class="form-control form-control-sm"></td><td><button type="button" class="btn btn-sm btn-light" onclick="this.closest('tr').remove()"><i class="bi bi-x"></i></button></td>`;
  tr.children[0].textContent = p.name; tr.children[1].textContent = p.barcode || '— (generate dulu)';
  const h = document.createElement('input'); h.type = 'hidden'; h.name = `items[${idx}][id]`; h.value = p.id; tr.children[0].appendChild(h);
  document.getElementById('rows').appendChild(tr); idx++; results.innerHTML = ''; search.value = ''; search.focus(); document.getElementById('emptyHint').style.display = 'none';
}
</script>
@endpush
