@php
    $menu = [
        ['section' => 'Utama'],
        ['route' => 'dashboard', 'icon' => 'speedometer2', 'label' => 'Dashboard', 'perm' => ['dashboard.view'], 'match' => 'dashboard'],
        ['section' => 'Transaksi'],
        ['route' => 'pos.index', 'icon' => 'upc-scan', 'label' => 'Kasir (POS)', 'perm' => ['pos.access'], 'match' => 'pos.*'],
        ['route' => 'sales.index', 'icon' => 'receipt', 'label' => 'Riwayat Transaksi', 'perm' => ['pos.access', 'pos.history.all'], 'match' => 'sales.*'],
        ['route' => 'shifts.index', 'icon' => 'cash-coin', 'label' => 'Shift & Kas', 'perm' => ['shift.manage', 'shift.view_all'], 'match' => 'shifts.*'],
        ['section' => 'Master Data'],
        ['route' => 'products.index', 'icon' => 'box-seam', 'label' => 'Produk', 'perm' => ['products.view'], 'match' => 'products.*'],
        ['route' => 'categories.index', 'icon' => 'tags', 'label' => 'Kategori, Merek, Satuan', 'perm' => ['categories.manage'], 'match' => ['categories.*', 'brands.*', 'units.*']],
        ['route' => 'suppliers.index', 'icon' => 'truck', 'label' => 'Supplier', 'perm' => ['suppliers.view'], 'match' => 'suppliers.*'],
        ['route' => 'customers.index', 'icon' => 'people', 'label' => 'Pelanggan & Member', 'perm' => ['customers.view'], 'match' => 'customers.*'],
        ['route' => 'promotions.index', 'icon' => 'percent', 'label' => 'Promosi & Voucher', 'perm' => ['promotions.manage'], 'match' => ['promotions.*', 'vouchers.*']],
        ['section' => 'Persediaan'],
        ['route' => 'inventory.stock', 'icon' => 'boxes', 'label' => 'Stok & Kartu Stok', 'perm' => ['inventory.view'], 'match' => ['inventory.stock', 'inventory.card', 'inventory.movements']],
        ['route' => 'inventory.batches', 'icon' => 'calendar-x', 'label' => 'Batch & Kedaluwarsa', 'perm' => ['inventory.view'], 'match' => 'inventory.batches'],
        ['route' => 'inventory.adjustments.index', 'icon' => 'sliders', 'label' => 'Stok Masuk/Keluar', 'perm' => ['inventory.adjust'], 'match' => 'inventory.adjustments.*'],
        ['route' => 'inventory.opnames.index', 'icon' => 'clipboard-check', 'label' => 'Stock Opname', 'perm' => ['inventory.opname'], 'match' => 'inventory.opnames.*'],
        ['route' => 'inventory.transfers.index', 'icon' => 'arrow-left-right', 'label' => 'Transfer Stok', 'perm' => ['inventory.transfer'], 'match' => 'inventory.transfers.*'],
        ['section' => 'Pembelian'],
        ['route' => 'purchasing.requests.index', 'icon' => 'clipboard-plus', 'label' => 'Purchase Request', 'perm' => ['purchase.request', 'purchase.approve'], 'match' => 'purchasing.requests.*'],
        ['route' => 'purchasing.orders.index', 'icon' => 'file-earmark-text', 'label' => 'Purchase Order', 'perm' => ['purchase.order', 'purchase.approve', 'purchase.receive'], 'match' => 'purchasing.orders.*'],
        ['route' => 'purchasing.receipts.index', 'icon' => 'box-arrow-in-down', 'label' => 'Penerimaan Barang', 'perm' => ['purchase.receive', 'purchase.order', 'purchase.invoice'], 'match' => 'purchasing.receipts.*'],
        ['route' => 'purchasing.invoices.index', 'icon' => 'wallet2', 'label' => 'Invoice & Pembayaran', 'perm' => ['purchase.invoice'], 'match' => 'purchasing.invoices.*'],
        ['route' => 'purchasing.returns.index', 'icon' => 'arrow-return-left', 'label' => 'Retur Supplier', 'perm' => ['purchase.return'], 'match' => 'purchasing.returns.*'],
        ['section' => 'Kecerdasan Buatan'],
        ['route' => 'ai.index', 'icon' => 'cpu', 'label' => 'Dashboard AI', 'perm' => ['ai.view'], 'match' => ['ai.index', 'ai.product', 'ai.job']],
        ['route' => 'ai.recommendations', 'icon' => 'cart-check', 'label' => 'Rekomendasi Pembelian', 'perm' => ['ai.view'], 'match' => 'ai.recommendations'],
        ['route' => 'ai.models', 'icon' => 'graph-up-arrow', 'label' => 'Perbandingan Model', 'perm' => ['ai.view'], 'match' => 'ai.models'],
        ['route' => 'settings.edit', 'params' => ['tab' => 'ai'], 'icon' => 'sliders2', 'label' => 'Parameter AI', 'perm' => ['ai.config'], 'match' => 'settings.*', 'hideFor' => 'settings.manage'],
        ['section' => 'Laporan'],
        ['route' => 'reports.sales', 'icon' => 'bar-chart', 'label' => 'Laporan Penjualan', 'perm' => ['reports.sales'], 'match' => 'reports.sales'],
        ['route' => 'reports.finance', 'icon' => 'cash-stack', 'label' => 'Laporan Keuangan', 'perm' => ['reports.finance'], 'match' => 'reports.finance'],
        ['route' => 'reports.inventory', 'icon' => 'clipboard-data', 'label' => 'Laporan Persediaan', 'perm' => ['reports.inventory'], 'match' => 'reports.inventory'],
        ['route' => 'reports.ai', 'icon' => 'robot', 'label' => 'Laporan AI', 'perm' => ['reports.ai'], 'match' => 'reports.ai'],
        ['route' => 'reports.promotions', 'icon' => 'megaphone', 'label' => 'Efektivitas Promosi', 'perm' => ['reports.promotions'], 'match' => 'reports.promotions'],
        ['route' => 'expenses.index', 'icon' => 'journal-minus', 'label' => 'Pengeluaran', 'perm' => ['expenses.manage'], 'match' => 'expenses.*'],
        ['section' => 'Sistem'],
        ['route' => 'settings.edit', 'icon' => 'gear', 'label' => 'Identitas & Pengaturan', 'perm' => ['settings.manage'], 'match' => ['settings.*', 'holidays.*']],
        ['route' => 'locations.index', 'icon' => 'geo-alt', 'label' => 'Lokasi / Gudang', 'perm' => ['locations.manage'], 'match' => 'locations.*'],
        ['route' => 'users.index', 'icon' => 'person-badge', 'label' => 'Pengguna', 'perm' => ['users.manage'], 'match' => 'users.*'],
        ['route' => 'roles.index', 'icon' => 'shield-lock', 'label' => 'Hak Akses', 'perm' => ['roles.manage'], 'match' => 'roles.*'],
        ['route' => 'audit.index', 'icon' => 'journal-text', 'label' => 'Audit Log', 'perm' => ['audit.view'], 'match' => 'audit.*'],
        ['route' => 'backups.index', 'icon' => 'database-down', 'label' => 'Backup & Restore', 'perm' => ['backup.manage'], 'match' => 'backups.*'],
    ];
    $user = auth()->user();
    $visible = [];
    $pendingSection = null;
    foreach ($menu as $m) {
        if (isset($m['section'])) { $pendingSection = $m; continue; }
        if (! $user->hasPermission(...$m['perm'])) { continue; }
        if (isset($m['hideFor']) && $user->hasPermission($m['hideFor'])) { continue; }
        if ($pendingSection) { $visible[] = $pendingSection; $pendingSection = null; }
        $visible[] = $m;
    }
@endphp
@foreach ($visible as $m)
    @if (isset($m['section']))
        <div class="nav-section">{{ $m['section'] }}</div>
    @else
         <a href="{{ route($m['route'], $m['params'] ?? []) }}" class="nav-item {{ request()->routeIs(...(array) $m['match']) ? 'active' : '' }}">
            <i class="bi bi-{{ $m['icon'] }}"></i><span>{{ $m['label'] }}</span>
        </a>
    @endif
@endforeach
