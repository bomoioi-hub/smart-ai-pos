<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>{{ $report['title'] }}</title>
<style>
  @page { margin: 14mm 10mm; } body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #1e293b; }
  .head { border-bottom: 2px solid #0f766e; padding-bottom: 6px; margin-bottom: 8px; } .head td { vertical-align: middle; }
  .store { font-size: 13px; font-weight: bold; } .title { font-size: 12px; font-weight: bold; color: #0f766e; margin: 6px 0 2px; }
  table.data { width: 100%; border-collapse: collapse; } table.data th { background: #0f766e; color: #fff; padding: 4px; text-align: left; font-size: 8px; }
  table.data td { border-bottom: 1px solid #e2e8f0; padding: 3px 4px; } .num { text-align: right; white-space: nowrap; } tfoot td { font-weight: bold; background: #f1f5f9; }
  .meta { color: #475569; } .note { color: #64748b; margin-top: 6px; } .sum td { padding: 2px 8px 2px 0; }
  .footer { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 7px; color: #94a3b8; }
</style></head>
<body>
@php($logo = setting('store_logo') && in_array(strtolower(pathinfo(setting('store_logo'), PATHINFO_EXTENSION)), ['png','jpg','jpeg']) ? public_path(setting('store_logo')) : public_path('images/default-logo.svg'))
<table class="head" width="100%"><tr>
    <td width="60">@if(str_ends_with($logo, '.svg'))<img src="data:image/svg+xml;base64,{{ base64_encode(file_get_contents($logo)) }}" height="44">@else<img src="{{ $logo }}" height="44">@endif</td>
    <td><div class="store">{{ setting('store_name') }}</div><div class="meta">{{ setting('store_address') }} · {{ setting('store_phone') }} · {{ setting('store_email') }}</div></td>
    <td style="text-align:right" class="meta">{{ setting('app_name') }}<br>Dicetak {{ now()->format('d/m/Y H:i') }}<br>oleh {{ auth()->user()->name }}</td>
</tr></table>
<div class="title">{{ $report['title'] }}</div>
<div class="meta">@foreach($meta as $k => $v){{ $k }}: <b>{{ $v }}</b> &nbsp; @endforeach</div><br>
@if(!empty($report['summary']))@php($s = $report['summary'])<table class="sum"><tr>@foreach(['revenue' => 'Pendapatan', 'cogs' => 'HPP', 'gross_profit' => 'Laba kotor', 'expenses' => 'Pengeluaran', 'operating_profit' => 'Laba operasional'] as $k => $l)<td>{{ $l }}: <b>{{ rupiah($s[$k]) }}</b></td>@endforeach</tr></table><br>@endif
@php($fmt = function ($v, $type) { if ($v === null || $v === '') return '-'; return match ($type ?? 'text') { 'money' => rupiah($v, false), 'qty' => qty($v), 'number' => is_numeric($v) ? number_format((float) $v, abs($v - round($v)) > 0.0001 ? 2 : 0, ',', '.') : $v, default => e($v) }; })
<table class="data"><thead><tr>@foreach($report['columns'] as $c)<th class="{{ in_array($c['type'] ?? 'text', ['money','qty','number']) ? 'num' : '' }}">{{ $c['label'] }}</th>@endforeach</tr></thead><tbody>
@forelse($report['rows'] as $row)<tr>@foreach($report['columns'] as $c)<td class="{{ in_array($c['type'] ?? 'text', ['money','qty','number']) ? 'num' : '' }}">{!! $fmt(data_get($row, $c['key']), $c['type'] ?? 'text') !!}</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($report['columns']) }}">Tidak ada data.</td></tr>@endforelse</tbody>
@if(!empty($report['totals']) && count($report['rows']))<tfoot><tr>@foreach($report['columns'] as $i => $c)<td class="{{ in_array($c['type'] ?? 'text', ['money','qty','number']) ? 'num' : '' }}">{!! $i === 0 ? 'TOTAL' : (array_key_exists($c['key'], $report['totals']) ? $fmt($report['totals'][$c['key']], $c['type'] ?? 'text') : '') !!}</td>@endforeach</tr></tfoot>@endif
</table>
@if(!empty($report['note']))<div class="note">Catatan: {{ $report['note'] }}</div>@endif
<div class="footer">{{ setting('store_name') }} — {{ $report['title'] }} — nilai dalam Rupiah (IDR)</div>
</body></html>
