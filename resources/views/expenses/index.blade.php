@extends('layouts.app')
@section('title', 'Pengeluaran Operasional')
@section('content')
<div class="row g-3">
<div class="col-lg-8">
<form class="filter-bar row g-2 align-items-end"><div class="col-md-4"><label class="form-label small">Dari</label><input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm"></div><div class="col-md-4"><label class="form-label small">Sampai</label><input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm"></div><div class="col-md-4"><button class="btn btn-sm btn-primary w-100">Tampilkan</button></div></form>
<div class="card"><div class="card-header d-flex justify-content-between"><span>Daftar pengeluaran</span><span>Total {{ rupiah($total) }}</span></div><div class="table-responsive"><table class="table table-sm table-hover mb-0"><thead><tr><th>No.</th><th>Tanggal</th><th>Kategori</th><th>Keterangan</th><th class="num">Nominal</th><th>Oleh</th><th></th></tr></thead><tbody>
@forelse($expenses as $e)<tr><td class="small">{{ $e->expense_no }}</td><td class="small">{{ tgl($e->date) }}</td><td><span class="badge text-bg-light border">{{ $e->category }}</span></td><td class="small">{{ $e->description }}@if($e->cash_movement_id) <span class="badge text-bg-info">kas kasir</span>@endif</td><td class="num">{{ rupiah($e->amount) }}</td><td class="small">{{ $e->user->name }}</td>
<td>@unless($e->cash_movement_id)<form method="POST" action="{{ route('expenses.destroy', $e) }}" data-confirm="Hapus pengeluaran ini?">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="bi bi-trash"></i></button></form>@endunless</td></tr>
@empty<tr><td colspan="7" class="empty-state">Belum ada pengeluaran.</td></tr>@endforelse</tbody></table></div><div class="card-footer bg-white">{{ $expenses->links() }}</div></div></div>
<div class="col-lg-4"><form method="POST" action="{{ route('expenses.store') }}" class="card">@csrf<div class="card-header">Catat Pengeluaran</div><div class="card-body">
<div class="mb-2"><label class="form-label">Tanggal</label><input type="date" name="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="form-control" required></div>
<div class="mb-2"><label class="form-label">Kategori</label><input name="category" class="form-control" list="cats" required><datalist id="cats">@foreach($categories->merge(['Listrik', 'Air', 'Gaji', 'Sewa', 'Operasional', 'Kebersihan', 'Transportasi', 'Pemeliharaan'])->unique() as $c)<option>{{ $c }}</option>@endforeach</datalist></div>
<div class="mb-2"><label class="form-label">Nominal</label><input type="number" name="amount" min="1" class="form-control" required></div>
<div class="mb-3"><label class="form-label">Keterangan</label><input name="description" class="form-control" required></div>
<button class="btn btn-primary w-100">Simpan</button></div></form>
<div class="alert alert-info small mt-3">Kas keluar dari laci kasir yang diberi kategori otomatis tercatat di sini. Pengeluaran masuk ke Laporan Keuangan.</div></div></div>
@endsection
