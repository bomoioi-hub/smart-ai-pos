@extends('layouts.app')
@section('title', 'Hak Akses: '.$role->name)
@section('content')
<form method="POST" action="{{ route('roles.update', $role) }}">@csrf @method('PUT')
<div class="card mb-3"><div class="card-body row g-3">
    <div class="col-md-4"><label class="form-label">Nama peran</label><input name="name" class="form-control" value="{{ $role->name }}" required></div>
    <div class="col-md-8"><label class="form-label">Deskripsi</label><input name="description" class="form-control" value="{{ $role->description }}"></div>
</div></div>
<div class="row g-3">
@foreach ($groups as $group => $perms)
    <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-header d-flex justify-content-between align-items-center"><span>{{ $group }}</span>
        <div class="form-check form-switch m-0"><input class="form-check-input group-toggle" type="checkbox" title="Pilih semua"></div></div>
        <div class="card-body">
        @foreach ($perms as $p)
            <div class="form-check mb-1"><input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $p->id }}" id="p{{ $p->id }}" @checked(in_array($p->id, $owned))>
            <label class="form-check-label" for="p{{ $p->id }}">{{ $p->name }} <code class="small text-muted">{{ $p->key }}</code></label></div>
        @endforeach
        </div></div></div>
@endforeach
</div>
<div class="d-flex justify-content-between mt-3">
    <a href="{{ route('roles.index') }}" class="btn btn-light">Kembali</a>
    <div class="d-flex gap-2">
        @unless ($role->is_system)<button form="delRole" class="btn btn-outline-danger">Hapus Peran</button>@endunless
        <button class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan Hak Akses</button>
    </div>
</div>
</form>
<form id="delRole" method="POST" action="{{ route('roles.destroy', $role) }}" data-confirm="Hapus peran {{ $role->name }}?">@csrf @method('DELETE')</form>
@endsection
@push('scripts')
<script>
document.querySelectorAll('.group-toggle').forEach(t => {
  const boxes = t.closest('.card').querySelectorAll('.card-body input[type=checkbox]');
  t.checked = [...boxes].every(b => b.checked);
  t.addEventListener('change', () => boxes.forEach(b => b.checked = t.checked));
});
</script>
@endpush
