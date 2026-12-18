@extends('layouts.app')
@section('title', 'Hak Akses')
@section('content')
<div class="row g-3">
<div class="col-lg-8"><div class="card"><div class="card-header">Daftar Peran</div><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Peran</th><th>Deskripsi</th><th class="num">Pengguna</th><th class="num">Hak akses</th><th></th></tr></thead><tbody>
    @foreach ($roles as $r)
    <tr><td class="fw-semibold">{{ $r->name }} @if($r->is_system)<span class="badge text-bg-light border ms-1">bawaan</span>@endif</td><td class="small text-muted">{{ $r->description }}</td>
        <td class="num">{{ $r->users_count }}</td><td class="num">{{ $r->slug === 'super-admin' ? 'Semua' : $r->permissions_count }}</td>
        <td class="text-end">@if ($r->slug !== 'super-admin')<a href="{{ route('roles.edit', $r) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-shield-check me-1"></i>Atur</a>@endif</td></tr>
    @endforeach
    </tbody></table></div></div></div>
<div class="col-lg-4"><form method="POST" action="{{ route('roles.store') }}" class="card">@csrf<div class="card-header">Tambah Peran Baru</div>
    <div class="card-body"><div class="mb-3"><label class="form-label">Nama peran</label><input name="name" class="form-control" required></div><div class="mb-3"><label class="form-label">Deskripsi</label><textarea name="description" class="form-control" rows="2"></textarea></div>
    <button class="btn btn-primary w-100">Buat Peran</button></div></form>
    <div class="alert alert-info small mt-3">Super Admin selalu memiliki semua hak akses. Perubahan hak akses dicatat di audit log.</div></div>
</div>
@endsection
