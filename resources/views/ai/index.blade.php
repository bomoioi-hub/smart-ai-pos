@extends('layouts.app')
@section('title', 'Dashboard AI — Prediksi Stok')
@section('content')
<div class="card mb-3"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between gap-3 align-items-start">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">@if(!empty($health['disabled']))<span class="badge text-bg-secondary"><i class="bi bi-cloud me-1"></i>Mode hosting</span>@else<span class="badge {{ $health['online'] ? 'text-bg-success' : 'text-bg-danger' }}"><i class="bi bi-circle-fill me-1" style="font-size:.5rem"></i>Layanan AI {{ $health['online'] ? 'aktif' : 'tidak aktif' }}</span>@endif
            @if($health['online'])<span class="small text-muted">TensorFlow {{ $health['data']['tensorflow'] ? ($health['data']['libraries']['tensorflow'] ?? 'ya') : 'tidak tersedia' }} · XGBoost {{ $health['data']['xgboost'] ? 'ya' : 'tidak' }}</span>@endif</div>
            @unless($health['online'])<div class="small {{ !empty($health['disabled']) ? 'text-muted' : 'text-danger' }}">{{ $health['error'] }}</div>@endunless
            <div class="small text-muted">Prediksi terakhir: <b>{{ $latest ? tgl($latest, true) : 'belum ada' }}</b> · periode prediksi 30 hari ke depan · evaluasi validasi time-series ({{ setting('ai_test_days') }} hari × 2 lipatan)</div>
        </div>
        @include('ai._actions')
    </div>
</div></div>

@if(! $latest)
<div class="card"><div class="empty-state"><i class="bi bi-cpu"></i><div class="fw-semibold mb-1">Belum ada hasil prediksi</div>@if(config('smartmart.ai.enabled'))Pastikan layanan AI aktif, lalu klik <b>Train Model</b>.@else Server ini berjalan dalam mode hosting: latih model di komputer lokal (XAMPP + layanan AI), lalu impor tabel hasil AI ke database server.@endif Sistem akan mengevaluasi Moving Average, Exponential Smoothing, Random Forest, XGBoost, dan LSTM per produk, lalu memilih model terbaik.</div></div>
@else
<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3"><a href="{{ route('ai.recommendations', ['filter' => 'risk']) }}" class="text-reset text-decoration-none"><div class="card stat-card"><div class="icon icon-rose"><i class="bi bi-exclamation-octagon"></i></div><div><div class="label">Berisiko kehabisan</div><div class="value">{{ $stats['stockout'] }}</div><div class="sub">stok &lt; kebutuhan selama lead time</div></div></div></a></div>
    <div class="col-6 col-xl-3"><a href="{{ route('ai.recommendations', ['filter' => 'order']) }}" class="text-reset text-decoration-none"><div class="card stat-card"><div class="icon icon-teal"><i class="bi bi-cart-check"></i></div><div><div class="label">Perlu dipesan</div><div class="value">{{ $stats['to_order'] }}</div><div class="sub">± {{ rupiah($stats['order_value']) }}</div></div></div></a></div>
    <div class="col-6 col-xl-3"><a href="{{ route('ai.recommendations', ['filter' => 'overstock']) }}" class="text-reset text-decoration-none"><div class="card stat-card"><div class="icon icon-amber"><i class="bi bi-boxes"></i></div><div><div class="label">Overstock</div><div class="value">{{ $stats['overstock'] }}</div><div class="sub">stok &gt; 60 hari kebutuhan</div></div></div></a></div>
    <div class="col-6 col-xl-3"><div class="card stat-card"><div class="icon icon-violet"><i class="bi bi-bullseye"></i></div><div><div class="label">Akurasi model terpilih</div><div class="value">{{ $avgSelected['smape'] !== null ? number_format(100 - $avgSelected['smape'], 1, ',', '.') .'%' : '-' }}</div><div class="sub">100 − sMAPE · MAPE {{ $avgSelected['mape'] !== null ? number_format($avgSelected['mape'], 1, ',', '.').'%' : '-' }} · MAE {{ number_format((float) $avgSelected['mae'], 2, ',', '.') }}</div></div></div></div>
    <div class="col-6 col-xl-3"><a href="{{ route('ai.recommendations', ['filter' => 'fast']) }}" class="text-reset text-decoration-none"><div class="card stat-card"><div class="icon icon-sky"><i class="bi bi-lightning-charge"></i></div><div><div class="label">Fast moving</div><div class="value">{{ $stats['fast'] }}</div><div class="sub">20% produk tercepat</div></div></div></a></div>
    <div class="col-6 col-xl-3"><a href="{{ route('ai.recommendations', ['filter' => 'slow']) }}" class="text-reset text-decoration-none"><div class="card stat-card"><div class="icon icon-slate"><i class="bi bi-hourglass"></i></div><div><div class="label">Slow moving</div><div class="value">{{ $stats['slow'] }}</div><div class="sub">termasuk tidak terjual 30 hari</div></div></div></a></div>
    <div class="col-6 col-xl-3"><a href="{{ route('ai.recommendations', ['filter' => 'up']) }}" class="text-reset text-decoration-none"><div class="card stat-card"><div class="icon icon-teal"><i class="bi bi-graph-up-arrow"></i></div><div><div class="label">Tren meningkat</div><div class="value">{{ $stats['up'] }}</div><div class="sub">28 hari terakhir &gt; +10%</div></div></div></a></div>
    <div class="col-6 col-xl-3"><div class="card stat-card"><div class="icon icon-amber"><i class="bi bi-calendar-month"></i></div><div><div class="label">Prediksi penjualan 30 hari</div><div class="value">{{ rupiah($stats['forecast_revenue']) }}</div><div class="sub">30 hari lalu: {{ rupiah($stats['actual_revenue']) }}</div></div></div></div>
