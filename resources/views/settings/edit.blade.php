@extends('layouts.app')
@section('title', 'Identitas & Pengaturan')
@section('content')
@php($tab = request('tab', 'identity'))
@php($tabs = ($aiOnly ?? false) ? ['ai' => ['cpu', 'Parameter AI']] : ['identity' => ['building', 'Identitas Swalayan'], 'receipt' => ['receipt', 'Struk'], 'tax' => ['percent', 'Pajak & Format'], 'pos' => ['upc-scan', 'Kasir & Loyalitas'], 'ai' => ['cpu', 'Parameter AI'], 'backup' => ['database-down', 'Backup Otomatis']])
<ul class="nav nav-tabs mb-3 flex-nowrap overflow-auto">
    @foreach ($tabs as $k => [$icon, $label])
        <li class="nav-item"><a class="nav-link text-nowrap {{ $tab === $k ? 'active' : '' }}" href="?tab={{ $k }}"><i class="bi bi-{{ $icon }} me-1"></i>{{ $label }}</a></li>
    @endforeach
    @perm('settings.manage')<li class="nav-item"><a class="nav-link text-nowrap" href="{{ route('holidays.index') }}"><i class="bi bi-calendar-event me-1"></i>Hari Libur</a></li>@endperm
</ul>
<form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="card">
    @csrf @method('PUT')
    <input type="hidden" name="tab" value="{{ $tab }}">
    <div class="card-body row g-3">
    @if ($tab === 'identity')
        <div class="col-lg-8 row g-3">
            <div class="col-md-6"><label class="form-label">Nama aplikasi</label><input name="app_name" class="form-control" value="{{ old('app_name', $s['app_name']) }}" required><div class="form-text">Tampil di judul halaman, login, dan laporan.</div></div>
            <div class="col-md-6"><label class="form-label">Nama swalayan</label><input name="store_name" class="form-control" value="{{ old('store_name', $s['store_name']) }}" required></div>
            <div class="col-md-6"><label class="form-label">Nama cabang</label><input name="branch_name" class="form-control" value="{{ old('branch_name', $s['branch_name']) }}"><div class="form-text">Untuk pengembangan multi-cabang di masa depan.</div></div>
            <div class="col-md-6"><label class="form-label">NPWP / Informasi pajak</label><input name="store_npwp" class="form-control" value="{{ old('store_npwp', $s['store_npwp']) }}"></div>
            <div class="col-12"><label class="form-label">Alamat</label><textarea name="store_address" rows="2" class="form-control">{{ old('store_address', $s['store_address']) }}</textarea></div>
            <div class="col-md-6"><label class="form-label">Telepon</label><input name="store_phone" class="form-control" value="{{ old('store_phone', $s['store_phone']) }}"></div>
            <div class="col-md-6"><label class="form-label">Email</label><input name="store_email" type="email" class="form-control" value="{{ old('store_email', $s['store_email']) }}"></div>
            <div class="col-md-6"><label class="form-label">Mata uang</label><input class="form-control" value="Rupiah (IDR)" disabled></div>
        </div>
        <div class="col-lg-4">
            <label class="form-label">Logo swalayan</label>
            <div class="border rounded p-3 text-center mb-2 bg-light"><img id="logoPreview" src="{{ brand_logo_url() }}" style="max-height:110px;max-width:100%"></div>
            <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="form-control" onchange="logoPreview.src=URL.createObjectURL(this.files[0])">
            <div class="form-text">PNG/JPG/WEBP maks. 1 MB, disarankan persegi. Tampil di login, sidebar, struk, laporan, dan halaman cetak.</div>
            @if ($s['store_logo'])<div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="rm"><label for="rm" class="form-check-label small">Kembalikan ke logo default</label></div>@endif
            <label class="form-label mt-3">Favicon</label>
            <div class="d-flex align-items-center gap-2"><img src="{{ brand_favicon_url() }}" style="width:32px;height:32px"><input type="file" name="favicon" accept="image/*" class="form-control"></div>
        </div>
    @elseif ($tab === 'receipt')
        <div class="col-md-4"><label class="form-label">Lebar kertas struk</label><select name="receipt_width" class="form-select">
            <option value="58" @selected($s['receipt_width'] == '58')>Thermal 58 mm</option><option value="80" @selected($s['receipt_width'] == '80')>Thermal 80 mm</option></select></div>
        <div class="col-md-4 d-flex align-items-end"><div class="form-check"><input type="hidden" name="receipt_show_logo" value="0"><input class="form-check-input" type="checkbox" name="receipt_show_logo" value="1" id="sl" @checked($s['receipt_show_logo'] == '1')><label class="form-check-label" for="sl">Tampilkan logo di struk</label></div></div>
        <div class="col-12"><label class="form-label">Footer struk</label><textarea name="receipt_footer" rows="3" class="form-control">{{ old('receipt_footer', $s['receipt_footer']) }}</textarea></div>
    @elseif ($tab === 'tax')
        <div class="col-md-3 d-flex align-items-end"><div class="form-check form-switch"><input type="hidden" name="tax_enabled" value="0"><input class="form-check-input" type="checkbox" name="tax_enabled" value="1" id="te" @checked($s['tax_enabled'] == '1')><label class="form-check-label" for="te">Aktifkan pajak</label></div></div>
        <div class="col-md-3"><label class="form-label">Nama pajak</label><input name="tax_name" class="form-control" value="{{ $s['tax_name'] }}"></div>
        <div class="col-md-3"><label class="form-label">Tarif (%)</label><input name="tax_rate" type="number" step="0.01" class="form-control" value="{{ $s['tax_rate'] }}"></div>
        <div class="col-md-3 d-flex align-items-end"><div class="form-check"><input type="hidden" name="tax_inclusive" value="0"><input class="form-check-input" type="checkbox" name="tax_inclusive" value="1" id="ti" @checked($s['tax_inclusive'] == '1')><label class="form-check-label" for="ti">Harga jual sudah termasuk pajak</label></div></div>
        <div class="col-12"><div class="alert alert-info small mb-0">Bila harga sudah termasuk pajak, total belanja tidak berubah dan nilai pajak ditampilkan sebagai informasi di struk (DPP = total ÷ (1 + tarif)). Bila tidak, pajak ditambahkan di atas total.</div></div>
        <div class="col-md-4"><label class="form-label">Format tanggal</label><select name="date_format" class="form-select">@foreach (['d/m/Y' => '31/12/2026', 'd-m-Y' => '31-12-2026', 'Y-m-d' => '2026-12-31', 'd M Y' => '31 Des 2026'] as $f => $ex)<option value="{{ $f }}" @selected($s['date_format'] === $f)>{{ $ex }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label">Format waktu</label><select name="time_format" class="form-select"><option value="H:i" @selected($s['time_format'] === 'H:i')>23:59</option><option value="H:i:s" @selected($s['time_format'] === 'H:i:s')>23:59:59</option></select></div>
    @elseif ($tab === 'pos')
        <div class="col-md-4"><label class="form-label">1 poin setiap belanja (Rp)</label><input name="points_per_amount" type="number" class="form-control" value="{{ $s['points_per_amount'] }}"></div>
        <div class="col-md-4"><label class="form-label">Nilai tukar 1 poin (Rp)</label><input name="point_value" type="number" class="form-control" value="{{ $s['point_value'] }}"></div>
        <div class="col-md-4"><label class="form-label">Batas diskon manual kasir (%)</label><input name="discount_limit_cashier" type="number" step="0.1" class="form-control" value="{{ $s['discount_limit_cashier'] }}"><div class="form-text">Di atas batas ini butuh PIN supervisor.</div></div>
        <div class="col-md-4 d-flex align-items-end"><div class="form-check"><input type="hidden" name="void_requires_authorization" value="0"><input class="form-check-input" type="checkbox" name="void_requires_authorization" value="1" id="va" @checked($s['void_requires_authorization'] == '1')><label class="form-check-label" for="va">Void & retur wajib otorisasi supervisor</label></div></div>
        <div class="col-md-4"><label class="form-label">Maksimal percobaan login</label><input name="max_login_attempts" type="number" class="form-control" value="{{ $s['max_login_attempts'] }}"><div class="form-text">Akun dikunci 15 menit setelah batas terlampaui.</div></div>
    @elseif ($tab === 'ai')
        <div class="col-md-4"><label class="form-label">Lead time default (hari)</label><input name="ai_lead_time_default" type="number" class="form-control" value="{{ $s['ai_lead_time_default'] }}"><div class="form-text">Dipakai bila supplier/produk tidak punya lead time.</div></div>
        <div class="col-md-4"><label class="form-label">Periode review pemesanan (hari)</label><input name="ai_review_period" type="number" class="form-control" value="{{ $s['ai_review_period'] }}"><div class="form-text">Jarak antar pemesanan rutin.</div></div>
        <div class="col-md-4"><label class="form-label">Tingkat layanan (service level)</label><select name="ai_service_level" class="form-select">@foreach (['0.90' => '90% (z=1,28)', '0.95' => '95% (z=1,65)', '0.975' => '97,5% (z=1,96)', '0.99' => '99% (z=2,33)'] as $v => $l)<option value="{{ $v }}" @selected($s['ai_service_level'] == $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label">Minimal data untuk model ML (hari)</label><input name="ai_min_history_days" type="number" class="form-control" value="{{ $s['ai_min_history_days'] }}"></div>
        <div class="col-md-4"><label class="form-label">Minimal data untuk LSTM (hari)</label><input name="ai_lstm_min_days" type="number" class="form-control" value="{{ $s['ai_lstm_min_days'] }}"><div class="form-text">Di bawah ini LSTM tidak dipaksakan.</div></div>
        <div class="col-md-4"><label class="form-label">Panjang periode uji (hari)</label><input name="ai_test_days" type="number" class="form-control" value="{{ $s['ai_test_days'] }}"><div class="form-text">Data terakhir yang disisihkan untuk evaluasi.</div></div>
    @elseif ($tab === 'backup')
        <div class="col-md-4"><label class="form-label">Jadwal backup otomatis</label><select name="backup_schedule" class="form-select"><option value="off" @selected($s['backup_schedule'] === 'off')>Nonaktif</option><option value="daily" @selected($s['backup_schedule'] === 'daily')>Harian</option><option value="twice_daily" @selected($s['backup_schedule'] === 'twice_daily')>2× sehari (jam di bawah & 12 jam kemudian)</option></select></div>
        <div class="col-md-4"><label class="form-label">Jam backup</label><input name="backup_time" type="time" class="form-control" value="{{ $s['backup_time'] }}"></div>
        <div class="col-md-4"><label class="form-label">Simpan berapa backup terakhir</label><input name="backup_keep" type="number" class="form-control" value="{{ $s['backup_keep'] }}"></div>
        <div class="col-12"><div class="alert alert-info small mb-0">Backup terjadwal berjalan selama komputer server menyala dan <code>jalankan-scheduler.bat</code> aktif (lihat panduan instalasi). Lokasi folder backup diatur lewat <code>BACKUP_PATH</code> di file <code>.env</code> — bisa diarahkan ke hard disk eksternal.</div></div>
    @endif
    </div>
    <div class="card-footer bg-white text-end"><button class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan Pengaturan</button></div>
</form>
@endsection
