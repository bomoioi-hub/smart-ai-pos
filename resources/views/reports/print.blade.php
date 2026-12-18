<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>{{ $report['title'] }}</title>
<link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/bootstrap.min.css') }}"><link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
<style>body{background:#fff;font-size:11px;padding:10mm}.table{font-size:10px}@media print{body{padding:0}}@page{size:A4 landscape;margin:10mm}</style></head>
<body>
<div class="d-flex align-items-center gap-3 border-bottom border-2 pb-2 mb-2" style="border-color:#0f766e!important"><img src="{{ brand_logo_url() }}" style="height:52px">
<div class="flex-fill"><div class="fw-bold fs-5">{{ setting('store_name') }}</div><div class="small text-muted">{{ setting('store_address') }} · {{ setting('store_phone') }}</div></div>
<div class="text-end small text-muted">{{ setting('app_name') }}<br>Dicetak {{ now()->format('d/m/Y H:i') }} oleh {{ auth()->user()->name }}</div></div>
<h5 class="fw-bold text-primary mb-1">{{ $report['title'] }}</h5>
<div class="small mb-3">@foreach($meta as $k => $v)<span class="me-3">{{ $k }}: <b>{{ $v }}</b></span>@endforeach</div>
@include('reports._table')
@if(!empty($report['note']))<div class="small text-muted mt-2">{{ $report['note'] }}</div>@endif
<script>window.onload = () => window.print();</script>
</body></html>
