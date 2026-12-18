<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — {{ $appName }}</title>
    <link rel="icon" href="{{ brand_favicon_url() }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}?v=1">
</head>
<body>
<div class="auth-wrap">
    <section class="auth-hero">
        <div class="d-flex align-items-center gap-3">
            <img src="{{ brand_logo_url() }}" alt="Logo" style="width:56px;height:56px;border-radius:12px;background:#fff;object-fit:contain">
            <div><div class="fw-bold fs-5 text-white">{{ setting('store_name') }}</div><div class="small opacity-75">{{ setting('store_address') }}</div></div>
        </div>
        <div>
            <h1>{{ $appName }}</h1>
            <p class="lead opacity-75 mb-4">Kasir cepat, stok terkendali, dan prediksi kebutuhan barang berbasis AI — berjalan sepenuhnya di komputer toko Anda, tanpa internet.</p>
            <div class="row g-3 small">
                <div class="col-6"><i class="bi bi-upc-scan me-2"></i>Kasir dengan barcode scanner</div>
                <div class="col-6"><i class="bi bi-boxes me-2"></i>Stok batch &amp; FEFO</div>
                <div class="col-6"><i class="bi bi-cpu me-2"></i>Prediksi permintaan LSTM</div>
                <div class="col-6"><i class="bi bi-shield-lock me-2"></i>Hak akses &amp; audit log</div>
            </div>
        </div>
        <div class="small opacity-50">Open source · Lisensi MIT</div>
    </section>
    <section class="auth-form">
        <div class="box">
            <div class="text-center d-md-none mb-3"><img src="{{ brand_logo_url() }}" style="width:64px"></div>
            <h2 class="h4 fw-bold mb-1">Masuk</h2>
            <p class="text-muted mb-4">Gunakan akun yang diberikan administrator.</p>
            @include('partials.flash')
            <form method="POST" action="{{ route('login.attempt') }}" autocomplete="off">
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="username">Username</label>
                    <div class="input-group"><span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input type="text" class="form-control" id="username" name="username" value="{{ old('username') }}" required autofocus></div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password">Kata sandi</label>
                    <div class="input-group"><span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password" required>
                        <button class="btn btn-outline-secondary" type="button" onclick="const p=document.getElementById('password');p.type=p.type==='password'?'text':'password'" aria-label="Tampilkan"><i class="bi bi-eye"></i></button></div>
                </div>
                <div class="form-check mb-4"><input class="form-check-input" type="checkbox" name="remember" id="remember"><label class="form-check-label" for="remember">Ingat saya di komputer ini</label></div>
                <button class="btn btn-primary w-100 py-2 fw-semibold">Masuk</button>
            </form>
            @if($demoUsers->isNotEmpty())
            <div class="border rounded-3 p-3 mt-4 bg-light">
                <div class="fw-semibold mb-1"><i class="bi bi-play-circle me-1 text-primary"></i>Akun demo</div>
                <div class="small text-muted mb-2">Klik salah satu peran untuk mengisi form. Kata sandi semua akun: <code>{{ config('smartmart.demo.password') }}</code>. PIN supervisor (void, retur, diskon besar): <code>{{ config('smartmart.demo.pin') }}</code>.</div>
                <div class="d-flex flex-wrap gap-1">
                    @foreach($demoUsers as $u)
                    <button type="button" class="btn btn-sm btn-outline-primary demo-login" data-u="{{ $u->username }}" title="{{ $u->name }} ({{ $u->username }})">{{ $u->role->name ?? $u->username }} <span class="opacity-75 small">· {{ $u->username }}</span>@if($u->pin) <i class="bi bi-key" title="memiliki PIN supervisor"></i>@endif</button>
                    @endforeach
                </div>
            </div>
            <script>
            document.querySelectorAll('.demo-login').forEach(b => b.addEventListener('click', () => {
                document.getElementById('username').value = b.dataset.u;
                document.getElementById('password').value = @json(config('smartmart.demo.password'));
                document.querySelector('form[action$="login"]').submit();
            }));
            </script>
            @endif
            <p class="text-muted small mt-4 mb-0 text-center">{{ $appName }} · {{ setting('store_name') }}</p>
        </div>
    </section>
</div>
</body>
</html>
