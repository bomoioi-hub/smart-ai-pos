@extends('layouts.app')
@section('title', 'Prediksi AI — '.$product->name)
@section('content')
<div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
    <div><a href="{{ route('products.show', $product) }}">{{ $product->code }}</a> · stok {{ qty($product->stock) }} {{ $product->unit?->symbol }} @if($selected)· model terpilih <b>{{ $labels[$selected->model_type] }}</b> ({{ $selected->model_version }})@endif</div>
    <div class="d-flex gap-2">@perm('ai.manage')<form method="POST" action="{{ url('ai/run/retrain') }}">@csrf<input type="hidden" name="product_id" value="{{ $product->id }}"><button class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-repeat me-1"></i>Retrain produk ini</button></form>@endperm
    @if(config('smartmart.ai.enabled'))<a href="{{ route('ai.plot', $product) }}" target="_blank" class="btn btn-sm btn-light border"><i class="bi bi-image me-1"></i>Grafik Matplotlib (PNG)</a>@endif</div>
</div>
@if(!$rec)<div class="card"><div class="empty-state"><i class="bi bi-cpu"></i>Belum ada prediksi untuk produk ini.</div></div>@else
<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="card stat-card"><div><div class="label">Prediksi 7 / 14 / 30 hari</div><div class="value fs-5">{{ qty(round($rec->forecast_7d)) }} / {{ qty(round($rec->forecast_14d)) }} / {{ qty(round($rec->forecast_30d)) }}</div><div class="sub">≈ {{ number_format($rec->avg_daily_demand, 2, ',', '.') }} per hari</div></div></div></div>
    <div class="col-md-3"><div class="card stat-card"><div><div class="label">Reorder point / safety stock</div><div class="value fs-5">{{ qty(round($rec->reorder_point, 1)) }} / {{ qty(round($rec->safety_stock, 1)) }}</div><div class="sub">lead time {{ $rec->lead_time_days }} hari</div></div></div></div>
    <div class="col-md-3"><div class="card stat-card"><div><div class="label">Rekomendasi pesan</div><div class="value fs-5 text-primary">{{ qty($rec->recommended_qty) }} {{ $product->unit?->symbol }}</div><div class="sub">± {{ rupiah($rec->recommended_qty * $product->purchase_price) }}</div></div></div></div>
    <div class="col-md-3"><div class="card stat-card"><div><div class="label">Akurasi (data uji)</div><div class="value fs-5">MAE {{ $selected?->mae !== null ? number_format($selected->mae, 2, ',', '.') : '-' }}</div><div class="sub">RMSE {{ $selected?->rmse !== null ? number_format($selected->rmse, 2, ',', '.') : '-' }} · MAPE {{ $selected?->mape !== null ? number_format($selected->mape, 1, ',', '.').'%' : '-' }}</div></div></div></div>
</div>
<div class="alert {{ $rec->stockout_risk ? 'alert-danger' : 'alert-light border' }} small"><b>Penjelasan:</b> {{ $rec->explanation }} <span class="text-muted">· diperbarui {{ tgl($rec->generated_at, true) }}</span></div>
<div class="card mb-3"><div class="card-header">Aktual 90 hari, prediksi periode uji, dan prediksi 30 hari ke depan</div><div class="card-body"><div class="chart-box lg"><canvas id="pChart"></canvas></div></div></div>
<div class="row g-3">
<div class="col-lg-7"><div class="card h-100"><div class="card-header">Riwayat evaluasi model (data, versi, metrik)</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Waktu</th><th>Model</th><th>Data latih</th><th class="num">n</th><th class="num">MAE</th><th class="num">RMSE</th><th class="num">MAPE</th><th>Status</th></tr></thead><tbody>
@foreach($runs as $r)<tr class="{{ $r->is_selected ? 'table-success' : '' }}"><td class="small">{{ tgl($r->created_at, true) }}</td><td class="small">{{ $labels[$r->model_type] }}@if($r->is_selected) <i class="bi bi-check-circle-fill text-success"></i>@endif</td>
<td class="small">{{ tgl($r->train_start) }}–{{ tgl($r->train_end) }}</td><td class="num">{{ $r->n_observations }}</td><td class="num">{{ $r->mae !== null ? number_format($r->mae, 2, ',', '.') : '-' }}</td><td class="num">{{ $r->rmse !== null ? number_format($r->rmse, 2, ',', '.') : '-' }}</td>
<td class="num">{{ $r->mape !== null ? number_format($r->mape, 1, ',', '.').'%' : '-' }}</td><td class="small" title="{{ $r->status_message }}">{{ $r->status }}@if($r->status_message) <i class="bi bi-info-circle"></i>@endif</td></tr>@endforeach
</tbody></table></div><div class="card-footer bg-white small text-muted">Reproduksibilitas: hash data <code>{{ \Illuminate\Support\Str::limit($selected?->data_hash, 16, '…') }}</code> · seed {{ $selected?->random_seed }} · parameter & versi pustaka tersimpan di setiap baris.</div></div></div>
<div class="col-lg-5"><div class="card h-100"><div class="card-header">Prediksi vs penjualan aktual (sudah terjadi)</div><div class="card-body">
@if($realized->count())<div class="small mb-2">{{ $realized->count() }} hari terverifikasi · MAE di lapangan <b>{{ number_format($realMae, 2, ',', '.') }}</b></div>
<div class="table-responsive" style="max-height:260px"><table class="table table-sm mb-0"><thead><tr><th>Tanggal</th><th class="num">Prediksi</th><th class="num">Aktual</th><th class="num">Selisih</th></tr></thead><tbody>@foreach($realized->reverse() as $r)<tr><td class="small">{{ tgl($r['date']) }}</td><td class="num">{{ number_format($r['pred'], 1, ',', '.') }}</td><td class="num">{{ qty($r['actual']) }}</td><td class="num {{ $r['actual'] - $r['pred'] < 0 ? 'text-danger' : 'text-success' }}">{{ number_format($r['actual'] - $r['pred'], 1, ',', '.') }}</td></tr>@endforeach</tbody></table></div>
@else<div class="text-muted small">Belum ada prediksi yang tanggalnya sudah lewat. Setelah prediksi berjalan beberapa hari, sistem membandingkannya dengan penjualan aktual di sini.</div>@endif
</div></div></div></div>
@endif
@endsection
@push('scripts')@if($rec)<script>
const c = @json($chart);
new Chart(document.getElementById('pChart'), { type: 'line', data: { labels: c.labels, datasets: [
  { label: 'Batas atas', data: c.upper, borderColor: 'transparent', backgroundColor: 'rgba(15,118,110,.13)', fill: '+1', pointRadius: 0 },
  { label: 'Batas bawah', data: c.lower, borderColor: 'transparent', fill: false, pointRadius: 0 },
  { label: 'Aktual', data: c.actual, borderColor: '#64748b', backgroundColor: '#64748b', pointRadius: 1.5, borderWidth: 1.2, tension: .2 },
  { label: 'Prediksi periode uji', data: c.test, borderColor: '#f59e0b', backgroundColor: '#f59e0b', borderDash: [5, 4], pointRadius: 0, borderWidth: 2 },
  { label: 'Prediksi 30 hari', data: c.forecast, borderColor: '#0f766e', backgroundColor: '#0f766e', pointRadius: 0, borderWidth: 2.4, tension: .2 } ] },
  options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, plugins: { legend: { labels: { filter: i => !i.text.startsWith('Batas') } } } } });
</script>@endif @endpush
