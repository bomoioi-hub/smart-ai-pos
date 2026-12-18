<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Lembar Hitung {{ $opname->opname_no }}</title>
<style>body{font-family:Arial,sans-serif;font-size:11px;margin:10mm}table{width:100%;border-collapse:collapse}th,td{border:1px solid #999;padding:4px}th{background:#eee}.h{display:flex;gap:12px;align-items:center;margin-bottom:8px}img{height:40px}</style></head>
<body><div class="h"><img src="{{ brand_logo_url() }}"><div><b style="font-size:15px">{{ setting('store_name') }}</b><br>LEMBAR HITUNG STOCK OPNAME — {{ $opname->opname_no }}<br>Lokasi: {{ $opname->location->name }} · Dibuat {{ tgl($opname->created_at, true) }}</div></div>
<table><thead><tr><th>No</th><th>Rak</th><th>Kode / Barcode</th><th>Produk</th><th>Satuan</th><th style="width:90px">Fisik</th><th>Catatan</th></tr></thead><tbody>
@foreach($items as $i => $it)<tr><td>{{ $i + 1 }}</td><td>{{ $it->product->storage_location }}</td><td>{{ $it->product->code }}<br>{{ $it->product->barcode }}</td><td>{{ $it->product->name }}</td><td>{{ $it->product->unit->symbol }}</td><td></td><td></td></tr>@endforeach
</tbody></table><br><table style="border:0"><tr><td style="border:0">Petugas hitung:<br><br><br>(________________)</td><td style="border:0">Diperiksa:<br><br><br>(________________)</td></tr></table>
<script>window.onload=()=>window.print()</script></body></html>
