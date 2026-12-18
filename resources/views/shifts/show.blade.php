@extends('layouts.app')
@section('title', 'Shift '.$shift->code)
@section('content')
<div class="d-flex justify-content-between mb-3"><div>{!! status_badge($shift->status) !!} <span class="ms-2">{{ $shift->user->name }} · {{ $shift->register_name }}</span></div>
<a href="{{ route('shifts.print', $shift) }}" target="_blank" class="btn btn-light border"><i class="bi bi-printer me-1"></i>Cetak Laporan Kasir</a></div>
<div class="row g-3">
<div class="col-lg-6"><div class="card"><div class="card-header">Rekonsiliasi kas</div><div class="card-body"><table class="table table-sm mb-0">
<tr><td>Dibuka</td><td class="num">{{ tgl($shift->opened_at, true) }}</td></tr><tr><td>Ditutup</td><td class="num">{{ $shift->closed_at ? tgl($shift->closed_at, true).' oleh '.($shift->closer->name ?? '-') : 'masih buka' }}</td></tr>
<tr><td>Modal awal</td><td class="num">{{ rupiah($summary['opening_balance']) }}</td></tr><tr><td>Penjualan tunai bersih</td><td class="num">{{ rupiah($summary['cash_sales']) }}</td></tr>
<tr><td>Kas masuk</td><td class="num">{{ rupiah($summary['cash_in']) }}</td></tr><tr><td>Kas keluar</td><td class="num">−{{ rupiah($summary['cash_out']) }}</td></tr><tr><td>Refund tunai</td><td class="num">−{{ rupiah($summary['cash_refund']) }}</td></tr>
<tr class="fw-bold"><td>Saldo tunai sistem</td><td class="num">{{ rupiah($summary['expected_cash']) }}</td></tr>
@if($shift->status === 'closed')<tr class="fw-bold"><td>Uang fisik</td><td class="num">{{ rupiah($shift->actual_cash) }}</td></tr><tr class="fw-bold {{ $shift->difference < 0 ? 'text-danger' : '' }}"><td>Selisih</td><td class="num">{{ rupiah($shift->difference) }}</td></tr>@endif
</table></div></div></div>
<div class="col-lg-6"><div class="card mb-3"><div class="card-header">Penjualan</div><div class="card-body"><table class="table table-sm mb-0">
<tr><td>Jumlah transaksi</td><td class="num">{{ $summary['transactions'] }} (void {{ $summary['voided'] }})</td></tr><tr><td>Total penjualan</td><td class="num">{{ rupiah($summary['sales_total']) }}</td></tr>
@foreach($summary['payments'] as $m => $v)<tr><td class="ps-3">{{ payment_method_label($m) }}</td><td class="num">{{ rupiah($v) }}</td></tr>@endforeach</table>
<a href="{{ route('sales.index', ['shift' => $shift->id]) }}" class="small">Lihat transaksi shift ini</a></div></div>
@if($shift->status === 'open' && $shift->user_id === auth()->id())<div class="card"><div class="card-header">Kelola kas</div><div class="card-body">@include('shifts.current', ['summary' => $summary, 'formsOnly' => true])</div></div>@endif
@if($shift->notes)<div class="alert alert-light border small">{!! nl2br(e($shift->notes)) !!}</div>@endif
</div></div>
@endsection
