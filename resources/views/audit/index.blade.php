@extends('layouts.app')
@section('title', 'Audit Log')
@section('content')
<form class="filter-bar row g-2 align-items-end">
    <div class="col-md-2"><label class="form-label small">Dari</label><input type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Sampai</label><input type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Modul</label><select name="module" class="form-select form-select-sm"><option value="">Semua</option>@foreach($modules as $m)<option @selected(request('module')===$m)>{{ $m }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label small">Aksi</label><select name="action" class="form-select form-select-sm"><option value="">Semua</option>@foreach($actions as $a)<option @selected(request('action')===$a)>{{ $a }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label small">Pengguna</label><select name="user_id" class="form-select form-select-sm"><option value="">Semua</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected(request('user_id')==$u->id)>{{ $u->name }}</option>@endforeach</select></div>
    <div class="col-md-2 d-flex gap-1"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Cari"><button class="btn btn-sm btn-primary"><i class="bi bi-search"></i></button></div>
</form>
<div class="card"><div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
    <thead><tr><th>Waktu</th><th>Pengguna</th><th>Modul</th><th>Aksi</th><th>Keterangan</th><th>IP</th><th></th></tr></thead><tbody>
    @forelse ($logs as $log)
    <tr><td class="text-nowrap small">{{ tgl($log->created_at, true) }}</td><td>{{ $log->user->name ?? '-' }}</td><td><span class="badge text-bg-light border">{{ $log->module }}</span></td>
        <td><code>{{ $log->action }}</code></td><td class="small">{{ $log->description }}</td><td class="small text-muted">{{ $log->ip_address }}</td>
        <td>@if($log->old_values || $log->new_values)<button class="btn btn-sm btn-light" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-html="false" data-bs-content="{{ json_encode(['sebelum' => $log->old_values, 'sesudah' => $log->new_values], JSON_UNESCAPED_UNICODE) }}"><i class="bi bi-info-circle"></i></button>@endif</td></tr>
    @empty <tr><td colspan="7" class="empty-state">Tidak ada aktivitas.</td></tr>@endforelse
    </tbody></table></div><div class="card-footer bg-white">{{ $logs->links() }}</div></div>
@endsection
@push('scripts')<script>document.querySelectorAll('[data-bs-toggle=popover]').forEach(el => new bootstrap.Popover(el));</script>@endpush
