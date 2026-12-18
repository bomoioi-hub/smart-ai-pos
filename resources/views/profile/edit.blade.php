@extends('layouts.app')
@section('title', 'Profil & Kata Sandi')
@section('content')
<div class="row justify-content-center"><div class="col-lg-7">
<form method="POST" action="{{ route('profile.update') }}" class="card">
    @csrf @method('PUT')
    <div class="card-header">Profil Saya</div>
    <div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label">Nama</label><input name="name" class="form-control" value="{{ old('name', $user->name) }}" required></div>
        <div class="col-md-6"><label class="form-label">Username</label><input class="form-control" value="{{ $user->username }}" disabled></div>
        <div class="col-md-6"><label class="form-label">Email</label><input name="email" type="email" class="form-control" value="{{ old('email', $user->email) }}"></div>
        <div class="col-md-6"><label class="form-label">Telepon</label><input name="phone" class="form-control" value="{{ old('phone', $user->phone) }}"></div>
        <div class="col-12"><hr class="my-1"><div class="small text-muted">Kosongkan bagian di bawah bila tidak ingin mengganti kata sandi / PIN.</div></div>
        <div class="col-md-6"><label class="form-label">Kata sandi baru</label><input name="password" type="password" class="form-control" autocomplete="new-password"><div class="form-text">Minimal 8 karakter, kombinasi huruf dan angka.</div></div>
        <div class="col-md-6"><label class="form-label">Ulangi kata sandi baru</label><input name="password_confirmation" type="password" class="form-control" autocomplete="new-password"></div>
        @perm('pos.authorize')
        <div class="col-md-6"><label class="form-label">PIN otorisasi baru</label><input name="pin" type="password" inputmode="numeric" class="form-control" autocomplete="off"><div class="form-text">4–8 digit, dipakai untuk menyetujui void/retur/diskon di kasir.</div></div>
        @endperm
        <div class="col-md-6"><label class="form-label">Kata sandi saat ini</label><input name="current_password" type="password" class="form-control"><div class="form-text">Wajib bila mengganti kata sandi atau PIN.</div></div>
    </div>
    <div class="card-footer bg-white text-end"><button class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan</button></div>
</form>
</div></div>
@endsection
