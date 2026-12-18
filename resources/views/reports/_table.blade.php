@php($fmt = function ($v, $type) { if ($v === null || $v === '') return '-'; return match ($type ?? 'text') { 'money' => rupiah($v), 'qty' => qty($v), 'number' => is_numeric($v) ? number_format((float) $v, abs($v - round($v)) > 0.0001 ? 2 : 0, ',', '.') : $v, default => e($v) }; })
<table class="table table-sm table-hover align-middle mb-0 report-table">
    <thead><tr>@foreach($report['columns'] as $c)<th class="{{ in_array($c['type'] ?? 'text', ['money','qty','number']) ? 'num' : '' }}">{{ $c['label'] }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse($report['rows'] as $row)<tr>@foreach($report['columns'] as $c)<td class="{{ in_array($c['type'] ?? 'text', ['money','qty','number']) ? 'num' : '' }}">{!! $fmt(data_get($row, $c['key']), $c['type'] ?? 'text') !!}</td>@endforeach</tr>
    @empty<tr><td colspan="{{ count($report['columns']) }}" class="text-center text-muted py-4">Tidak ada data untuk filter ini.</td></tr>@endforelse
    </tbody>
    @if(!empty($report['totals']) && count($report['rows']))
    <tfoot><tr class="fw-bold table-light">@foreach($report['columns'] as $i => $c)<td class="{{ in_array($c['type'] ?? 'text', ['money','qty','number']) ? 'num' : '' }}">{!! $i === 0 ? 'TOTAL' : (array_key_exists($c['key'], $report['totals']) ? $fmt($report['totals'][$c['key']], $c['type'] ?? 'text') : '') !!}</td>@endforeach</tr></tfoot>
    @endif
</table>
