@php($formsOnly = $formsOnly ?? false)
<div class="row g-3">
    @unless($formsOnly)
    <div class="col-md-6">
        <table class="table table-sm mb-2">
            <tr><td>Dibuka</td><td class="num">{{ tgl($shift->opened_at, true) }}</td></tr>
            <tr><td>Modal awal</td><td class="num">{{ rupiah($summary['opening_balance']) }}</td></tr>
            <tr><td>Penjualan tunai (bersih kembalian)</td><td class="num">{{ rupiah($summary['cash_sales']) }}</td></tr>
            <tr><td>Kas masuk</td><td class="num text-success">+{{ rupiah($summary['cash_in']) }}</td></tr>
            <tr><td>Kas keluar</td><td class="num text-danger">−{{ rupiah($summary['cash_out']) }}</td></tr>
            <tr><td>Refund tunai</td><td class="num text-danger">−{{ rupiah($summary['cash_refund']) }}</td></tr>
            <tr class="fw-bold"><td>Saldo tunai menurut sistem</td><td class="num">{{ rupiah($summary['expected_cash']) }}</td></tr>
        </table>
        <div class="small text-muted">{{ $summary['transactions'] }} transaksi · {{ rupiah($summary['sales_total']) }} · void {{ $summary['voided'] }}<br>
            @foreach($summary['payments'] as $m => $v){{ payment_method_label($m) }}: {{ rupiah($v) }}@if(!$loop->last) · @endif @endforeach</div>
    </div>
    @endunless
    <div class="{{ $formsOnly ? 'col-12' : 'col-md-6' }}">
        <form method="POST" action="{{ route('shifts.movement', $shift) }}" class="border rounded p-2 mb-3">@csrf
            <div class="fw-semibold small mb-2">Kas masuk / keluar</div>
            <div class="row g-2"><div class="col-5"><select name="type" class="form-select form-select-sm"><option value="in">Kas masuk</option><option value="out">Kas keluar</option></select></div>
            <div class="col-7"><input name="amount" type="number" min="1" class="form-control form-control-sm" placeholder="Nominal" required></div>
            <div class="col-12"><input name="reason" class="form-control form-control-sm" placeholder="Keterangan (mis. tambah uang receh / beli galon)" required></div>
            <div class="col-8"><input name="expense_category" class="form-control form-control-sm" placeholder="Kategori biaya (bila kas keluar)" list="expcats"><datalist id="expcats"><option>Operasional</option><option>Kebersihan</option><option>Transportasi</option><option>Konsumsi</option><option>Setor ke bank</option></datalist></div>
            <div class="col-4"><button class="btn btn-sm btn-light border w-100">Catat</button></div></div>
        </form>
        <form method="POST" action="{{ route('shifts.close', $shift) }}" class="border border-danger-subtle rounded p-2" data-confirm="Tutup kasir sekarang? Anda tidak dapat bertransaksi lagi di shift ini.">@csrf
            <div class="fw-semibold small mb-2 text-danger">Tutup kasir (rekonsiliasi)</div>
            <label class="form-label small">Uang fisik di laci (hitung manual)</label>
            <input name="actual_cash" type="number" min="0" class="form-control mb-2" required oninput="const d=this.value-{{ $summary['expected_cash'] }};document.getElementById('diffPrev').textContent=rupiah(d);document.getElementById('diffPrev').className=d<0?'text-danger fw-bold':(d>0?'text-warning fw-bold':'text-success fw-bold')">
            <div class="small mb-2">Selisih: <span id="diffPrev">-</span></div>
            <input name="notes" class="form-control form-control-sm mb-2" placeholder="Catatan penutupan">
            <button class="btn btn-danger btn-sm w-100">Tutup Kasir</button>
        </form>
    </div>
</div>
@if($shift->movements->count())
<div class="mt-3 small"><div class="fw-semibold">Riwayat kas masuk/keluar</div>@foreach($shift->movements as $m)<div>{{ $m->created_at->format('H:i') }} · {{ $m->type === 'in' ? '+' : '−' }}{{ rupiah($m->amount) }} · {{ $m->reason }}</div>@endforeach</div>
@endif
