<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Kasir — {{ $appName }}</title>
    <link rel="icon" href="{{ brand_favicon_url() }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('assets/css/pos.css') }}?v=1">
</head>
<body class="pos-body">
@php($u = auth()->user())
<header class="pos-header">
    <div class="d-flex align-items-center gap-2">
        <img src="{{ brand_logo_url() }}" alt="" class="pos-logo">
        <div class="lh-sm"><div class="fw-bold">{{ setting('store_name') }}</div><div class="small opacity-75">{{ $appName }}</div></div>
    </div>
    <div class="d-flex align-items-center gap-3 small">
        @if($shift)<span class="d-none d-md-inline"><i class="bi bi-person-badge me-1"></i>{{ $u->name }} · {{ $shift->register_name }} · <span class="opacity-75">{{ $shift->code }}</span></span>@endif
        <span id="clock" class="fw-semibold d-none d-sm-inline"></span>
        @if($shift)<button class="btn btn-sm btn-outline-light" id="btnShift" title="Kas masuk/keluar & tutup kasir"><i class="bi bi-cash-coin"></i> <span class="d-none d-lg-inline">Kas</span></button>@endif
        <a href="{{ route('sales.index') }}" class="btn btn-sm btn-outline-light" target="_blank"><i class="bi bi-clock-history"></i> <span class="d-none d-lg-inline">Riwayat</span></a>
        @if($u->hasPermission('dashboard.view'))<a href="{{ route('dashboard') }}" class="btn btn-sm btn-light"><i class="bi bi-grid"></i> <span class="d-none d-lg-inline">Menu</span></a>
        @else<form method="POST" action="{{ route('logout') }}" class="d-inline">@csrf<button class="btn btn-sm btn-light"><i class="bi bi-box-arrow-right"></i> Keluar</button></form>@endif
    </div>
</header>

@if(! $shift)
<main class="container py-5" style="max-width:520px">
    <div class="card shadow-sm"><div class="card-body p-4">
        <h5 class="fw-bold mb-1"><i class="bi bi-unlock me-1 text-primary"></i>Buka Kasir</h5>
        <p class="text-muted small">Hitung uang modal di laci sebelum mulai bertransaksi. Semua transaksi Anda akan dicatat ke shift ini.</p>
        @include('partials.flash')
        <form method="POST" action="{{ route('shifts.open') }}">@csrf
            <div class="mb-3"><label class="form-label">Nama mesin kasir</label><input name="register_name" class="form-control" value="Kasir 1" required></div>
            <div class="mb-3"><label class="form-label">Modal awal (Rp)</label><input name="opening_balance" type="number" min="0" step="500" class="form-control form-control-lg" value="500000" required autofocus></div>
            <div class="mb-3"><label class="form-label">Catatan</label><input name="notes" class="form-control"></div>
            <button class="btn btn-primary btn-lg w-100">Buka Kasir & Mulai Transaksi</button>
        </form>
    </div></div>
