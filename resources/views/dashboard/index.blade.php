@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php($showFinance = auth()->user()->hasPermission('dashboard.finance'))
@php($delta = $stats['sales_yesterday'] > 0 ? ($stats['sales_today'] - $stats['sales_yesterday']) / $stats['sales_yesterday'] * 100 : null)
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <div class="text-muted small">{{ now()->translatedFormat('l, d F Y') }}</div>
        <div class="fw-semibold">Selamat bekerja, {{ auth()->user()->name }}.</div>
    </div>
    @if ($stats['own_only'])<span class="badge text-bg-light border">Angka penjualan = transaksi Anda hari ini</span>@endif
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3"><div class="card stat-card"><div class="icon icon-teal"><i class="bi bi-cash-stack"></i></div><div>
        <div class="label">Penjualan hari ini</div><div class="value">{{ rupiah($stats['sales_today']) }}</div>
        <div class="sub">@if(!is_null($delta))<span class="{{ $delta >= 0 ? 'text-success' : 'text-danger' }}"><i class="bi bi-arrow-{{ $delta >= 0 ? 'up' : 'down' }}"></i> {{ number_format(abs($delta), 1, ',', '.') }}%</span> vs kemarin @else &nbsp; @endif</div></div></div></div>
    <div class="col-6 col-xl-3"><div class="card stat-card"><div class="icon icon-sky"><i class="bi bi-receipt"></i></div><div>
        <div class="label">Total transaksi</div><div class="value">{{ number_format($stats['transactions'], 0, ',', '.') }}</div><div class="sub">Rata-rata {{ rupiah($stats['avg_ticket']) }}</div></div></div></div>
    @if ($showFinance)
    <div class="col-6 col-xl-3"><div class="card stat-card"><div class="icon icon-violet"><i class="bi bi-graph-up-arrow"></i></div><div>
        <div class="label">Laba kotor hari ini</div><div class="value">{{ rupiah($stats['gross_profit']) }}</div><div class="sub">Penjualan bersih − HPP</div></div></div></div>
    <div class="col-6 col-xl-3"><div class="card stat-card"><div class="icon icon-amber"><i class="bi bi-box2"></i></div><div>
        <div class="label">Nilai persediaan</div><div class="value">{{ rupiah($stats['inventory_value']) }}</div><div class="sub">Pembelian hari ini {{ rupiah($stats['purchases_today']) }}</div></div></div></div>
    @endif
    <div class="col-6 col-xl-3"><div class="card stat-card"><div class="icon icon-slate"><i class="bi bi-box-seam"></i></div><div>
        <div class="label">Produk aktif</div><div class="value">{{ number_format($stats['active_products'], 0, ',', '.') }}</div><div class="sub">{{ $stats['near_expiry'] }} batch ≤ 30 hari kedaluwarsa</div></div></div></div>
    <div class="col-6 col-xl-3"><a href="{{ route('inventory.stock', ['status' => 'low']) }}" class="text-decoration-none text-reset"><div class="card stat-card"><div class="icon icon-amber"><i class="bi bi-exclamation-triangle"></i></div><div>
        <div class="label">Hampir habis</div><div class="value">{{ $stats['low_stock'] }}</div><div class="sub">Stok ≤ minimum</div></div></div></a></div>
    <div class="col-6 col-xl-3"><a href="{{ route('inventory.stock', ['status' => 'out']) }}" class="text-decoration-none text-reset"><div class="card stat-card"><div class="icon icon-rose"><i class="bi bi-x-octagon"></i></div><div>
        <div class="label">Stok habis</div><div class="value">{{ $stats['out_of_stock'] }}</div><div class="sub">Perlu segera dipesan</div></div></div></a></div>
    <div class="col-6 col-xl-3"><a href="{{ route('purchasing.orders.index', ['status' => 'pending_approval']) }}" class="text-decoration-none text-reset"><div class="card stat-card"><div class="icon icon-sky"><i class="bi bi-hourglass-split"></i></div><div>
        <div class="label">Menunggu persetujuan</div><div class="value">{{ $stats['pending_po'] + $stats['pending_pr'] }}</div><div class="sub">{{ $stats['pending_po'] }} PO · {{ $stats['pending_pr'] }} PR</div></div></div></a></div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-8"><div class="card h-100"><div class="card-header d-flex justify-content-between"><span>Penjualan harian (30 hari)</span><span class="text-muted small fw-normal">Rp & jumlah transaksi</span></div>
        <div class="card-body"><div class="chart-box"><canvas id="chartDaily"></canvas></div></div></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header d-flex justify-content-between align-items-center"><span><i class="bi bi-cpu me-1 text-primary"></i>Ringkasan prediksi AI</span>
        @perm('ai.view')<a href="{{ route('ai.index') }}" class="small">Detail</a>@endperm</div>
        <div class="card-body">
        @if ($aiSummary)
            <div class="small text-muted mb-3">Diperbarui {{ tgl($aiSummary['generated_at'], true) }}</div>
            <div class="row g-2 text-center mb-3">
                <div class="col-4"><div class="border rounded p-2"><div class="fs-4 fw-bold text-danger">{{ $aiSummary['stockout'] }}</div><div class="small text-muted">Risiko habis</div></div></div>
                <div class="col-4"><div class="border rounded p-2"><div class="fs-4 fw-bold text-warning">{{ $aiSummary['overstock'] }}</div><div class="small text-muted">Overstock</div></div></div>
                <div class="col-4"><div class="border rounded p-2"><div class="fs-4 fw-bold text-primary">{{ $aiSummary['to_order'] }}</div><div class="small text-muted">Perlu dipesan</div></div></div>
            </div>
            <div class="d-flex justify-content-between small"><span class="text-muted">Estimasi nilai pembelian</span><span class="fw-semibold">{{ rupiah($aiSummary['order_value']) }}</span></div>
        @else
            <div class="empty-state"><i class="bi bi-cpu"></i>Belum ada prediksi. @if(config('smartmart.ai.enabled'))Jalankan <b>Train Model</b> dan <b>Generate Prediction</b> di Dashboard AI.@else Impor hasil AI dari komputer lokal (mode hosting).@endif</div>
        @endif
        </div></div></div>
