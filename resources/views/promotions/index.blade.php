@extends('layouts.app')
@section('title', 'Promosi & Voucher')
@section('content')
@php($tab = request('tab', 'promotions'))
<ul class="nav nav-tabs mb-3"><li class="nav-item"><a class="nav-link {{ $tab==='promotions'?'active':'' }}" href="?tab=promotions">Promosi</a></li><li class="nav-item"><a class="nav-link {{ $tab==='vouchers'?'active':'' }}" href="?tab=vouchers">Voucher</a></li>
@perm('reports.promotions')<li class="nav-item ms-auto"><a class="nav-link" href="{{ route('reports.promotions') }}"><i class="bi bi-bar-chart me-1"></i>Efektivitas promosi</a></li>@endperm</ul>
@if($tab === 'promotions')
<div class="d-flex justify-content-between mb-3"><form><select name="status" class="form-select" onchange="this.form.submit()"><option value="">Semua promosi</option><option value="active" @selected(request('status')==='active')>Sedang berjalan</option><option value="history" @selected(request('status')==='history')>Sudah berakhir</option></select></form>
<a href="{{ route('promotions.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Buat Promosi</a></div>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Promosi</th><th>Jenis</th><th>Berlaku untuk</th><th>Periode</th><th class="num">Dipakai</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($promotions as $p)
@php($running = $p->is_active && $p->starts_at->lte(now()) && $p->ends_at->gte(now()))
<tr><td class="fw-semibold">{{ $p->name }} @if($p->member_only)<span class="badge text-bg-primary">member</span>@endif<div class="small text-muted">{{ $p->code }}</div></td>
<td class="small">{{ ['percent' => 'Diskon '.(float)$p->value.'%', 'fixed' => 'Potongan '.rupiah($p->value).'/unit', 'special_price' => 'Harga khusus '.rupiah($p->value), 'bogo' => "Beli {$p->buy_qty} gratis {$p->get_qty}"][$p->type] }}</td>
<td class="small">{{ $p->scope === 'product' ? $p->items->map(fn($i) => $i->product?->name)->filter()->take(3)->implode(', ') : 'Kategori: '.$p->items->map(fn($i) => $i->category?->name)->implode(', ') }}{{ $p->scope === 'product' && $p->items->count() > 3 ? ' +'.($p->items->count()-3) : '' }}</td>
<td class="small">{{ tgl($p->starts_at) }} – {{ tgl($p->ends_at) }}</td><td class="num">{{ number_format($p->sale_items_count, 0, ',', '.') }}</td>
<td>{!! $running ? '<span class="badge text-bg-success">Berjalan</span>' : ($p->ends_at->isPast() ? '<span class="badge text-bg-secondary">Berakhir</span>' : ($p->is_active ? '<span class="badge text-bg-info">Terjadwal</span>' : '<span class="badge text-bg-light border">Nonaktif</span>')) !!}</td>
<td class="text-end text-nowrap"><a href="{{ route('promotions.edit', $p) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
<form method="POST" action="{{ route('promotions.destroy', $p) }}" class="d-inline" data-confirm="Hapus/nonaktifkan promosi ini?">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="bi bi-trash"></i></button></form></td></tr>
@empty<tr><td colspan="7" class="empty-state">Belum ada promosi.</td></tr>@endforelse</tbody></table></div><div class="card-footer bg-white">{{ $promotions->links() }}</div></div>
@else
<div class="row g-3"><div class="col-lg-8"><div class="card"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Kode</th><th>Nilai</th><th>Syarat</th><th>Periode</th><th class="num">Terpakai</th><th>Status</th><th></th></tr></thead><tbody>
@foreach($vouchers as $v)<tr><td><code class="fs-6">{{ $v->code }}</code><div class="small text-muted">{{ $v->name }}</div></td><td>{{ $v->type === 'percent' ? (float)$v->value.'%' : rupiah($v->value) }}@if($v->max_discount)<div class="small text-muted">maks {{ rupiah($v->max_discount) }}</div>@endif</td>
<td class="small">min. {{ rupiah($v->min_purchase) }}</td><td class="small">{{ tgl($v->starts_at) }} – {{ tgl($v->ends_at) }}</td><td class="num">{{ $v->used }}{{ $v->quota ? ' / '.$v->quota : '' }}</td><td>{!! $v->is_active ? '<span class="badge text-bg-success">Aktif</span>' : '<span class="badge text-bg-secondary">Nonaktif</span>' !!}</td>
<td><form method="POST" action="{{ route('vouchers.destroy', $v) }}" data-confirm="Hapus/nonaktifkan voucher?">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="bi bi-trash"></i></button></form></td></tr>@endforeach</tbody></table></div></div></div>
<div class="col-lg-4"><form method="POST" action="{{ route('vouchers.store') }}" class="card">@csrf<div class="card-header">Buat Voucher</div><div class="card-body row g-2">
<div class="col-6"><label class="form-label small">Kode</label><input name="code" class="form-control text-uppercase" required></div><div class="col-6"><label class="form-label small">Jenis</label><select name="type" class="form-select"><option value="fixed">Nominal (Rp)</option><option value="percent">Persen (%)</option></select></div>
<div class="col-12"><label class="form-label small">Nama</label><input name="name" class="form-control" required></div>
<div class="col-6"><label class="form-label small">Nilai</label><input name="value" type="number" min="1" class="form-control" required></div><div class="col-6"><label class="form-label small">Maks. potongan</label><input name="max_discount" type="number" class="form-control"></div>
<div class="col-6"><label class="form-label small">Min. belanja</label><input name="min_purchase" type="number" value="0" class="form-control" required></div><div class="col-6"><label class="form-label small">Kuota</label><input name="quota" type="number" class="form-control" placeholder="tak terbatas"></div>
<div class="col-6"><label class="form-label small">Mulai</label><input name="starts_at" type="datetime-local" value="{{ now()->format('Y-m-d\TH:i') }}" class="form-control" required></div><div class="col-6"><label class="form-label small">Berakhir</label><input name="ends_at" type="datetime-local" value="{{ now()->addMonth()->format('Y-m-d\TH:i') }}" class="form-control" required></div>
<div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" checked id="va"><label for="va" class="form-check-label">Aktif</label></div></div>
<div class="col-12"><button class="btn btn-primary w-100">Simpan Voucher</button></div></div></form></div></div>
@endif
@endsection
