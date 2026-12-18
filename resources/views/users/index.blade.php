@extends('layouts.app')
@section('title', 'Pengguna')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <form class="d-flex gap-2"><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama/username"><select name="role" class="form-select" onchange="this.form.submit()"><option value="">Semua peran</option>@foreach($roles as $r)<option value="{{ $r->id }}" @selected(request('role') == $r->id)>{{ $r->name }}</option>@endforeach</select></form>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#userModal" onclick="editUser(null)"><i class="bi bi-plus-lg me-1"></i>Tambah Pengguna</button>
</div>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Nama</th><th>Username</th><th>Peran</th><th>Kontak</th><th>Login terakhir</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @foreach ($users as $user)
        <tr>
            <td><div class="d-flex align-items-center gap-2"><span class="avatar">{{ strtoupper(mb_substr($user->name, 0, 1)) }}</span>{{ $user->name }}</div></td>
            <td><code>{{ $user->username }}</code></td>
            <td><span class="badge text-bg-light border">{{ $user->role->name }}</span></td>
            <td class="small">{{ $user->email }}<br>{{ $user->phone }}</td>
            <td class="small">{{ $user->last_login_at ? tgl($user->last_login_at, true) : '-' }}</td>
            <td>{!! $user->is_active ? '<span class="badge text-bg-success">Aktif</span>' : '<span class="badge text-bg-secondary">Nonaktif</span>' !!}</td>
            <td class="text-end text-nowrap">
                @if (!$user->isSuperAdmin() || auth()->user()->isSuperAdmin())
                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#userModal" onclick="editUser({{ json_encode($user->only(['id','name','username','email','phone','role_id','is_active'])) }})"><i class="bi bi-pencil"></i></button>
                @if ($user->id !== auth()->id())
                <form method="POST" action="{{ route('users.destroy', $user) }}" class="d-inline" data-confirm="Hapus akun {{ $user->username }}? Riwayat transaksinya tetap tersimpan.">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                @endif
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table></div></div>

<div class="modal fade" id="userModal" tabindex="-1"><div class="modal-dialog"><form method="POST" id="userForm" class="modal-content">
    @csrf <input type="hidden" name="_method" id="userMethod" value="POST">
    <div class="modal-header"><h5 class="modal-title" id="userTitle">Tambah Pengguna</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label">Nama lengkap</label><input name="name" id="u_name" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label">Username</label><input name="username" id="u_username" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label">Email</label><input name="email" id="u_email" type="email" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">Telepon</label><input name="phone" id="u_phone" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">Peran</label><select name="role_id" id="u_role" class="form-select" required>@foreach($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select></div>
        <div class="col-md-6"><label class="form-label">Kata sandi <span class="text-muted small" id="pwHint"></span></label><input name="password" type="password" class="form-control" autocomplete="new-password"></div>
        <div class="col-md-6"><label class="form-label">PIN otorisasi <span class="text-muted small">(opsional)</span></label><input name="pin" type="password" inputmode="numeric" class="form-control" autocomplete="off"><div class="form-text">Untuk supervisor: menyetujui void/retur/diskon.</div></div>
        <div class="col-md-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="u_active" checked><label class="form-check-label" for="u_active">Akun aktif</label></div></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan</button></div>
</form></div></div>
@endsection
@push('scripts')
<script>
function editUser(u) {
  const f = document.getElementById('userForm');
  f.action = u ? @json(url('system/users')) + '/' + u.id : @json(route('users.store'));
  document.getElementById('userMethod').value = u ? 'PUT' : 'POST';
  document.getElementById('userTitle').textContent = u ? 'Ubah Pengguna' : 'Tambah Pengguna';
  document.getElementById('pwHint').textContent = u ? '(kosongkan bila tidak diganti)' : '(min. 8, huruf+angka)';
  ['name','username','email','phone'].forEach(k => document.getElementById('u_' + k).value = u ? (u[k] || '') : '');
  if (u) document.getElementById('u_role').value = u.role_id;
  document.getElementById('u_active').checked = u ? !!u.is_active : true;
}
</script>
@endpush
