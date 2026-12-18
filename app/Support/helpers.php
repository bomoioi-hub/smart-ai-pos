<?php

use App\Services\SettingService;

if (! function_exists('setting')) {
    /** Ambil nilai pengaturan identitas/konfigurasi aplikasi. */
    function setting(string $key, mixed $default = null): mixed
    {
        return app(SettingService::class)->get($key, $default);
    }
}

if (! function_exists('rupiah')) {
    /** Format angka ke Rupiah, contoh: Rp 12.500 */
    function rupiah(float|int|string|null $value, bool $withSymbol = true): string
    {
        $value = (float) ($value ?? 0);
        $formatted = number_format(abs($value), 0, ',', '.');
        $sign = $value < 0 ? '-' : '';

        return $withSymbol ? $sign.'Rp '.$formatted : $sign.$formatted;
    }
}

if (! function_exists('qty')) {
    /** Format kuantitas: tanpa desimal bila bulat, 3 desimal bila pecahan. */
    function qty(float|int|string|null $value): string
    {
        $value = (float) ($value ?? 0);
        if (abs($value - round($value)) < 0.0005) {
            return number_format($value, 0, ',', '.');
        }

        return rtrim(rtrim(number_format($value, 3, ',', '.'), '0'), ',');
    }
}

if (! function_exists('tgl')) {
    /** Format tanggal sesuai pengaturan aplikasi. */
    function tgl($date, bool $withTime = false): string
    {
        if (! $date) {
            return '-';
        }
        $date = $date instanceof \DateTimeInterface ? \Illuminate\Support\Carbon::instance($date) : \Illuminate\Support\Carbon::parse($date);
        $format = setting('date_format', 'd/m/Y');
        if ($withTime) {
            $format .= ' '.setting('time_format', 'H:i');
        }

        return $date->format($format);
    }
}

if (! function_exists('brand_logo_url')) {
    function brand_logo_url(): string
    {
        $logo = setting('store_logo');

        // Kembali ke logo bawaan bila berkas hilang (mis. folder uploads tidak ikut diunggah ke hosting).
        return $logo && is_file(public_path($logo)) ? asset($logo) : asset('images/default-logo.svg');
    }
}

if (! function_exists('brand_favicon_url')) {
    function brand_favicon_url(): string
    {
        $icon = setting('store_favicon');

        return $icon && is_file(public_path($icon)) ? asset($icon) : asset('images/default-favicon.svg');
    }
}

if (! function_exists('payment_method_label')) {
    function payment_method_label(?string $method): string
    {
        return [
            'cash' => 'Tunai', 'debit' => 'Kartu Debit', 'credit' => 'Kartu Kredit',
            'qris' => 'QRIS', 'transfer' => 'Transfer Bank', 'ewallet' => 'E-Wallet',
            'giro' => 'Giro', 'other' => 'Lainnya',
        ][$method] ?? (string) $method;
    }
}

if (! function_exists('movement_type_label')) {
    function movement_type_label(?string $type): string
    {
        return [
            'opening' => 'Stok Awal', 'purchase_receipt' => 'Penerimaan Pembelian', 'sale' => 'Penjualan',
            'sale_void' => 'Pembatalan Penjualan', 'sale_return' => 'Retur Pelanggan', 'adjustment_in' => 'Penyesuaian (+)',
            'adjustment_out' => 'Penyesuaian (-)', 'opname' => 'Stock Opname', 'transfer_in' => 'Transfer Masuk',
            'transfer_out' => 'Transfer Keluar', 'damaged' => 'Barang Rusak', 'expired' => 'Barang Kedaluwarsa',
            'supplier_return' => 'Retur Supplier',
        ][$type] ?? (string) $type;
    }
}

if (! function_exists('status_badge')) {
    /** Badge Bootstrap untuk status dokumen. */
    function status_badge(?string $status): string
    {
        $map = [
            'draft' => ['secondary', 'Draft'], 'submitted' => ['info', 'Diajukan'], 'pending_approval' => ['warning', 'Menunggu Persetujuan'],
            'approved' => ['primary', 'Disetujui'], 'rejected' => ['danger', 'Ditolak'], 'converted' => ['success', 'Jadi PO'],
            'partially_received' => ['info', 'Diterima Sebagian'], 'received' => ['success', 'Diterima'], 'cancelled' => ['dark', 'Dibatalkan'],
            'completed' => ['success', 'Selesai'], 'voided' => ['danger', 'Void'], 'partially_returned' => ['warning', 'Retur Sebagian'],
            'returned' => ['secondary', 'Diretur'], 'open' => ['success', 'Buka'], 'closed' => ['secondary', 'Tutup'],
            'unpaid' => ['danger', 'Belum Dibayar'], 'partial' => ['warning', 'Dibayar Sebagian'], 'paid' => ['success', 'Lunas'],
            'queued' => ['secondary', 'Antre'], 'running' => ['info', 'Berjalan'], 'success' => ['success', 'Sukses'], 'failed' => ['danger', 'Gagal'],
        ];
        [$color, $label] = $map[$status] ?? ['secondary', ucfirst((string) $status)];

        return '<span class="badge text-bg-'.$color.'">'.e($label).'</span>';
    }
}
