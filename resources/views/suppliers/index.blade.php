@extends('layouts.app')
@section('title', 'Supplier')
@section('content')
<div class="d-flex justify-content-between mb-3 gap-2 flex-wrap">
    <form class="d-flex gap-2"><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari supplier"><button class="btn btn-light border"><i class="bi bi-search"></i></button></form>
    @perm('suppliers.manage')<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#supModal" onclick="editSup(null)"><i class="bi bi-plus-lg me-1"></i>Tambah Supplier</button>@endperm
</div>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Supplier</th><th>Kontak</th><th class="num">Produk</th><th class="num">Lead time</th><th class="num">Termin</th><th class="num">Saldo utang</th><th></th></tr></thead><tbody>
@foreach($suppliers as $s)
<tr><td><a href="{{ route('suppliers.show', $s) }}" class="fw-semibold text-decoration-none">{{ $s->name }}</a><div class="small text-muted">{{ $s->code }}</div></td>
<td class="small">{{ $s->contact_person }}<br>{{ $s->phone }} · {{ $s->email }}</td><td class="num">{{ $s->products_count }}</td><td class="num">{{ $s->lead_time_days }} hr</td><td class="num">{{ $s->payment_term_days }} hr</td>
<td class="num {{ $s->balance > 0 ? 'text-danger fw-semibold' : '' }}">{{ rupiah($s->balance) }}</td>
<td class="text-end">@perm('suppliers.manage')<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#supModal" onclick="editSup({{ json_encode($s) }})"><i class="bi bi-pencil"></i></button>@endperm</td></tr>
@endforeach
</tbody></table></div></div>
@perm('suppliers.manage')
<div class="modal fade" id="supModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="POST" id="supForm" class="modal-content">@csrf<input type="hidden" name="_method" id="supMethod" value="POST">
<div class="modal-header"><h5 class="modal-title" id="supTitle">Supplier</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body row g-3">
    <div class="col-md-3"><label class="form-label">Kode</label><input name="code" id="s_code" class="form-control" placeholder="otomatis"></div>
    <div class="col-md-9"><label class="form-label">Nama perusahaan</label><input name="name" id="s_name" class="form-control" required></div>
    <div class="col-md-4"><label class="form-label">Kontak person</label><input name="contact_person" id="s_contact_person" class="form-control"></div>
    <div class="col-md-4"><label class="form-label">Telepon</label><input name="phone" id="s_phone" class="form-control"></div>
    <div class="col-md-4"><label class="form-label">Email</label><input name="email" id="s_email" type="email" class="form-control"></div>
    <div class="col-12"><label class="form-label">Alamat</label><textarea name="address" id="s_address" rows="2" class="form-control"></textarea></div>
    <div class="col-md-4"><label class="form-label">Lead time (hari)</label><input name="lead_time_days" id="s_lead_time_days" type="number" min="1" class="form-control" value="3" required></div>
    <div class="col-md-4"><label class="form-label">Termin bayar (hari)</label><input name="payment_term_days" id="s_payment_term_days" type="number" min="0" class="form-control" value="30" required></div>
    <div class="col-md-4 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="s_active" checked><label for="s_active" class="form-check-label">Aktif</label></div></div>
    <div class="col-12"><label class="form-label">Catatan</label><textarea name="notes" id="s_notes" rows="2" class="form-control"></textarea></div>
</div>
<div class="modal-footer">@if(true)<button type="button" class="btn btn-outline-danger me-auto d-none" id="supDel" onclick="if(confirm('Arsipkan supplier ini?')){document.getElementById('supDelForm').submit()}">Arsipkan</button>@endif<button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan</button></div>
</form></div></div>
<form method="POST" id="supDelForm">@csrf @method('DELETE')</form>
@endperm
@endsection
@push('scripts')
<script>
function editSup(s) {
  const f = document.getElementById('supForm'), base = @json(url('suppliers'));
  f.action = s ? base + '/' + s.id : base; document.getElementById('supMethod').value = s ? 'PUT' : 'POST';
  document.getElementById('supTitle').textContent = s ? 'Ubah Supplier' : 'Tambah Supplier';
  ['code','name','contact_person','phone','email','address','lead_time_days','payment_term_days','notes'].forEach(k => document.getElementById('s_' + k).value = s ? (s[k] ?? '') : (k === 'lead_time_days' ? 3 : k === 'payment_term_days' ? 30 : ''));
  document.getElementById('s_active').checked = s ? !!s.is_active : true;
  document.getElementById('supDel').classList.toggle('d-none', !s);
  if (s) document.getElementById('supDelForm').action = base + '/' + s.id;
}
</script>
@endpush