</div>
<div class="row g-3 mb-3">
    <div class="col-xl-8"><div class="card h-100"><div class="card-header">Penjualan aktual vs prediksi (total unit semua produk)</div><div class="card-body"><div class="chart-box lg"><canvas id="aiChart"></canvas></div>
        <div class="small text-muted mt-2">Garis hijau = prediksi model terpilih tiap produk (dijumlahkan), area = interval ±80%. Diperbarui {{ tgl($latest, true) }}.</div></div></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header d-flex justify-content-between"><span>Model AI yang digunakan</span><a href="{{ route('ai.models') }}" class="small">Perbandingan</a></div><div class="card-body">
        <div class="chart-box sm mb-3"><canvas id="winChart"></canvas></div>
        <table class="table table-sm mb-0"><thead><tr><th>Model</th><th class="num">Terpilih</th><th class="num">MAE rata²</th><th class="num">sMAPE</th></tr></thead><tbody>
        @foreach($labels as $k => $l)@continue($k === 'none')@if(isset($byModel[$k]))<tr><td class="small">{{ $l }}</td><td class="num">{{ $wins[$k] ?? 0 }}</td><td class="num">{{ number_format($byModel[$k]->mae, 2, ',', '.') }}</td><td class="num">{{ $byModel[$k]->smape ? number_format($byModel[$k]->smape, 1, ',', '.').'%' : '-' }}</td></tr>@endif @endforeach
        </tbody></table></div></div></div>
</div>
<div class="row g-3">
    <div class="col-xl-7"><div class="card h-100"><div class="card-header d-flex justify-content-between"><span>Prioritas pembelian</span><a href="{{ route('ai.recommendations', ['filter' => 'order']) }}" class="small">Semua rekomendasi</a></div>
        <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0"><thead><tr><th>Produk</th><th class="num">Stok</th><th class="num">ROP</th><th class="num">Hari tercukupi</th><th class="num">Pesan</th><th>Model</th></tr></thead><tbody>
        @foreach($recs->where('recommended_qty', '>', 0)->sortBy([['stockout_risk', 'desc'], ['days_of_cover', 'asc']])->take(10) as $r)
        <tr><td><a href="{{ route('ai.product', $r->product_id) }}">{{ $r->product->name }}</a> @if($r->stockout_risk)<i class="bi bi-exclamation-circle-fill text-danger" title="Berisiko kehabisan"></i>@endif</td><td class="num">{{ qty($r->stock_on_hand) }}</td><td class="num">{{ qty($r->reorder_point) }}</td>
            <td class="num">{{ $r->days_of_cover !== null ? number_format($r->days_of_cover, 1, ',', '.') : '-' }}</td><td class="num fw-bold text-primary">{{ qty($r->recommended_qty) }} {{ $r->product->unit->symbol }}</td><td class="small">{{ $labels[$r->model_type] ?? $r->model_type }}</td></tr>@endforeach
        </tbody></table></div></div></div>
    <div class="col-xl-5"><div class="card h-100"><div class="card-header">Riwayat proses AI</div><ul class="list-group list-group-flush small">
        @foreach($jobs as $j)<li class="list-group-item"><div class="d-flex justify-content-between"><b>{{ ['train' => 'Train', 'retrain' => 'Retrain', 'predict' => 'Generate Prediction', 'compare' => 'Compare'][$j->type] }}</b>{!! status_badge($j->status) !!}</div>
            <div class="text-muted">{{ tgl($j->created_at, true) }} · {{ $j->user->name ?? 'terjadwal/CLI' }}</div><div class="text-truncate" title="{{ $j->message }}">{{ \Illuminate\Support\Str::limit($j->message, 160) }}</div></li>@endforeach
    </ul></div></div>
</div>
@if($stats['insufficient'])<div class="alert alert-warning small mt-3"><i class="bi bi-info-circle me-1"></i>{{ $stats['insufficient'] }} produk memiliki data historis terbatas/kosong sehingga memakai model baseline atau stok minimum. Hasilnya ditandai di daftar rekomendasi.</div>@endif
@endif
@endsection
@push('scripts')
@if($latest)
<script>
const c = @json($chart);
new Chart(document.getElementById('aiChart'), { type: 'line', data: { labels: c.labels, datasets: [
  { label: 'Batas atas', data: c.upper, borderColor: 'transparent', backgroundColor: 'rgba(15,118,110,.12)', fill: '+1', pointRadius: 0 },
  { label: 'Batas bawah', data: c.lower, borderColor: 'transparent', backgroundColor: 'transparent', fill: false, pointRadius: 0 },
  { label: 'Aktual', data: c.actual, borderColor: '#64748b', backgroundColor: '#64748b', pointRadius: 0, tension: .25, borderWidth: 1.6 },
  { label: 'Prediksi', data: c.forecast, borderColor: '#0f766e', backgroundColor: '#0f766e', pointRadius: 0, tension: .25, borderWidth: 2.4 } ] },
  options: { maintainAspectRatio: false, spanGaps: false, interaction: { mode: 'index', intersect: false }, plugins: { legend: { labels: { filter: i => !i.text.startsWith('Batas') } } } } });
new Chart(document.getElementById('winChart'), { type: 'doughnut', data: { labels: @json(collect($wins)->keys()->map(fn($k) => $labels[$k] ?? $k)), datasets: [{ data: @json(collect($wins)->values()), backgroundColor: ['#0f766e','#f59e0b','#0369a1','#7c3aed','#e11d48','#64748b'] }] },
  options: { maintainAspectRatio: false, plugins: { legend: { position: 'right' } } } });
</script>
@endif
@endpush
