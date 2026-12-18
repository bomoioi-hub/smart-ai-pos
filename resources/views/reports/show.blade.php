@extends('layouts.app')
@section('title', $report['title'])
@section('content')
<form class="filter-bar row g-2 align-items-end" id="rf">
    @if($types)<div class="col-md-3"><label class="form-label small">Jenis laporan</label><select name="type" class="form-select form-select-sm" onchange="this.form.submit()">@foreach($types as $k => $l)<option value="{{ $k }}" @selected($type===$k)>{{ $l }}</option>@endforeach</select></div>@endif
    <div class="col-md-2"><label class="form-label small">Dari</label><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Sampai</label><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Kategori</label><select name="category" class="form-select form-select-sm"><option value="">Semua</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(($filters['category'] ?? null)==$c->id)>{{ $c->parent_id ? '↳ ' : '' }}{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label small">Produk</label><select name="product" id="productFilter" class="form-select form-select-sm"><option value="">Semua produk</option>@foreach($products as $p)<option value="{{ $p->id }}" selected>{{ $p->name }}</option>@endforeach</select></div>
    <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">Terapkan</button></div>
    <div class="col-12 d-flex flex-wrap gap-1 small">
        <span class="text-muted me-1">Cepat:</span>
        @foreach(['Hari ini' => [now(), now()], 'Kemarin' => [now()->subDay(), now()->subDay()], '7 hari' => [now()->subDays(6), now()], 'Bulan ini' => [now()->startOfMonth(), now()], 'Bulan lalu' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()], 'Tahun ini' => [now()->startOfYear(), now()], '12 bulan' => [now()->subMonths(11)->startOfMonth(), now()]] as $l => [$a, $b])
            <a href="#" class="badge text-bg-light border text-decoration-none" onclick="rf.from.value='{{ $a->toDateString() }}';rf.to.value='{{ $b->toDateString() }}';rf.submit();return false">{{ $l }}</a>
        @endforeach
    </div>
</form>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-muted">@foreach($meta as $k => $v)<span class="me-3">{{ $k }}: <b class="text-dark">{{ $v }}</b></span>@endforeach</div>
    <div class="btn-group">
        <a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="btn btn-sm btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'print']) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-printer me-1"></i>Print</a>
    </div>
</div>
@if(!empty($report['summary']))@php($s = $report['summary'])
<div class="row g-2 mb-3">
    @foreach(['revenue' => 'Pendapatan bersih', 'cogs' => 'HPP', 'gross_profit' => 'Laba kotor', 'discounts' => 'Diskon', 'tax' => 'Pajak', 'expenses' => 'Pengeluaran', 'operating_profit' => 'Laba operasional'] as $k => $l)
    <div class="col-6 col-md"><div class="card p-2"><div class="small text-muted">{{ $l }}</div><div class="fw-bold {{ in_array($k, ['gross_profit','operating_profit']) && $s[$k] < 0 ? 'text-danger' : '' }}">{{ rupiah($s[$k]) }}</div></div></div>
    @endforeach
    <div class="col-6 col-md"><div class="card p-2"><div class="small text-muted">Margin kotor</div><div class="fw-bold">{{ number_format($s['gross_margin'], 1, ',', '.') }}%</div></div></div>
</div>@endif
@if(!empty($report['chart']) && count($report['rows']))<div class="card mb-3"><div class="card-body"><div class="chart-box"><canvas id="reportChart"></canvas></div></div></div>@endif
<div class="card"><div class="table-responsive">@include('reports._table')</div></div>
@if(!empty($report['note']))<div class="small text-muted mt-2"><i class="bi bi-info-circle me-1"></i>{{ $report['note'] }}</div>@endif
@endsection
@push('scripts')
<script src="{{ asset('assets/js/item-picker.js') }}"></script>
<script>
$(function () {
  // pencarian produk sederhana untuk filter
  const sel = document.getElementById('productFilter');
  sel.addEventListener('mousedown', function (e) { if (this.options.length > 2) return; e.preventDefault();
    Swal.fire({ title: 'Filter produk', input: 'text', inputPlaceholder: 'Ketik nama / kode / barcode', showCancelButton: true }).then(r => { if (!r.isConfirmed || !r.value) return;
      $.get(@json(route('products.data')), { q: r.value }).done(list => { if (!list.length) return toast('info', 'Produk tidak ditemukan'); sel.innerHTML = '<option value="">Semua produk</option>' + list.map(p => `<option value="${p.id}">${$('<div>').text(p.name).html()}</option>`).join(''); sel.value = list[0].id; }); }); });
  @if(!empty($report['chart']) && count($report['rows']))
  const ch = @json($report['chart']); const colors = ['#0f766e', '#f59e0b', '#64748b', '#0369a1', '#7c3aed', '#e11d48', '#15803d', '#a16207', '#334155', '#be185d'];
  new Chart(document.getElementById('reportChart'), { type: ch.type, data: { labels: ch.labels, datasets: ch.datasets.map((d, i) => ({ ...d, backgroundColor: ch.type === 'doughnut' ? colors : colors[i], borderColor: colors[i], borderRadius: 4 })) },
    options: { maintainAspectRatio: false, indexAxis: ch.horizontal ? 'y' : 'x', plugins: { legend: { display: ch.datasets.length > 1 || ch.type === 'doughnut', position: ch.type === 'doughnut' ? 'right' : 'top' } } } });
  @endif
});
</script>
@endpush