</main>
@else
<main class="pos-main">
    <section class="pos-left">
        <div class="pos-scan">
            <div class="input-group input-group-lg">
                <span class="input-group-text bg-white"><i class="bi bi-upc-scan"></i></span>
                <input type="text" id="scan" class="form-control" placeholder="Scan barcode / ketik nama produk lalu Enter   (F2)" autocomplete="off" autofocus>
                <input type="number" id="scanQty" class="form-control" style="max-width:90px" value="1" min="0.001" step="any" title="Jumlah untuk scan berikutnya (F3)">
            </div>
            <div id="searchResults" class="list-group shadow pos-results d-none"></div>
        </div>
        <div class="pos-cart">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th style="width:36px">#</th><th>Produk</th><th class="num" style="width:110px">Harga</th><th class="text-center" style="width:150px">Qty</th><th class="num" style="width:110px">Diskon</th><th class="num" style="width:120px">Subtotal</th><th style="width:40px"></th></tr></thead>
                <tbody id="cartBody"></tbody>
            </table>
            <div id="cartEmpty" class="empty-state"><i class="bi bi-cart3"></i>Keranjang kosong. Scan barcode untuk memulai.</div>
        </div>
        <div class="pos-shortcuts small text-muted">
            <span><kbd>F2</kbd> Cari</span><span><kbd>F3</kbd> Qty</span><span><kbd>F4</kbd> Pelanggan</span><span><kbd>F6</kbd> Diskon</span>
            <span><kbd>F7</kbd> Ditahan</span><span><kbd>F8</kbd> Tahan</span><span><kbd>F9</kbd> Bayar</span><span><kbd>Esc</kbd> Batal</span>
        </div>
    </section>

    <aside class="pos-right">
        <div class="card mb-2"><div class="card-body py-2">
            <div class="d-flex justify-content-between align-items-center">
                <div><div class="small text-muted">Pelanggan</div><div class="fw-semibold" id="custName">Umum</div><div class="small text-primary" id="custInfo"></div></div>
                <div class="d-flex gap-1"><button class="btn btn-sm btn-outline-primary" id="btnCustomer"><i class="bi bi-person-search"></i> F4</button><button class="btn btn-sm btn-light d-none" id="btnCustClear"><i class="bi bi-x"></i></button></div>
            </div>
        </div></div>

        <div class="card mb-2"><div class="card-body py-2 small">
            <div class="d-flex justify-content-between"><span>Subtotal (<span id="itemCount">0</span> item)</span><span id="sSubtotal">Rp 0</span></div>
            <div class="d-flex justify-content-between text-success d-none" id="rowPromo"><span>Promo</span><span id="sPromo"></span></div>
            <div class="d-flex justify-content-between text-success d-none" id="rowItemDisc"><span>Diskon item</span><span id="sItemDisc"></span></div>
            <div class="d-flex justify-content-between text-success d-none" id="rowTrxDisc"><span>Diskon transaksi</span><span id="sTrxDisc"></span></div>
            <div class="d-flex justify-content-between text-success d-none" id="rowVoucher"><span>Voucher <span id="sVoucherCode"></span></span><span id="sVoucher"></span></div>
            <div class="d-flex justify-content-between text-success d-none" id="rowPoints"><span>Tukar poin</span><span id="sPoints"></span></div>
            <div class="d-flex justify-content-between text-muted d-none" id="rowTax"><span id="sTaxLabel">Pajak</span><span id="sTax"></span></div>
        </div></div>

        <div class="pos-total mb-2"><div class="small">TOTAL BAYAR</div><div id="sTotal">Rp 0</div></div>

        <div class="row g-2 mb-2">
            <div class="col-6"><button class="btn btn-light border w-100" id="btnTrxDisc"><i class="bi bi-percent"></i> Diskon <kbd>F6</kbd></button></div>
            <div class="col-6"><button class="btn btn-light border w-100" id="btnVoucher"><i class="bi bi-ticket-perforated"></i> Voucher</button></div>
            <div class="col-6"><button class="btn btn-light border w-100" id="btnHold"><i class="bi bi-pause-circle"></i> Tahan <kbd>F8</kbd></button></div>
            <div class="col-6"><button class="btn btn-light border w-100 position-relative" id="btnHeld"><i class="bi bi-inboxes"></i> Ditahan <kbd>F7</kbd>
                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger {{ $heldCount ? '' : 'd-none' }}" id="heldCount">{{ $heldCount }}</span></button></div>
            <div class="col-6"><button class="btn btn-light border w-100" id="btnPoints"><i class="bi bi-star"></i> Tukar Poin</button></div>
            <div class="col-6"><button class="btn btn-outline-danger w-100" id="btnCancel"><i class="bi bi-x-circle"></i> Batal <kbd>Esc</kbd></button></div>
        </div>
        <button class="btn btn-primary btn-lg w-100 py-3 fw-bold" id="btnPay" disabled><i class="bi bi-wallet2 me-1"></i> BAYAR <kbd class="bg-white text-primary">F9</kbd></button>
        <div class="small text-muted mt-2 text-center" id="lastSale"></div>
    </aside>
</main>

