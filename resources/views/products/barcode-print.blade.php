<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><title>Label Barcode</title>
<style>
  body { font-family: Arial, sans-serif; margin: 8mm; }
  .grid { display: flex; flex-wrap: wrap; gap: 2mm; }
  .label { border: 1px dashed #bbb; padding: 1.5mm; text-align: center; box-sizing: border-box; overflow: hidden; page-break-inside: avoid; }
  .small { width: 38mm; height: 21mm; font-size: 7px; } .medium { width: 50mm; height: 30mm; font-size: 9px; } .large { width: 64mm; height: 38mm; font-size: 11px; }
  .label svg { max-width: 100%; height: auto; } .name { font-weight: bold; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .price { font-weight: bold; font-size: 1.35em; } .code { font-family: monospace; }
  .toolbar { margin-bottom: 6mm; } @media print { .toolbar { display: none; } .label { border-color: transparent; } body { margin: 0; } }
</style></head>
<body>
<div class="toolbar"><button onclick="window.print()">Cetak</button> {{ count($labels) }} label</div>
<div class="grid">
@foreach($labels as $l)
<div class="label {{ $size }}">
    <div class="name">{{ $l['product']->name }}</div>
    {!! $l['svg'] !!}
    <div class="code">{{ $l['product']->barcode }}</div>
    @if($showPrice)<div class="price">{{ rupiah($l['product']->selling_price) }}</div>@endif
</div>
@endforeach
</div>
<script>window.onload = () => setTimeout(() => window.print(), 300);</script>
</body></html>
