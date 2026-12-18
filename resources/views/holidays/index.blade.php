@extends('layouts.app')
@section('title', 'Hari Libur (Fitur AI)')
@section('content')
<div class="row g-3"><div class="col-lg-8"><div class="card"><div class="table-responsive"><table class="table datatable mb-0"><thead><tr><th>Tanggal</th><th>Hari</th><th>Keterangan</th><th></th></tr></thead><tbody>
@foreach ($holidays as $h)<tr><td data-order="{{ $h->date->format('Y-m-d') }}">{{ tgl($h->date) }}</td><td>{{ $h->date->translatedFormat('l') }}</td><td>{{ $h->name }}</td>
<td class="text-end"><form method="POST" action="{{ route('holidays.destroy', $h) }}" data-confirm="Hapus hari libur ini?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr>@endforeach
</tbody></table></div></div></div>
<div class="col-lg-4"><form method="POST" action="{{ route('holidays.store') }}" class="card">@csrf<div class="card-header">Tambah Hari Libur</div><div class="card-body">
<div class="mb-2"><label class="form-label">Tanggal</label><input type="date" name="date" class="form-control" required></div><div class="mb-3"><label class="form-label">Keterangan</label><input name="name" class="form-control" required></div>
<button class="btn btn-primary w-100">Simpan</button></div></form><div class="alert alert-info small mt-3">Model AI memakai hari libur dan sehari sebelumnya sebagai fitur permintaan. Tambahkan libur lokal/cuti bersama agar prediksi lebih akurat.</div></div></div>
@endsection
