<?php

/*
 | Konfigurasi khusus SMARTMART AI POS (dibaca dari .env).
 | Selalu akses lewat config('smartmart.*') agar aman saat `php artisan config:cache`.
 */
return [
    // Mode demo publik: akun demo tampil di halaman login, aksi sistem diblokir, IP tidak dicatat.
    'demo' => [
        'enabled' => (bool) env('DEMO_MODE', false),
        'password' => env('DEMO_PASSWORD', 'demo123'),
        'pin' => env('DEMO_PIN', '123456'),
    ],
    // Paksa URL https (untuk hosting dengan SSL, mis. InfinityFree).
    'force_https' => (bool) env('FORCE_HTTPS', false),
    'ai' => [
        // Kosongkan AI_SERVICE_URL untuk mode hosting: aplikasi tidak memanggil
        // layanan AI dan hanya menampilkan prediksi yang sudah ada di database.
        'enabled' => trim((string) env('AI_SERVICE_URL', 'http://127.0.0.1:8001')) !== '',
        'url' => env('AI_SERVICE_URL', 'http://127.0.0.1:8001'),
        'token' => env('AI_SERVICE_TOKEN', ''),
        'timeout' => (int) env('AI_SERVICE_TIMEOUT', 600),
    ],
    'backup' => [
        'path' => env('BACKUP_PATH') ?: null,
        'mysqldump' => env('MYSQLDUMP_PATH') ?: null,
        'mysql' => env('MYSQL_PATH') ?: null,
        // auto = mysqldump bila tersedia, selain itu dumper PHP; php = selalu dumper PHP.
        'method' => env('BACKUP_METHOD', 'auto'),
        // Batas ukuran berkas backup yang disimpan di server (MB). InfinityFree menghapus
        // berkas > 10 MB, jadi di sana diisi 9. Kosong = tanpa batas.
        'max_file_mb' => env('BACKUP_MAX_FILE_MB') ? (float) env('BACKUP_MAX_FILE_MB') : null,
    ],
];
