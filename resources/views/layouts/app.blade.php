<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — {{ $appName }}</title>
    <link rel="icon" href="{{ brand_favicon_url() }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/datatables/dataTables.bootstrap5.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}?v=1">
    @stack('styles')
</head>
<body>
@php($u = auth()->user())
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <img src="{{ brand_logo_url() }}" alt="Logo">
        <div>
            <div class="name">{{ setting('store_name') }}</div>
            <small>{{ $appName }}</small>
        </div>
    </div>
    <nav>
        @include('partials.sidebar')
    </nav>
</aside>
<div class="sidebar-backdrop" onclick="document.getElementById('sidebar').classList.remove('show')"></div>

<div class="main">
    <header class="topbar">
        <button class="btn btn-light d-lg-none" type="button" onclick="document.getElementById('sidebar').classList.toggle('show')" aria-label="Menu"><i class="bi bi-list"></i></button>
        <h1 class="page-title text-truncate">@yield('title', 'Dashboard')</h1>
        <div class="ms-auto d-flex align-items-center gap-2">
            @perm('pos.access')
            <a href="{{ route('pos.index') }}" class="btn btn-primary btn-sm d-none d-sm-inline-flex align-items-center gap-1"><i class="bi bi-upc-scan"></i> Buka Kasir</a>
            @endperm
            <div class="dropdown" id="notif-dropdown">
                <button class="btn btn-light position-relative" data-bs-toggle="dropdown" aria-label="Notifikasi">
                    <i class="bi bi-bell"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none" id="notif-count">0</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end p-0 shadow" style="width: 340px; max-height: 420px; overflow:auto">
                    <div class="px-3 py-2 border-bottom fw-semibold">Notifikasi</div>
                    <div id="notif-list"><div class="p-3 text-muted small">Memuat…</div></div>
                </div>
            </div>
            <div class="dropdown">
                <button class="btn btn-light d-flex align-items-center gap-2" data-bs-toggle="dropdown">
                    <span class="avatar">{{ strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                    <span class="d-none d-md-block text-start lh-sm"><span class="d-block fw-semibold small">{{ $u->name }}</span><span class="text-muted" style="font-size:.72rem">{{ $u->role->name }}</span></span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow">
                    <li><a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="bi bi-person-gear me-2"></i>Profil & Kata Sandi</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><form method="POST" action="{{ route('logout') }}">@csrf<button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Keluar</button></form></li>
                </ul>
            </div>
        </div>
    </header>

    <main class="content">
        @if(config('smartmart.demo.enabled'))
        <div class="alert alert-warning py-2 small d-flex align-items-center gap-2 mb-3"><i class="bi bi-info-circle"></i><div><b>Mode demo.</b> Semua data adalah rekaan dan dapat dipakai bersama pengunjung lain. Pengaturan sistem, backup, pengelolaan pengguna, unggahan berkas, dan penghapusan dinonaktifkan. Jangan memasukkan data pribadi asli.</div></div>
        @endif
        <div class="print-header mb-3">
            <div class="d-flex align-items-center gap-3 border-bottom pb-2">
                <img src="{{ brand_logo_url() }}" style="height:48px">
                <div><div class="fw-bold fs-5">{{ setting('store_name') }}</div><div class="small">{{ setting('store_address') }} · {{ setting('store_phone') }}</div></div>
            </div>
        </div>
        @include('partials.flash')
        @yield('content')
    </main>
    <footer class="footer d-flex justify-content-between flex-wrap gap-2">
        <span>{{ $appName }} · {{ setting('store_name') }} ({{ setting('branch_name') }})</span>
        <span>Open source — lisensi MIT</span>
    </footer>
</div>
<div class="loading-overlay" id="loading"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Memuat…</span></div></div>

<script src="{{ asset('assets/vendor/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('assets/vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('assets/vendor/datatables/dataTables.min.js') }}"></script>
<script src="{{ asset('assets/vendor/datatables/dataTables.bootstrap5.min.js') }}"></script>
<script src="{{ asset('assets/vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
<script src="{{ asset('assets/vendor/chartjs/chart.umd.min.js') }}"></script>
<script>window.APP = { notifUrl: @json(route('notifications')), csrf: @json(csrf_token()) };</script>
<script src="{{ asset('assets/js/app.js') }}?v=1"></script>
@stack('scripts')
</body>
</html>
