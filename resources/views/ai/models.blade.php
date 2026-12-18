@extends('layouts.app')
@section('title', 'Perbandingan Model AI')
@section('content')
<div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><div class="small text-muted">Evaluasi rolling-origin: model dilatih hanya dengan data sebelum periode uji, lalu memprediksi {{ setting('ai_test_days') }} hari ke depan secara rekursif (2 lipatan). MAPE hanya dihitung pada hari dengan penjualan &gt; 0; sMAPE tetap terdefinisi saat aktual = 0. Hari ketika stok habis tidak dinilai.</div>
@perm('ai.manage')<form method="POST" action="{{ url('ai/run/compare') }}">@csrf<button class="btn btn-outline-primary"><i class="bi bi-bar-chart-steps me-1"></i>Compare Models</button></form>@endperm</div>
@if($summary->isEmpty())<div class="card"><div class="empty-state"><i class="bi bi-bar-chart-steps"></i>Belum ada hasil evaluasi model.</div></div>@else
<div class="row g-3 mb-3">
<div class="col-lg-7"><div class="card h-100"><div class="card-header">Ringkasan per model</div><table class="table mb-0"><thead><tr><th>Model</th><th class="num">Produk dievaluasi</th><th class="num">Menang (MAE terkecil)</th><th class="num">MAE</th><th class="num">RMSE</th><th class="num">MAPE</th><th class="num">sMAPE</th></tr></thead><tbody>
@foreach($order as $m)@if(isset($summary[$m]))<tr><td class="fw-semibold">{{ $labels[$m] }}</td><td class="num">{{ $summary[$m]['n'] }}</td><td class="num">{{ $summary[$m]['wins'] }}</td><td class="num">{{ number_format($summary[$m]['mae'], 3, ',', '.') }}</td><td class="num">{{ number_format($summary[$m]['rmse'], 3, ',', '.') }}</td><td class="num">{{ $summary[$m]['mape'] ? number_format($summary[$m]['mape'], 1, ',', '.').'%' : '-' }}</td><td class="num">{{ $summary[$m]['smape'] ? number_format($summary[$m]['smape'], 1, ',', '.').'%' : '-' }}</td></tr>@endif @endforeach
</tbody></table></div></div>
<div class="col-lg-5"><div class="card h-100"><div class="card-header">MAE rata-rata per model</div><div class="card-body"><div class="chart-box sm"><canvas id="maeChart"></canvas></div></div></div></div></div>
<div class="card"><div class="card-header">Detail per produk (MAE — angka tebal = model terpilih)</div><div class="table-responsive"><table class="table table-sm table-hover mb-0"><thead><tr><th>Produk</th>@foreach($order as $m)<th class="num">{{ $labels[$m] }}</th>@endforeach<th>Terakhir</th></tr></thead><tbody>
@foreach($runs as $pid => $pr)@php($best = $pr->where('status','ok')->whereNotNull('mae')->sortBy('mae')->first())
<tr><td><a href="{{ route('ai.product', $pid) }}">{{ $pr->first()->product->name ?? $pid }}</a></td>
@foreach($order as $m)@php($run = $pr->firstWhere('model_type', $m))<td class="num {{ $run && $run->is_selected ? 'fw-bold text-primary' : '' }} {{ $run && $best && $run->id === $best->id ? 'table-success' : '' }}" title="{{ $run?->status_message }}">
@if(!$run)<span class="text-muted">—</span>@elseif($run->status !== 'ok')<span class="text-danger small">gagal</span>@elseif($run->mae === null)<span class="text-muted small">n/a</span>@else{{ number_format($run->mae, 2, ',', '.') }}@endif</td>@endforeach
<td class="small text-muted">{{ tgl($pr->max('created_at')) }}</td></tr>@endforeach</tbody></table></div></div>
@endif
@endsection
@push('scripts')@if($summary->isNotEmpty())<script>
new Chart(document.getElementById('maeChart'), { type: 'bar', data: { labels: @json(collect($order)->filter(fn($m) => isset($summary[$m]))->map(fn($m) => $labels[$m])->values()),
  datasets: [{ label: 'MAE', data: @json(collect($order)->filter(fn($m) => isset($summary[$m]))->map(fn($m) => round($summary[$m]['mae'], 3))->values()), backgroundColor: '#0f766e', borderRadius: 4 }] },
  options: { maintainAspectRatio: false, indexAxis: 'y', plugins: { legend: { display: false } } } });
</script>@endif @endpush