</div>

<div class="row g-3 mb-3">
    @if ($showFinance)
    <div class="col-xl-6"><div class="card h-100"><div class="card-header">Penjualan & HPP bulanan (12 bulan)</div><div class="card-body"><div class="chart-box"><canvas id="chartMonthly"></canvas></div></div></div></div>
    @endif
    <div class="col-xl-{{ $showFinance ? 6 : 12 }}"><div class="card h-100"><div class="card-header">Pergerakan stok (14 hari, unit)</div><div class="card-body"><div class="chart-box"><canvas id="chartMovement"></canvas></div></div></div></div>
</div>

<div class="row g-3">
    <div class="col-xl-4"><div class="card h-100"><div class="card-header">Produk paling laris (30 hari)</div>
        <div class="table-responsive"><table class="table table-sm table-hover mb-0"><thead><tr><th>Produk</th><th class="num">Terjual</th><th class="num">Omzet</th></tr></thead><tbody>
        @forelse ($top as $t)<tr><td class="text-truncate" style="max-width:180px">{{ $t->product_name }}</td><td class="num">{{ qty($t->qty) }}</td><td class="num">{{ rupiah($t->revenue) }}</td></tr>
        @empty<tr><td colspan="3" class="text-center text-muted py-3">Belum ada penjualan.</td></tr>@endforelse
        </tbody></table></div></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header">Produk kurang laku (30 hari)</div>
        <div class="table-responsive"><table class="table table-sm table-hover mb-0"><thead><tr><th>Produk</th><th class="num">Terjual</th><th class="num">Stok</th></tr></thead><tbody>
        @foreach ($slow as $s)<tr><td class="text-truncate" style="max-width:180px">{{ $s['name'] }}</td><td class="num">{{ qty($s['sold']) }}</td><td class="num">{{ qty($s['stock']) }}</td></tr>@endforeach
        </tbody></table></div></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header d-flex justify-content-between"><span>Rekomendasi pembelian AI</span>@perm('ai.view')<a class="small" href="{{ route('ai.recommendations') }}">Semua</a>@endperm</div>
        <div class="table-responsive"><table class="table table-sm table-hover mb-0"><thead><tr><th>Produk</th><th class="num">Stok</th><th class="num">Pesan</th></tr></thead><tbody>
        @forelse ($recommendations as $r)<tr><td class="text-truncate" style="max-width:180px">@if($r->stockout_risk)<i class="bi bi-exclamation-circle-fill text-danger me-1" title="Berisiko kehabisan"></i>@endif{{ $r->product->name }}</td>
            <td class="num">{{ qty($r->stock_on_hand) }}</td><td class="num fw-semibold">{{ qty($r->recommended_qty) }}</td></tr>
        @empty<tr><td colspan="3" class="text-center text-muted py-3">Belum ada rekomendasi.</td></tr>@endforelse
        </tbody></table></div></div></div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
  const money = v => 'Rp ' + Math.round(v).toLocaleString('id-ID');
  const short = v => v >= 1e9 ? (v/1e9).toFixed(1)+' M' : v >= 1e6 ? (v/1e6).toFixed(1)+' jt' : v >= 1e3 ? (v/1e3).toFixed(0)+' rb' : v;
  $.get(@json(route('dashboard.charts'))).done(function (d) {
    new Chart(document.getElementById('chartDaily'), { data: { labels: d.daily.labels, datasets: [
      { type: 'bar', label: 'Penjualan', data: d.daily.total, backgroundColor: 'rgba(15,118,110,.75)', borderRadius: 4, yAxisID: 'y' },
      { type: 'line', label: 'Transaksi', data: d.daily.trx, borderColor: '#f59e0b', backgroundColor: '#f59e0b', tension: .3, pointRadius: 2, yAxisID: 'y1' } ] },
      options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, plugins: { tooltip: { callbacks: { label: c => c.dataset.yAxisID === 'y' ? ' Penjualan: ' + money(c.raw) : ' Transaksi: ' + c.raw } } },
        scales: { y: { ticks: { callback: short } }, y1: { position: 'right', grid: { drawOnChartArea: false } } } } });
    if (document.getElementById('chartMonthly')) new Chart(document.getElementById('chartMonthly'), { type: 'bar', data: { labels: d.monthly.labels, datasets: [
      { label: 'Penjualan', data: d.monthly.total, backgroundColor: 'rgba(15,118,110,.8)', borderRadius: 4 },
      { label: 'HPP', data: d.monthly.cost, backgroundColor: 'rgba(148,163,184,.7)', borderRadius: 4 } ] },
      options: { maintainAspectRatio: false, plugins: { tooltip: { callbacks: { label: c => ' ' + c.dataset.label + ': ' + money(c.raw) } } }, scales: { y: { ticks: { callback: short } } } } });
    new Chart(document.getElementById('chartMovement'), { type: 'line', data: { labels: d.movement.labels, datasets: [
      { label: 'Masuk', data: d.movement.in, borderColor: '#0f766e', backgroundColor: 'rgba(15,118,110,.12)', fill: true, tension: .3 },
      { label: 'Keluar', data: d.movement.out, borderColor: '#e11d48', backgroundColor: 'rgba(225,29,72,.08)', fill: true, tension: .3 } ] },
      options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false } } });
  });
});
</script>
@endpush
