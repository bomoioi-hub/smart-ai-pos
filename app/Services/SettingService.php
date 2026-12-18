<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan identitas & konfigurasi disimpan di tabel settings dan
 * di-cache. Nilai default dipakai sebelum Super Admin mengubahnya.
 */
class SettingService
{
    public const DEFAULTS = [
        'app_name' => 'SMARTMART AI POS',
        'store_name' => 'Swalayan Contoh',
        'store_address' => 'Jl. Contoh No. 1, Medan',
        'store_phone' => '061-000000',
        'store_email' => 'info@swalayan.test',
        'store_npwp' => '',
        'store_logo' => null,
        'store_favicon' => null,
        'branch_name' => 'Pusat',
        'currency' => 'IDR',
        'currency_symbol' => 'Rp',
        'date_format' => 'd/m/Y',
        'time_format' => 'H:i',
        'tax_enabled' => '1',
        'tax_name' => 'PPN',
        'tax_rate' => '11',
        'tax_inclusive' => '1',         // harga jual sudah termasuk pajak
        'receipt_footer' => 'Terima kasih atas kunjungan Anda. Barang yang sudah dibeli tidak dapat ditukar kecuali ada perjanjian.',
        'receipt_width' => '80',        // 58 atau 80 mm
        'receipt_show_logo' => '1',
        'points_per_amount' => '10000', // 1 poin setiap Rp10.000
        'point_value' => '100',         // 1 poin = Rp100 saat ditukar
        'void_requires_authorization' => '1',
        'discount_limit_cashier' => '10', // diskon manual maks. (%) tanpa otorisasi
        'ai_lead_time_default' => '3',
        'ai_review_period' => '7',
        'ai_service_level' => '0.95',
        'ai_min_history_days' => '28',  // minimal hari data untuk model ML
        'ai_lstm_min_days' => '120',    // minimal hari data untuk LSTM
        'ai_test_days' => '14',
        'backup_schedule' => 'daily',   // off, daily, twice_daily
        'backup_time' => '21:00',
        'backup_keep' => '14',
        'max_login_attempts' => '5',
    ];

    protected ?array $loaded = null;

    public function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }
        $stored = [];
        try {
            $stored = Cache::rememberForever('app_settings', function () {
                return Schema::hasTable('settings') ? Setting::pluck('value', 'key')->all() : [];
            });
        } catch (\Throwable) {
            $stored = [];
        }

        return $this->loaded = array_merge(self::DEFAULTS, $stored);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '' ? $all[$key] : $default ?? ($all[$key] ?? null);
    }

    public function set(array $values, string $group = 'general'): void
    {
        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? (int) $value : $value, 'group' => $group]);
        }
        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget('app_settings');
        $this->loaded = null;
    }
}
