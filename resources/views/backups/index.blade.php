@extends('layouts.app')
@section('title', 'Backup & Restore')
@section('content')
<div class="row g-3 mb-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h6 class="fw-semibold"><i class="bi bi-database-down me-1 text-primary"></i>Backup manual</h6>
        <p class="small text-muted mb-2">Folder backup: <code>{{ $dir }}</code><br>Jadwal otomatis: <b>{{ ['off' => 'nonaktif', 'daily' => 'harian', 'twice_daily' => '2× sehari'][setting('backup_schedule')] ?? '-' }}</b> pukul {{ setting('backup_time') }} · menyimpan {{ setting('backup_keep') }} backup terakhir.</p>
        <form method="POST" action="{{ route('backups.store') }}">@csrf<button class="btn btn-primary"><i class="bi bi-cloud-arrow-down me-1"></i>Buat Backup Sekarang</button>
        <a href="{{ route('backups.download-now') }}" class="btn btn-outline-primary ms-1" title="Backup dibuat lalu langsung diunduh ke komputer Anda tanpa disimpan di server — disarankan di shared hosting"><i class="bi bi-download me-1"></i>Unduh Backup Langsung</a>
        @perm('settings.manage')<a href="{{ route('settings.edit', ['tab' => 'backup']) }}" class="btn btn-light ms-1">Atur jadwal</a>@endperm</form>
    </div></div></div>
    <div class="col-lg-6"><div class="card h-100 border-danger-subtle"><div class="card-body">
        <h6 class="fw-semibold text-danger"><i class="bi bi-upload me-1"></i>Restore dari file</h6>
        <p class="small text-muted mb-2">Seluruh data saat ini akan diganti isi file. Sistem otomatis membuat backup pengaman terlebih dahulu.</p>
        <form method="POST" action="{{ route('backups.upload-restore') }}" enctype="multipart/form-data" class="row g-2" data-confirm="Seluruh data akan diganti dengan isi file backup. Lanjutkan?">@csrf
            <div class="col-md-7"><input type="file" name="file" accept=".gz" class="form-control form-control-sm" required></div>
            <div class="col-md-3"><input name="confirm" class="form-control form-control-sm" placeholder="Ketik RESTORE" required></div>
            <div class="col-md-2"><button class="btn btn-sm btn-outline-danger w-100">Restore</button></div></form>
    </div></div></div>
</div>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Waktu</th><th>File</th><th>Jenis</th><th class="num">Ukuran</th><th>Status</th><th>Oleh</th><th></th></tr></thead><tbody>
@forelse ($backups as $b)
<tr><td class="small">{{ tgl($b->created_at, true) }}</td><td class="small"><code>{{ $b->filename }}</code></td><td><span class="badge text-bg-light border">{{ $b->type }}</span></td>
<td class="num">{{ number_format($b->size / 1048576, 2, ',', '.') }} MB</td><td>{!! status_badge($b->status) !!} @if($b->status==='failed')<div class="small text-danger">{{ $b->message }}</div>@endif</td><td class="small">{{ $b->user->name ?? 'Terjadwal' }}</td>
<td class="text-end text-nowrap">@if($b->status === 'success')
    <a href="{{ route('backups.download', $b) }}" class="btn btn-sm btn-outline-primary" title="Unduh"><i class="bi bi-download"></i></a>
    <button class="btn btn-sm btn-outline-danger" title="Restore" onclick="restoreBackup('{{ route('backups.restore', $b) }}', '{{ $b->filename }}')"><i class="bi bi-arrow-counterclockwise"></i></button>@endif
    <form method="POST" action="{{ route('backups.destroy', $b) }}" class="d-inline" data-confirm="Hapus file backup ini?">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="bi bi-trash"></i></button></form></td></tr>
@empty <tr><td colspan="7" class="empty-state"><i class="bi bi-database"></i>Belum ada backup.</td></tr>@endforelse
</tbody></table></div><div class="card-footer bg-white">{{ $backups->links() }}</div></div>
<form method="POST" id="restoreForm">@csrf<input type="hidden" name="confirm" value="RESTORE"></form>
@endsection
@push('scripts')
<script>
function restoreBackup(url, name) {
  Swal.fire({ icon: 'warning', title: 'Restore database?', html: 'Data saat ini akan diganti isi <b>' + $('<div>').text(name).html() + '</b>.<br>Ketik <b>RESTORE</b> untuk melanjutkan.', input: 'text', showCancelButton: true, confirmButtonText: 'Restore', confirmButtonColor: '#dc3545', cancelButtonText: 'Batal',
    preConfirm: v => v === 'RESTORE' || Swal.showValidationMessage('Ketik RESTORE') }).then(r => { if (r.isConfirmed) { const f = document.getElementById('restoreForm'); f.action = url; f.dataset.confirmed = 1; loading(true); f.submit(); } });
}
</script>
@endpush
