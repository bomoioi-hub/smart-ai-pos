<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    /**
     * php artisan db:seed            → data dasar + data demo + riwayat 365 hari
     * SEED_DEMO=false php artisan db:seed → hanya data dasar (untuk toko yang mulai dari nol)
     */
    public function run(): void
    {
        $this->call([RolePermissionSeeder::class, BaseDataSeeder::class]);

        if (filter_var(env('SEED_DEMO', true), FILTER_VALIDATE_BOOLEAN)) {
            $this->call(DemoDataSeeder::class);
            $this->command?->info('Membuat riwayat transaksi demo (±1-3 menit)...');
            Artisan::call('demo:history', ['--days' => (int) env('SEED_DEMO_DAYS', 365)], $this->command?->getOutput());
        }
    }
}
