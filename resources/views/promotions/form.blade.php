@extends('layouts.app')
@section('title', $promotion->exists ? 'Ubah Promosi' : 'Buat Promosi')
@section('content')
@php($selCats = old('category_ids', $promotion->items->pluck('category_id')->filter()->all()))
<form method="POST" action="{{ $promotion->exists ? route('promotions.update', $promotion) : route('promotions.store') }}" class="card">@csrf @if($promotion->exists) @method('PUT') @endif
<div class="card-body row g-3">
    <div class="col-md-6"><label class="form-label">Nama promosi</label><input name="name" class="form-control" value="{{ old('name', $promotion->name) }}" required></div>
    <div class="col-md-3"><label class="form-label">Jenis</label><select name="type" id="ptype" class="form-select">@foreach(['percent' => 'Diskon persen', 'fixed' => 'Potongan nominal per unit', 'special_price' => 'Harga khusus', 'bogo' => 'Beli X gratis Y'] as $k => $l)<option value="{{ $k }}" @selected(old('type', $promotion->type)===$k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-3" id="valBox"><label class="form-label" id="valLabel">Nilai</label><input name="value" type="number" step="0.01" min="0" class="form-control" value="{{ old('value', (float) $promotion->value) }}"></div>
    <div class="col-md-2 bogo"><label class="form-label">Beli (X)</label><input name="buy_qty" type="number" min="1" class="form-control" value="{{ old('buy_qty', $promotion->buy_qty ?? 2) }}"></div>
    <div class="col-md-2 bogo"><label class="form-label">Gratis (Y)</label><input name="get_qty" type="number" min="1" class="form-control" value="{{ old('get_qty', $promotion->get_qty ?? 1) }}"></div>
    <div class="col-md-2"><label class="form-label">Min. qty</label><input name="min_qty" type="number" step="any" min="1" class="form-control" value="{{ old('min_qty', (float) $promotion->min_qty) }}"></div>
    <div class="col-md-3"><label class="form-label">Mulai</label><input name="starts_at" type="datetime-local" class="form-control" value="{{ old('starts_at', $promotion->starts_at?->format('Y-m-d\TH:i')) }}" required></div>
    <div class="col-md-3"><label class="form-label">Berakhir</label><input name="ends_at" type="datetime-local" class="form-control" value="{{ old('ends_at', $promotion->ends_at?->format('Y-m-d\TH:i')) }}" required></div>
    <div class="col-md-3"><label class="form-label">Berlaku untuk</label><select name="scope" id="scope" class="form-select"><option value="product" @selected(old('scope', $promotion->scope)==='product')>Produk tertentu</option><option value="category" @selected(old('scope', $promotion->scope)==='category')>Kategori</option></select></div>
    <div class="col-md-3 d-flex align-items-end gap-3"><div class="form-check"><input class="form-check-input" type="checkbox" name="member_only" value="1" id="mo" @checked(old('member_only', $promotion->member_only))><label class="form-check-label" for="mo">Khusus member</label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="ia" @checked(old('is_active', $promotion->is_active))><label class="form-check-label" for="ia">Aktif</label></div></div>
    <div class="col-12 scope-product"><label class="form-label">Produk</label><input id="prodSearch" class="form-control" placeholder="Cari / scan produk lalu Enter"><div id="prodResults" class="list-group position-absolute shadow" style="z-index:10"></div>
        <div id="prodChips" class="mt-2 d-flex flex-wrap gap-1">@foreach($products as $p)<span class="badge text-bg-light border p-2">{{ $p->name }}<input type="hidden" name="product_ids[]" value="{{ $p->id }}"> <a href="#" class="text-danger ms-1" onclick="this.parentElement.remove();return false">×</a></span>@endforeach</div></div>
    <div class="col-12 scope-category"><label class="form-label">Kategori / subkategori</label><div class="row">@foreach($categories as $c)<div class="col-md-3"><div class="form-check"><input class="form-check-input" type="checkbox" name="category_ids[]" value="{{ $c->id }}" id="cat{{ $c->id }}" @checked(in_array($c->id, $selCats))><label class="form-check-label small" for="cat{{ $c->id }}">{{ $c->parent_id ? '↳ ' : '' }}{{ $c->name }}</label></div></div>@endforeach</div></div>
    <div class="col-12"><label class="form-label">Keterangan</label><textarea name="description" class="form-control" rows="2">{{ old('description', $promotion->description) }}</textarea></div>
    <div class="col-12"><div class="alert alert-info small mb-0">Bila satu produk terkena beberapa promosi, kasir otomatis memakai potongan terbesar (promosi tidak bertumpuk).</div></div>
</div>
<div class="card-footer bg-white d-flex justify-content-between"><a href="{{ route('promotions.index') }}" class="btn btn-light">Batal</a><button class="btn btn-primary">Simpan Promosi</button></div>
</form>
@endsection
@push('scripts')<script>
const ptype = document.getElementById('ptype'), scope = document.getElementById('scope');
function sync() { const t = ptype.value; document.querySelectorAll('.bogo').forEach(e => e.style.display = t === 'bogo' ? '' : 'none'); document.getElementById('valBox').style.display = t === 'bogo' ? 'none' : '';
  document.getElementById('valLabel').textContent = {percent: 'Diskon (%)', fixed: 'Potongan per unit (Rp)', special_price: 'Harga khusus (Rp)'}[t] || 'Nilai';
  document.querySelector('.scope-product').style.display = scope.value === 'product' ? '' : 'none'; document.querySelector('.scope-category').style.display = scope.value === 'category' ? '' : 'none'; }
ptype.onchange = scope.onchange = sync; sync();
const ps = document.getElementById('prodSearch'), pr = document.getElementById('prodResults');
ps.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); find(true); } }); let tt; ps.addEventListener('input', () => { clearTimeout(tt); tt = setTimeout(find, 250); });
function find(auto) { if (!ps.value.trim()) { pr.innerHTML = ''; return; } $.get(@json(route('products.data')), { q: ps.value }).done(list => { if (auto && list.length === 1) return add(list[0]); pr.innerHTML = ''; list.forEach(p => { const a = document.createElement('a'); a.href = '#'; a.className = 'list-group-item list-group-item-action small'; a.textContent = p.name; a.onclick = e => { e.preventDefault(); add(p); }; pr.appendChild(a); }); }); }
function add(p) { const s = document.createElement('span'); s.className = 'badge text-bg-light border p-2'; s.textContent = p.name; s.insertAdjacentHTML('beforeend', `<input type="hidden" name="product_ids[]" value="${p.id}"> <a href="#" class="text-danger ms-1" onclick="this.parentElement.remove();return false">×</a>`); document.getElementById('prodChips').appendChild(s); pr.innerHTML = ''; ps.value = ''; ps.focus(); }
</script>@endpush
