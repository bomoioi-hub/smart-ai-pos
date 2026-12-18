@extends('layouts.app')
@section('title', 'Purchase Request')
@section('content')
<div class="d-flex justify-content-between mb-3 flex-wrap gap-2"><form><select name="status" class="form-select" onchange="this.form.submit()"><option value="">Semua status</option>@foreach(['draft','submitted','approved','rejected','converted'] as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{!! strip_tags(status_badge($s)) !!}</option>@endforeach</select></form>
<div class="d-flex gap-2">@perm('ai.view')<a href="{{ route('ai.recommendations') }}" class="btn btn-light border"><i class="bi bi-cpu me-1"></i>Dari Rekomendasi AI</a>@endperm @perm('purchase.request')<a href="{{ route('purchasing.requests.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Buat PR</a>@endperm</div></div>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>No.</th><th>Tanggal</th><th>Sumber</th><th>Pengaju</th><th class="num">Item</th><th>Status</th><th>Disetujui</th></tr></thead><tbody>
@forelse($requests as $r)<tr><td><a href="{{ route('purchasing.requests.show', $r) }}">{{ $r->request_no }}</a></td><td class="small">{{ tgl($r->created_at, true) }}</td><td>@if($r->source==='ai')<span class="badge text-bg-info"><i class="bi bi-cpu"></i> AI</span>@else<span class="badge text-bg-light border">Manual</span>@endif</td>
<td class="small">{{ $r->requester->name }}</td><td class="num">{{ $r->items_count }}</td><td>{!! status_badge($r->status) !!}</td><td class="small">{{ $r->approver?->name }}</td></tr>
@empty<tr><td colspan="7" class="empty-state">Belum ada purchase request.</td></tr>@endforelse</tbody></table></div><div class="card-footer bg-white">{{ $requests->links() }}</div></div>
@endsection
