@extends('layouts.app')
@section('title', 'Pelanggan & Member')
@section('content')
<div class="d-flex justify-content-between mb-3 gap-2 flex-wrap">
    <form class="d-flex gap-2"><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Nama / HP / no. member"><select name="type" class="form-select" onchange="this.form.submit()"><option value="">Semua</option><option value="member" @selected(request('type')==='member')>Member</option><option value="regular" @selected(request('type')==='regular')>Non-member</option></select><button class="btn btn-light border"><i class="bi bi-search"></i></button></form>
    @perm('customers.manage')<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#custModal" onclick="editCust(null)"><i class="bi bi-person-plus me-1"></i>Tambah Pelanggan</button>@endperm
</div>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Pelanggan</th><th>Kontak</th><th>Member</th><th class="num">Poin</th><th class="num">Total belanja</th><th></th></tr></thead><tbody>
@forelse($customers as $c)
<tr><td><a href="{{ route('customers.show', $c) }}" class="fw-semibold text-decoration-none">{{ $c->name }}</a><div class="small text-muted">{{ $c->code }}</div></td><td class="small">{{ $c->phone }}<br>{{ $c->email }}</td>
<td>@if($c->is_member)<span class="badge text-bg-primary">{{ ucfirst($c->member_level) }}</span> <span class="small font-monospace">{{ $c->member_no }}</span>@else<span class="text-muted small">-</span>@endif</td>
<td class="num">{{ number_format($c->points, 0, ',', '.') }}</td><td class="num">{{ rupiah($c->total_spent) }}</td>
<td class="text-end">@perm('customers.manage')<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#custModal" onclick="editCust({{ json_encode($c->only(['id','name','phone','email','address','is_member','member_level'])) }})"><i class="bi bi-pencil"></i></button>@endperm</td></tr>
@empty<tr><td colspan="6" class="empty-state">Tidak ada pelanggan.</td></tr>@endforelse
</tbody></table></div><div class="card-footer bg-white">{{ $customers->links() }}</div></div>
@perm('customers.manage')
<div class="modal fade" id="custModal" tabindex="-1"><div class="modal-dialog"><form method="POST" id="custForm" class="modal-content">@csrf<input type="hidden" name="_method" id="custMethod" value="POST">
<div class="modal-header"><h5 class="modal-title" id="custTitle">Pelanggan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body row g-3">
<div class="col-12"><label class="form-label">Nama</label><input name="name" id="c_name" class="form-control" required></div>
<div class="col-md-6"><label class="form-label">No. HP</label><input name="phone" id="c_phone" class="form-control"></div><div class="col-md-6"><label class="form-label">Email</label><input name="email" id="c_email" type="email" class="form-control"></div>
<div class="col-12"><label class="form-label">Alamat</label><textarea name="address" id="c_address" class="form-control" rows="2"></textarea></div>
<div class="col-md-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_member" value="1" id="c_member"><label class="form-check-label" for="c_member">Daftarkan sebagai member</label></div></div>
<div class="col-md-6"><label class="form-label">Level member</label><select name="member_level" id="c_level" class="form-select"><option value="regular">Regular</option><option value="silver">Silver</option><option value="gold">Gold</option><option value="platinum">Platinum</option></select></div>
</div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan</button></div></form></div></div>
@endperm
@endsection
@push('scripts')<script>
function editCust(c) { const f = document.getElementById('custForm'), base = @json(url('customers'));
  f.action = c ? base + '/' + c.id : base; document.getElementById('custMethod').value = c ? 'PUT' : 'POST'; document.getElementById('custTitle').textContent = c ? 'Ubah Pelanggan' : 'Tambah Pelanggan';
  ['name','phone','email','address'].forEach(k => document.getElementById('c_' + k).value = c ? (c[k] || '') : '');
  document.getElementById('c_member').checked = c ? !!c.is_member : true; document.getElementById('c_level').value = c ? c.member_level : 'regular'; }
</script>@endpush