{{-- Modal pembayaran --}}
<div class="modal fade" id="payModal" tabindex="-1" data-bs-backdrop="static"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Pembayaran</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="row g-3">
            <div class="col-md-5">
                <div class="pos-total mb-3"><div class="small">TOTAL</div><div id="payTotal">Rp 0</div></div>
                <div class="small text-muted mb-1">Uang tunai cepat</div>
                <div class="d-flex flex-wrap gap-2" id="quickCash"></div>
            </div>
            <div class="col-md-7">
                <table class="table table-sm align-middle"><thead><tr><th>Metode</th><th>Nominal</th><th>Ref.</th><th></th></tr></thead><tbody id="payRows"></tbody></table>
                <button class="btn btn-sm btn-light border" id="addPayRow"><i class="bi bi-plus"></i> Pembayaran campuran</button>
                <div class="mt-3 p-3 rounded bg-light">
                    <div class="d-flex justify-content-between"><span>Dibayar</span><b id="payPaid">Rp 0</b></div>
                    <div class="d-flex justify-content-between text-danger" id="payRemainRow"><span>Kurang</span><b id="payRemain">Rp 0</b></div>
                    <div class="d-flex justify-content-between text-success fs-4" id="payChangeRow"><span>Kembalian</span><b id="payChange">Rp 0</b></div>
                </div>
            </div>
        </div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal">Kembali</button><button class="btn btn-primary btn-lg px-5" id="confirmPay" disabled>Selesaikan <kbd class="bg-white text-primary">Enter</kbd></button></div>
</div></div></div>

{{-- Modal pelanggan --}}
<div class="modal fade" id="custModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Pilih Pelanggan / Member</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><input id="custSearch" class="form-control mb-2" placeholder="Nama / no. HP / scan kartu member">
        <div class="list-group" id="custResults"></div>
        @if($u->hasPermission('customers.manage'))
        <details class="mt-3"><summary class="small text-primary">+ Daftarkan member baru</summary>
            <form id="newCustForm" class="row g-2 mt-1"><div class="col-6"><input name="name" class="form-control form-control-sm" placeholder="Nama" required></div><div class="col-6"><input name="phone" class="form-control form-control-sm" placeholder="No. HP"></div>
            <input type="hidden" name="is_member" value="1"><div class="col-12"><button class="btn btn-sm btn-primary w-100">Simpan & Pilih</button></div></form></details>
        @endif
    </div>
</div></div></div>

{{-- Modal transaksi ditahan --}}
<div class="modal fade" id="heldModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Transaksi Ditahan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body p-0"><div class="list-group list-group-flush" id="heldList"></div></div>
</div></div></div>

{{-- Modal kas / tutup kasir --}}
<div class="modal fade" id="shiftModal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Kas — {{ $shift->code }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><div id="shiftBody">Memuat…</div></div>
</div></div></div>

<iframe id="printFrame" title="cetak" style="position:absolute;width:0;height:0;border:0;left:-9999px"></iframe>
@endif

<script src="{{ asset('assets/vendor/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('assets/vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('assets/vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
<script>
window.APP = { csrf: @json(csrf_token()) };
window.POS = {
    urls: {
        search: @json(route('pos.search')), scan: @json(route('pos.scan')), customers: @json(route('pos.customers')), calculate: @json(route('pos.calculate')),
        checkout: @json(route('pos.checkout')), held: @json(route('pos.held')), hold: @json(route('pos.hold')), resume: @json(url('pos/held')),
        customerStore: @json(route('customers.store')), shift: @json(route('shifts.current')),
    },
    canDiscount: @json($u->hasPermission('pos.discount')),
    discountLimit: {{ (float) setting('discount_limit_cashier', 10) }},
    pointValue: {{ (float) setting('point_value', 100) }},
};
</script>
<script src="{{ asset('assets/js/app.js') }}?v=1"></script>
@if($shift)<script src="{{ asset('assets/js/pos.js') }}?v=1"></script>@endif
<script>setInterval(() => { const c = document.getElementById('clock'); if (c) c.textContent = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' }); }, 1000);</script>
</body>
</html>
